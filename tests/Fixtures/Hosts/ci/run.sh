#!/usr/bin/env bash
set -euo pipefail

repo="$(cd "$(dirname "$0")/../../../.." && pwd)"
fixture="$repo/tests/Fixtures/Hosts/ci"
product="$repo/tests/Fixtures/Hosts/product"
temp="$(mktemp -d)"
server_pid=''
cleanup() {
    if [[ -n "$server_pid" ]]; then
        kill "$server_pid" 2>/dev/null || true
        wait "$server_pid" 2>/dev/null || true
    fi
    rm -rf "$temp"
}
trap cleanup EXIT

export APP_ENV=local
export APP_URL=http://laravel-quick-admin.test
export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
export LQA_CI_PASSWORD="$(php -r 'echo bin2hex(random_bytes(18));')"

composer create-project laravel/laravel "$temp/host" "^${LARAVEL_MAJOR:?}.0" \
    --no-interaction --no-scripts --prefer-dist
cd "$temp/host"
cp .env.example .env
if [[ "$DB_CONNECTION" == sqlite ]]; then
    export DB_DATABASE="$PWD/database/database.sqlite"
    touch "$DB_DATABASE"
else
    export DB_DATABASE=lqa_ci
fi

composer config repositories.lqa path "$repo"
composer require hoangphamdev/laravel-quick-admin:@dev --no-interaction
php artisan key:generate
cp "$fixture"/{package.json,package-lock.json,tsconfig.json,vite.config.js,eslint.config.mjs,playwright.config.mjs,admin.php} .
cp "$product"/database/migrations/*.php database/migrations/
cp "$product"/app/Providers/ProductFixtureServiceProvider.php app/Providers/
php -r '$path = "bootstrap/providers.php"; $providers = require $path; $providers[] = App\Providers\ProductFixtureServiceProvider::class; file_put_contents($path, "<?php\n\nreturn ".var_export($providers, true).";\n");'

php artisan lqa:install --skip-npm
php artisan migrate --force
php artisan lqa:generate-crud --table=products --with-menu
php artisan route:cache
php admin.php

mkdir -p tests/frontend tests/browser
cp "$fixture/product.spec.mjs" tests/browser/
cp "$repo"/tests/Frontend/*.tsx tests/frontend/
npm ci
npm audit
npx --no-install eslint resources/js/lqa tests/frontend
npx --no-install tsc --noEmit
npx --no-install vitest run --environment jsdom --exclude 'vendor/**' tests/frontend
npm run build
php artisan lqa:doctor
npx --no-install playwright install --with-deps --only-shell chromium

(cd public && exec php -S 127.0.0.1:80 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) > "$temp/server.log" 2>&1 &
server_pid=$!
for attempt in {1..30}; do
    if curl -fsS --max-time 2 "$APP_URL/up" >/dev/null; then
        break
    fi
    sleep 1
done

if ! curl -fsS --max-time 2 "$APP_URL/up" >/dev/null || ! npx --no-install playwright test; then
    tail -n 50 "$temp/server.log"
    exit 1
fi
