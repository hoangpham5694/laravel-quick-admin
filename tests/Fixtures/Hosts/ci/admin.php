<?php

use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$password = getenv('LQA_CI_PASSWORD');
if ($password === false || strlen($password) < 12) {
    throw new RuntimeException('Missing fixture admin password.');
}

foreach (['admin' => true, 'reader' => false] as $role => $superUser) {
    Admin::query()->create([
        'first_name' => 'CI',
        'last_name' => ucfirst($role),
        'email' => $role.'@lqa-ci.test',
        'password' => $password,
        'is_super_user' => $superUser,
    ]);
}
