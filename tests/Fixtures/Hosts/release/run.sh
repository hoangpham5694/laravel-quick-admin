#!/usr/bin/env bash
# Run in a disposable Linux environment with PHP-FPM, Nginx, Node and Composer.
set -euo pipefail

repo="$(cd "$(dirname "$0")/../../../.." && pwd)"
fixture="$repo/tests/Fixtures/Hosts/release"
ci="$repo/tests/Fixtures/Hosts/ci"
temp="$(mktemp -d)"
nginx_pid=''
fpm_pid=''
cleanup() {
    local result=$?
    if [[ "$result" != 0 ]]; then
        for log in "$temp/nginx-error.log" "$temp/fpm.log"; do
            if [[ -f "$log" ]]; then tail -n 20 "$log"; fi
        done
    fi
    for pid in "$nginx_pid" "$fpm_pid"; do
        if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; fi
    done
    rm -rf "$temp"
}
trap cleanup EXIT
chmod 755 "$temp"

mkdir "$temp"/{dist,package-b,shared}
export APP_ENV=production APP_DEBUG=false APP_URL=http://laravel-quick-admin.test
export DB_CONNECTION=sqlite DB_DATABASE="$temp/shared/app.sqlite"
export SESSION_DRIVER=database INERTIA_SSR_ENABLED=false
export LQA_CI_PASSWORD="$(php -r 'echo bin2hex(random_bytes(18));')"
touch "$DB_DATABASE"

(cd "$repo" && composer archive --format=zip --dir="$temp/dist" --file=lqa-a)
unzip -q "$temp/dist/lqa-a.zip" -d "$temp/package-b"
sed -i "s/'Laravel Quick Admin'/'Laravel Quick Admin T7.3'/" "$temp/package-b/config/lqa.php"
printf '\n:root { --lqa-release-fixture: 2; }\n' >> "$temp/package-b/resources/css/lqa.css"
(cd "$temp/package-b" && composer archive --format=zip --dir="$temp/dist" --file=lqa-b)
python3 "$fixture/smoke.py" archive "$temp/dist" > "$temp/repository.json"
sha256sum "$temp/dist/"*.zip

a="$temp/release-a"
b="$temp/release-b"
composer create-project laravel/laravel "$a" '^12.0' --no-install --no-scripts --no-interaction
cd "$a"
cp .env.example .env
composer config repositories.lqa "$(cat "$temp/repository.json")"
composer require --no-update 'hoangphamdev/laravel-quick-admin:1.0.0'
composer update --no-dev --no-interaction --prefer-dist
php artisan key:generate
cp "$ci"/{package.json,package-lock.json,vite.config.js,admin.php} .
cp "$repo"/tests/Fixtures/Hosts/product/database/migrations/*.php database/migrations/
cat >> routes/web.php <<'PHP'

Route::get('/admin/release-restricted', static fn () => response()->noContent())
    ->middleware('lqa.super-user')->name('release.restricted');
PHP
php artisan lqa:install --skip-npm
php artisan migrate --force
php artisan lqa:generate-crud --table=products --with-menu
php admin.php
rm admin.php

finish_release() {
    local release=$1
    local version=$2
    cd "$release"
    local package='vendor/hoangphamdev/laravel-quick-admin'
    test -d "$package"
    test ! -L "$package"
    php -r 'require "vendor/autoload.php"; if (Composer\InstalledVersions::getPrettyVersion("hoangphamdev/laravel-quick-admin") !== $argv[1]) exit(1);' "$version"
    npm ci --no-audit --no-fund
    npm run build
    php artisan lqa:doctor
    php artisan config:cache
    php artisan route:cache
    rm -rf node_modules
    chmod -R a+rwX storage bootstrap/cache
    printf '%s fingerprint\n' "$version"
    sha256sum composer.lock package-lock.json public/build/manifest.json "$package/config/lqa.php"
}
finish_release "$a" '1.0.0'
cp -a "$a" "$b"
cd "$b"
php artisan optimize:clear
composer require --no-update 'hoangphamdev/laravel-quick-admin:1.0.1'
composer update hoangphamdev/laravel-quick-admin --no-dev --no-interaction --prefer-dist
package='vendor/hoangphamdev/laravel-quick-admin'
cmp config/lqa.php "$a/$package/config/lqa.php"
cmp resources/css/lqa.css "$a/$package/resources/css/lqa.css"
cp "$package/config/lqa.php" config/lqa.php
cp "$package/resources/css/lqa.css" resources/css/lqa.css
finish_release "$b" '1.0.1'
( cd "$a" && sha256sum composer.lock package-lock.json public/build/manifest.json "$package/config/lqa.php" ) > "$temp/release-a.sha256"
chmod -R a+rwX "$temp/shared"

# Keep both services running while switching between cached release directories.
cat > "$temp/fpm.conf" <<FPM
[global]
error_log = $temp/fpm.log
daemonize = no
[release]
user = www-data
group = www-data
listen = 127.0.0.1:19073
pm = static
pm.max_children = 2
clear_env = no
FPM
cat > "$temp/nginx.conf" <<NGINX
pid $temp/nginx.pid;
error_log $temp/nginx-error.log;
events {}
http {
    include /etc/nginx/mime.types;
    access_log off;
    server {
        listen 127.0.0.1:18733;
        server_name laravel-quick-admin.test;
        root $temp/live/public;
        index index.php;
        location / { try_files \$uri \$uri/ /index.php?\$query_string; }
        location = /index.php {
            include /etc/nginx/fastcgi_params;
            fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
            fastcgi_pass 127.0.0.1:19073;
        }
    }
}
NGINX
activate() {
    ln -s "$1" "$temp/next"
    mv -Tf "$temp/next" "$temp/live"
}
activate "$a"
(
    export PATH=/usr/sbin:/usr/bin:/sbin:/bin
    unset LQA_CI_PASSWORD
    if command -v node >/dev/null; then exit 1; fi
    exec "${PHP_FPM_BIN:-php-fpm8.2}" -F -y "$temp/fpm.conf"
) &
fpm_pid=$!
nginx -c "$temp/nginx.conf" -g 'daemon off;' &
nginx_pid=$!
for attempt in {1..20}; do
    if curl -fsS -H 'Host: laravel-quick-admin.test' http://127.0.0.1:18733/up >/dev/null 2>&1; then break; fi
    sleep 1
done

python3 "$fixture/smoke.py" baseline "$temp/live"
activate "$b"
python3 "$fixture/smoke.py" deployed "$temp/live"
activate "$a"
python3 "$fixture/smoke.py" rollback "$temp/live"
(cd "$temp/live" && sha256sum --check "$temp/release-a.sha256")
