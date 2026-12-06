#!/usr/bin/env bash
# Run in a disposable Linux host with PHP, Composer, Node, and Python.
set -euo pipefail

repo="$(cd "$(dirname "$0")/../../../.." && pwd)"
mode="${1:?Choose clean or existing}"
major="${2:?Choose Laravel 12 or 13}"
work="${3:?Supply an empty fixture directory}"
credentials="${4:?Supply a fixture credentials JSON file}"
prefix=admin
if [[ "$mode" == existing ]]; then prefix=office; fi
mkdir "$work"
cd "$work"
ln -s "$repo" laravel-quick-admin
export APP_URL=http://laravel-quick-admin.test INERTIA_SSR_ENABLED=false DB_CONNECTION=sqlite
composer create-project laravel/laravel lqa-host "^$major.0" --no-interaction > create-project.log 2>&1
cd lqa-host
php artisan --version
php -v | head -1
node -v
composer --version | head -1
touch database/database.sqlite
printf '\nSESSION_COOKIE=t75_%s_%s\n' "$mode" "$major" >> .env

if [[ "$mode" == existing ]]; then
    cp -R "$repo/tests/Fixtures/Hosts/existing/." .
    cat >> routes/web.php <<'PHP'

Route::view('/login', 'fixture-login')->name('login');
Route::post('/login', static function (\Illuminate\Http\Request $request) {
    abort_unless(\Illuminate\Support\Facades\Auth::guard('web')->attempt($request->only('email', 'password')), 403);
    $request->session()->regenerate();

    return redirect('/public/account');
});
Route::get('/public/account', static fn () => view('fixture-account'))
    ->middleware('auth:web');
PHP
    cat > resources/views/fixture-login.blade.php <<'HTML'
<h1>Host sign in</h1>
<form method="post" action="/login">
    @csrf
    <label>Email <input id="host-email" type="email" name="email" required></label>
    <label>Password <input id="host-password" type="password" name="password" required></label>
    <button type="submit">Host sign in</button>
</form>
HTML
    cat > resources/views/fixture-account.blade.php <<'HTML'
<h1>Host public account</h1>
<p>{{ auth('web')->user()->name }}</p>
HTML
    composer require 'inertiajs/inertia-laravel:^3.0' --no-interaction > existing-composer.log 2>&1
    npm install > existing-npm.log 2>&1
    npm run build > existing-build.log 2>&1
    sha256sum routes/web.php bootstrap/app.php app/Http/Middleware/HandleHostInertiaRequests.php \
        resources/js/host/pages/Home.tsx resources/css/host.css resources/views/workspace.blade.php > "$work/public.sha256"
fi

composer config repositories.lqa path ../laravel-quick-admin
composer require 'hoangphamdev/laravel-quick-admin:@dev' --no-interaction > lqa-composer.log 2>&1
php artisan lqa:install --dry-run > install-preview.log
php artisan lqa:install --skip-npm > install.log
if [[ "$mode" == existing ]]; then
    python3 - <<'PY'
from pathlib import Path
config = Path('config/lqa.php')
config.write_text(config.read_text().replace("'prefix' => 'admin'", "'prefix' => 'office'")
                  .replace("'guard' => 'lqa_admin'", "'guard' => 'office_fixture'"))
vite = Path('vite.config.js')
vite.write_text(vite.read_text().replace("'resources/css/host.css']", "'resources/css/host.css', 'resources/js/lqa/app.tsx']")
                .replace("'@host':", "'@lqa': fileURLToPath(new URL('./resources/js/lqa', import.meta.url)),\n            '@host':"))
ts = Path('tsconfig.json')
import json
settings = json.loads(ts.read_text())
settings['compilerOptions']['paths']['@lqa/*'] = ['./resources/js/lqa/*']
settings['include'] += ['resources/js/lqa/**/*.ts', 'resources/js/lqa/**/*.tsx']
ts.write_text(json.dumps(settings, indent=4) + '\n')
PY
    printf '\n// Host-owned LQA customization for the install replay.\n' >> resources/js/lqa/app.tsx
else
    python3 - <<'PY'
from pathlib import Path
import re
section = Path('../laravel-quick-admin/README.md').read_text().split('## 3. Add LQA to an existing host', 1)[1].split('## 4.', 1)[0]
fence = chr(96) * 3
for language, name in [('js', 'vite.config.js'), ('json', 'tsconfig.json')]:
    match = re.search(r'^' + fence + language + r'\n(.*?)^' + fence, section, re.M | re.S)
    Path(name).write_text(match.group(1))
PY
fi

sha256sum resources/js/lqa/app.tsx > "$work/scaffold.sha256"
php artisan lqa:install --dry-run > install-repeat-preview.log
php artisan lqa:install --skip-npm > install-repeat.log
sha256sum --check "$work/scaffold.sha256"
npm install > npm-install.log 2>&1
php artisan migrate --force
php -r '
    $credentials = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    foreach (["Readme", "Admin", $credentials["super"]["email"], $credentials["super"]["password"],
        $credentials["super"]["password"]] as $value) { echo $value.PHP_EOL; }
' "$credentials" | script -q -e -c 'stty -echo; php artisan lqa:seed-admin --no-ansi' /dev/null > seed.log 2>&1
grep -q 'LQA administrator created' seed.log
npm run build > build.log 2>&1
php artisan lqa:doctor
npx --no-install tsc --noEmit

cp "$repo"/tests/Fixtures/Hosts/product/database/migrations/*.php database/migrations/
php artisan migrate --force
php artisan lqa:generate-crud --table=products --with-menu --dry-run > product-preview.log
php artisan lqa:generate-crud --table=products --with-menu
# Additional host-defined route used to verify the documented middleware alias.
cat > routes/lqa/readme-restricted.php <<'PHP'
<?php

use Illuminate\Support\Facades\Route;

Route::get(config('lqa.prefix').'/readme-restricted', static fn () => response()->noContent())
    ->middleware(['web', 'lqa.super-user']);
PHP
if [[ "$mode" == existing ]]; then
    php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $credentials = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR)["public"];
        App\Models\User::create(["name" => "Readme Web User", ...$credentials]);
    ' "$credentials"
    sha256sum --check "$work/public.sha256"
fi
python3 - <<'PY'
import sqlite3
connection = sqlite3.connect('database/database.sqlite')
with connection:
    connection.execute('create table readme_product_writes (operation text, product_key integer, slug text, price text)')
    for operation, record in [('insert', 'NEW'), ('update', 'NEW'), ('delete', 'OLD')]:
        connection.execute(f"""
            create trigger readme_product_{operation} after {operation} on products begin
                insert into readme_product_writes values
                    ('{operation}', {record}.product_key, {record}.slug, cast({record}.price as text));
            end
        """)
PY
npx --no-install tsc --noEmit
npm run build > product-build.log 2>&1
php artisan lqa:doctor
php artisan route:cache
php artisan route:list --name=lqa.products
php -r '
    $manifest = json_decode(file_get_contents("public/build/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
    foreach (array_slice($argv, 1) as $entry) {
        if (!is_file("public/build/".($manifest[$entry]["file"] ?? "__missing__"))) exit(1);
    }
' resources/js/lqa/app.tsx resources/js/app.js
git -c safe.directory="$repo" -C "$repo" rev-parse HEAD
(cd "$repo" && tar --sort=name --mtime=@0 --owner=0 --group=0 --numeric-owner -cf - \
    composer.json config database resources routes src stubs | sha256sum)
tar --sort=name --mtime=@0 --owner=0 --group=0 --numeric-owner -cf - \
    app config resources routes public/build/manifest.json composer.lock package-lock.json | sha256sum
printf 'READY %s Laravel %s /%s\n' "$mode" "$major" "$prefix"
