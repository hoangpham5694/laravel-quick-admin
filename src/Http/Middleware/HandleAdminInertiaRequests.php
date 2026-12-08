<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Middleware;

use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Services\AdminMenu;
use HoangPhamDev\LaravelQuickAdmin\Services\AdminNotifications;
use HoangPhamDev\LaravelQuickAdmin\Services\SearchManager;
use HoangPhamDev\LaravelQuickAdmin\Support\AdminAccount;
use HoangPhamDev\LaravelQuickAdmin\Support\FrontendPaths;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleAdminInertiaRequests extends Middleware
{
    public function rootView(Request $request): string
    {
        return app(FrontendPaths::class)->rootView();
    }

    public function share(Request $request): array
    {
        $admin = $request->user(config('lqa.guard'));
        $signedIn = $admin instanceof Admin;
        $manageAdmins = $signedIn && Gate::forUser($admin)->allows(AdminAccount::MANAGE);

        $manageMenu = $signedIn && Gate::forUser($admin)->allows(AdminMenu::MANAGE);

        return [
            ...parent::share($request),
            'admin' => $signedIn ? [
                'id' => $admin->getKey(),
                'name' => trim($admin->first_name.' '.$admin->last_name),
            ] : null,
            'permissions' => ['manageAdmins' => $manageAdmins, 'manageMenu' => $manageMenu],
            'menu' => fn () => $signedIn ? app(AdminMenu::class)->navigation($admin, $request) : [],
            'notificationInbox' => fn () => $signedIn ? app(AdminNotifications::class)->summary($admin, $request) : null,
            'search' => $signedIn && config('lqa.search.providers', []) !== [] ? [
                'url' => route('lqa.search', absolute: false),
                'minLength' => SearchManager::MIN_LENGTH,
                'maxLength' => SearchManager::MAX_LENGTH,
            ] : null,
            'locale' => config('lqa.locale') ?? app()->getLocale(),
            'template' => config('lqa.template', 'shadcn-admin') === 'shadcn-admin' ? 'shadcn-admin' : 'default',
            'branding' => ['name' => config('lqa.name')],
            'links' => [
                'dashboard' => route('lqa.dashboard', absolute: false),
                'login' => route('lqa.login.store', absolute: false),
                'profile' => $signedIn ? route('lqa.profile', absolute: false) : null,
                'admins' => $manageAdmins ? route('lqa.admins.index', absolute: false) : null,
                'menu' => $manageMenu ? route('lqa.menu.index', absolute: false) : null,
                'logout' => route('lqa.logout', absolute: false),
                'site' => url('/'),
            ],
        ];
    }
}
