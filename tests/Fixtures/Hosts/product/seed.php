<?php

use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$db = DB::connection();
if ($db->getDriverName() !== 'sqlite' || $db->getDatabaseName() !== database_path('database.sqlite')) {
    throw new RuntimeException('Product browser data must use the fixture SQLite database.');
}

$credentials = DB::transaction(static function (): array {
    $accounts = [];
    foreach (['writer' => true, 'reader' => false] as $role => $super) {
        $password = bin2hex(random_bytes(18));
        $email = $role.'@product-fixture.test';
        Admin::query()->create([
            'first_name' => ucfirst($role), 'last_name' => 'Fixture',
            'email' => $email, 'password' => $password, 'is_super_user' => $super,
        ]);
        $accounts[$role] = compact('email', 'password');
    }
    DB::table('product_categories')->insert([
        ['id' => 1, 'is_visible' => true], ['id' => 2, 'is_visible' => false],
    ]);
    for ($index = 1; $index <= 12; $index++) {
        DB::table('products')->insert([
            'name' => sprintf('Seed item %02d', $index), 'slug' => sprintf('seed-%02d', $index),
            'description' => null, 'price' => '3.50', 'is_active' => true, 'category_id' => 1,
        ]);
    }

    return $accounts;
});

// Record committed browser mutations without changing the generated code.
$db->statement('CREATE TABLE product_fixture_audit (
    sequence INTEGER PRIMARY KEY,
    operation TEXT, product_key INTEGER, slug TEXT, name TEXT, description TEXT,
    price TEXT, is_active INTEGER, category_id INTEGER
)');
foreach (['insert' => 'NEW', 'update' => 'NEW', 'delete' => 'OLD'] as $event => $row) {
    $db->unprepared("CREATE TRIGGER product_fixture_{$event} AFTER {$event} ON products BEGIN
        INSERT INTO product_fixture_audit(operation, product_key, slug, name, description, price, is_active, category_id)
        VALUES ('{$event}', {$row}.product_key, {$row}.slug, {$row}.name, {$row}.description,
            CAST({$row}.price AS TEXT), {$row}.is_active, {$row}.category_id);
    END");
}

echo json_encode($credentials, JSON_THROW_ON_ERROR);
