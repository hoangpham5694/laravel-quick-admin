<?php

namespace HoangPhamDev\LaravelQuickAdmin\Support;

use Closure;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AdminAccount
{
    public const MANAGE = 'lqa.admins.manage';

    public static function data(Admin $admin): array
    {
        return [
            'id' => $admin->getKey(),
            'first_name' => $admin->first_name,
            'last_name' => $admin->last_name,
            'email' => $admin->email,
            'is_super_user' => $admin->is_super_user === true,
        ];
    }

    public static function identityRules(?Admin $admin = null): array
    {
        $unique = Rule::unique(Admin::class, 'email');
        if ($admin !== null) {
            $unique->ignoreModel($admin);
        }

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $unique],
        ];
    }

    public static function passwordRules(bool $required = true): array
    {
        return [
            'bail', $required ? 'required' : 'nullable', 'string', 'min:12', 'confirmed',
            static function (string $attribute, string $password, Closure $fail): void {
                if (str_contains($password, "\0")) {
                    $fail(__('The password must not contain null bytes.'));
                } elseif (strlen($password) > 72) {
                    $fail(__('The password must be at most 72 bytes.'));
                }
            },
        ];
    }

    public static function save(Admin $admin, array $attributes): void
    {
        $admin->fill($attributes);
        if ($admin->exists && $admin->isDirty('email')) {
            $admin->email_verified_at = null;
        }

        try {
            $admin->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('The email has already been taken.')]);
        }
    }
}
