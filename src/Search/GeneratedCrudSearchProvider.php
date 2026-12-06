<?php

namespace HoangPhamDev\LaravelQuickAdmin\Search;

use HoangPhamDev\LaravelQuickAdmin\Contracts\SearchProvider;
use HoangPhamDev\LaravelQuickAdmin\Crud\GeneratedCrud;
use HoangPhamDev\LaravelQuickAdmin\Data\SearchResult;
use HoangPhamDev\LaravelQuickAdmin\Http\Middleware\RequireSuperUser;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

abstract class GeneratedCrudSearchProvider implements SearchProvider
{
    /** @var class-string<GeneratedCrud> */
    public const CONTROLLER = GeneratedCrud::class;

    public const LABEL = '';
    public const TITLE_FIELD = '';

    final public static function registerGates(): void
    {
        $controller = static::CONTROLLER;

        Gate::define(static::class.'.search', static function (Admin $admin) use ($controller): bool {
            $route = Route::getRoutes()->getByName($controller::ROUTE.'.show');

            return $route?->getControllerClass() === $controller
                && ($admin->is_super_user || !in_array(RequireSuperUser::class, Route::gatherRouteMiddleware($route), true))
                && $controller::canAccess($admin, 'viewAny', $controller::MODEL);
        });

        Gate::define(static::class.'.view', static fn (Admin $admin, Model $record): bool =>
            $controller::canAccess($admin, 'view', $record)
        );
    }

    public function label(): string
    {
        return __(static::LABEL);
    }

    public function ability(): string
    {
        return static::class.'.search';
    }

    public function search(string $keyword, Admin $admin, int $limit): iterable
    {
        $controller = app(static::CONTROLLER);
        $query = $controller->searchRecords($admin, $keyword);
        $key = $query->getModel()->getQualifiedKeyName();
        $field = static::TITLE_FIELD;
        $titleIsVisible = $controller::FIELDS[$field]['visible'] ?? false;

        foreach ($query->reorder($key)->limit($limit)->get() as $record) {
            $title = $titleIsVisible ? trim((string) $record->getRawOriginal($field)) : '';

            yield new SearchResult(
                $title === '' ? $this->label().' #'.$record->getKey() : Str::limit($title, 120),
                null,
                route($controller::ROUTE.'.show', ['record' => $record->getKey()], absolute: false),
                static::class.'.view',
                $record,
            );
        }
    }
}
