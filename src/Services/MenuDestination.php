<?php

namespace HoangPhamDev\LaravelQuickAdmin\Services;

use HoangPhamDev\LaravelQuickAdmin\Enums\AdminMenuLinkType;
use HoangPhamDev\LaravelQuickAdmin\Models\AdminMenuItem;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Route;

final class MenuDestination
{
    public static function valid(AdminMenuLinkType $type, ?string $target): bool
    {
        if ($type === AdminMenuLinkType::None) {
            return $target === null;
        }

        if ($target === null || $target === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $target)) {
            return false;
        }

        return match ($type) {
            AdminMenuLinkType::Url => filter_var($target, FILTER_VALIDATE_URL) !== false
                && in_array(strtolower((string) parse_url($target, PHP_URL_SCHEME)), ['http', 'https'], true)
                && parse_url($target, PHP_URL_USER) === null,
            AdminMenuLinkType::Route => preg_match('/\A[\w.-]+\z/', $target) === 1,
            AdminMenuLinkType::RootPath, AdminMenuLinkType::AdminPath => self::validPath($target),
        };
    }

    public static function href(AdminMenuItem $item): ?string
    {
        $type = $item->link_type;
        $target = $item->target;
        if ($type === null || !self::valid($type, $target)) {
            return null;
        }

        return match ($type) {
            AdminMenuLinkType::None => null,
            AdminMenuLinkType::Url => $target,
            AdminMenuLinkType::RootPath => '/'.ltrim($target, '/'),
            AdminMenuLinkType::AdminPath => '/'.implode('/', array_filter([
                trim((string) config('lqa.prefix'), '/'), ltrim($target, '/'),
            ], static fn (string $segment): bool => $segment !== '')),
            AdminMenuLinkType::Route => self::routeHref($target, $item->parameters ?? []),
        };
    }

    private static function validPath(string $target): bool
    {
        $path = rawurldecode(explode('?', explode('#', $target, 2)[0], 2)[0]);

        return !str_starts_with($path, '//')
            && !preg_match('/[\x00-\x20\x7f\\\\:]/', $path)
            && !preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path);
    }

    private static function routeHref(string $name, array $parameters): ?string
    {
        if (!Route::has($name)) {
            return null;
        }

        try {
            $url = route($name, $parameters);
        } catch (UrlGenerationException) {
            return null;
        }

        return self::valid(AdminMenuLinkType::Url, $url) ? $url : null;
    }
}
