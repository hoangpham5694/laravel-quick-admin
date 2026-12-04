<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;

class SeedAdminCommand extends Command
{
    protected $signature = 'lqa:seed-admin';

    protected $description = 'Create an LQA administrator through an interactive prompt';

    public function handle(): int
    {
        if (!$this->input->isInteractive()) {
            $this->error('Run this command interactively to enter a password.');
            return self::FAILURE;
        }

        $identity = Validator::make([
            'first_name' => $this->ask('First name'),
            'last_name' => $this->ask('Last name'),
            'email' => $this->ask('Email'),
        ], [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($identity->fails()) {
            $this->error($identity->errors()->first());
            return self::FAILURE;
        }

        if (Admin::withTrashed()->where('email', $identity->validated()['email'])->exists()) {
            $this->error('An LQA administrator already exists with that email.');
            return self::FAILURE;
        }

        $password = Validator::make([
            'password' => $this->secret('Password (at least 12 characters)', false),
            'password_confirmation' => $this->secret('Confirm password', false),
        ], [
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ]);

        if ($password->fails()) {
            $this->error($password->errors()->first());
            return self::FAILURE;
        }

        if (strlen($password->validated()['password']) > 72) {
            $this->error('Password must be at most 72 bytes.');
            return self::FAILURE;
        }

        try {
            Admin::query()->create([
                ...$identity->validated(),
                'password' => $password->validated()['password'],
                'is_super_user' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->error('An LQA administrator already exists with that email.');
            return self::FAILURE;
        }

        $this->info('LQA administrator created.');
        return self::SUCCESS;
    }
}
