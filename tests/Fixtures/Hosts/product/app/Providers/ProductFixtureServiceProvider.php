<?php

namespace App\Providers;

use App\Models\Product;
use HoangPhamDev\LaravelQuickAdmin\Crud\CrudScope;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as TableQuery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class ProductFixtureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->instance('lqa.crud.scope.lqa.products', new class implements CrudScope {
            public function constrain(Builder $query, Admin $admin): void
            {
                // This fixture intentionally has one catalog shared by its two admin roles.
            }

            public function constrainRelation(TableQuery $query, Admin $admin, string $field): bool
            {
                if ($field !== 'category_id') {
                    return false;
                }

                $query->where('is_visible', true);

                return true;
            }
        });
    }

    public function boot(): void
    {
        Gate::define('lqa.products.viewAny', static fn (Admin $admin, string $model): bool => $model === Product::class);
        Gate::define('lqa.products.view', static fn (Admin $admin, Product $product): bool => true);
        Gate::define('lqa.products.create', static fn (Admin $admin, string $model): bool => $admin->is_super_user && $model === Product::class);
        Gate::define('lqa.products.update', static fn (Admin $admin, Product $product): bool => $admin->is_super_user);
        Gate::define('lqa.products.delete', static fn (Admin $admin, Product $product): bool => $admin->is_super_user);
    }
}
