<?php

namespace HoangPhamDev\LaravelQuickAdmin;

use HoangPhamDev\LaravelQuickAdmin\Console\DoctorCommand;
use HoangPhamDev\LaravelQuickAdmin\Console\GenerateCrudCommand;
use HoangPhamDev\LaravelQuickAdmin\Console\GenerateUiCommand;
use HoangPhamDev\LaravelQuickAdmin\Console\InstallCommand;
use HoangPhamDev\LaravelQuickAdmin\Console\SeedAdminCommand;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Services\AdminMenu;
use HoangPhamDev\LaravelQuickAdmin\Support\AdminAccount;
use HoangPhamDev\LaravelQuickAdmin\Support\FrontendPaths;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use LogicException;

class LaravelQuickAdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lqa.php', 'lqa');
    }

    public function boot(Repository $config, FrontendPaths $frontend): void
    {
        $guard = $config->get('lqa.guard');
        if (!is_string($guard) || !preg_match('/\A[a-zA-Z0-9_-]+\z/', $guard)) {
            throw new LogicException('The LQA guard must be a non-empty authentication guard name.');
        }

        $definitions = [
            "auth.guards.{$guard}" => ['driver' => 'session', 'provider' => 'lqa_admins'],
            'auth.providers.lqa_admins' => ['driver' => 'eloquent', 'model' => Admin::class],
        ];

        foreach ($definitions as $key => $definition) {
            $existing = $config->get($key);
            if ($existing !== null && $existing != $definition) {
                throw new LogicException("LQA cannot register authentication configuration at [{$key}] because the host already defines it. Choose an unused lqa.guard or correct the lqa_admins provider configuration.");
            }
        }

        $config->set($definitions);

        Gate::define('lqa.super-user', static fn (Authenticatable $user): bool =>
            $user instanceof Admin && $user->is_super_user === true
        );
        Gate::define(AdminAccount::MANAGE, static fn (Authenticatable $user): bool =>
            Gate::forUser($user)->allows('lqa.super-user')
        );
        Gate::define(AdminMenu::MANAGE, static fn (Authenticatable $user): bool =>
            Gate::forUser($user)->allows('lqa.super-user')
        );
        $this->loadViewsFrom(base_path($frontend->views()), 'lqa');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->app->booted(function (): void {
            if ($this->app->routesAreCached()) {
                return;
            }

            foreach (glob(base_path('routes/lqa/*.php')) ?: [] as $file) {
                $this->loadRoutesFrom($file);
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                DoctorCommand::class,
                SeedAdminCommand::class,
                GenerateUiCommand::class,
                GenerateCrudCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/lqa.php' => config_path('lqa.php'),
            ], 'lqa-config');

            $this->publishes([
                __DIR__.'/../resources/views/app.blade.php' => base_path($frontend->views().'/app.blade.php'),
                __DIR__.'/../resources/js' => base_path($frontend->scripts()),
                __DIR__.'/../resources/css/lqa.css' => base_path($frontend->stylesheet()),
            ], 'lqa-frontend');
        }
    }
}
