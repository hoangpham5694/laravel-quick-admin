<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Controllers;

use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Support\AdminAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AdminProfileController
{
    public function edit(Request $request): Response
    {
        $admin = $request->user(config('lqa.guard'));

        return Inertia::render('profile/edit', [
            'profile' => $admin->only(['first_name', 'last_name', 'email']),
            'actions' => [
                'save' => route('lqa.profile.update', absolute: false),
                'password' => route('lqa.profile.password', absolute: false),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $admin = $request->user(config('lqa.guard'));
        AdminAccount::save($admin, $request->validate(AdminAccount::identityRules($admin)));

        return to_route('lqa.profile');
    }

    public function password(Request $request): RedirectResponse
    {
        $admin = $request->user(config('lqa.guard'));
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:1024', 'current_password:'.config('lqa.guard')],
            'password' => AdminAccount::passwordRules(),
        ]);

        $updated = Admin::query()->whereKey($admin->getKey())
            ->where('password', $admin->getAuthPassword())
            ->update(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)]);

        if (!$updated) {
            throw ValidationException::withMessages(['current_password' => __('Your password has changed. Please try again.')]);
        }

        $admin->refresh();
        $request->session()->regenerate(true);

        return to_route('lqa.profile');
    }
}
