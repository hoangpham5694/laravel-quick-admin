<?php

namespace HoangPhamDev\LaravelQuickAdmin\Services;

use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Models\AdminDatabaseNotification;
use HoangPhamDev\LaravelQuickAdmin\Notifications\AdminNotification;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

final class AdminNotifications
{
    private const PREVIEW_LIMIT = 10;

    public function forAdmin(Admin $admin): MorphMany
    {
        return $admin->notifications()->where('type', AdminNotification::class);
    }

    public function summary(Admin $admin, Request $request): array
    {
        $entries = $this->forAdmin($admin);

        return [
            'unread' => (clone $entries)->unread()->count(),
            'recent' => $entries->orderByDesc('id')->limit(self::PREVIEW_LIMIT)->get()
                ->map(fn (AdminDatabaseNotification $entry): array => $this->item($entry, $request))->all(),
            'index' => route('lqa.notifications.index', absolute: false),
            'readAll' => route('lqa.notifications.read-all', absolute: false),
        ];
    }

    public function item(AdminDatabaseNotification $entry, Request $request): array
    {
        $title = $entry->data['title'] ?? null;

        return [
            'id' => $entry->id,
            'title' => is_string($title) && trim($title) !== '' ? $title : __('Notification'),
            'createdAt' => $entry->created_at?->toIso8601String(),
            'readAt' => $entry->read_at?->toIso8601String(),
            'read' => route('lqa.notifications.read', $entry->id, absolute: false),
            'open' => $this->destination($entry, $request) !== null
                ? route('lqa.notifications.open', $entry->id, absolute: false)
                : null,
        ];
    }

    public function markRead(Admin $admin, string $id): bool
    {
        return $this->updateUnread($this->forAdmin($admin)->whereKey($id)) > 0;
    }

    public function markAllRead(Admin $admin): int
    {
        return $this->updateUnread($this->forAdmin($admin));
    }

    private function updateUnread(MorphMany $entries): int
    {
        // Remove the relationship's ORDER BY from the update for SQL portability.
        return $entries->unread()->reorder()->update(['read_at' => now()]);
    }

    public function destination(AdminDatabaseNotification $entry, Request $request): ?string
    {
        $name = $entry->data['route_name'] ?? null;
        $parameters = $entry->data['route_parameters'] ?? [];
        if (!is_string($name) || !is_array($parameters)) {
            return null;
        }

        $target = Route::getRoutes()->getByName($name);
        if ($target === null || !in_array('GET', $target->methods(), true)) {
            return null;
        }

        try {
            $url = route($name, $parameters);
        } catch (RouteNotFoundException | UrlGenerationException) {
            return null;
        }

        $origin = $request->getSchemeAndHttpHost();
        if (!str_starts_with($url, $origin.'/') || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }

        return $url;
    }
}
