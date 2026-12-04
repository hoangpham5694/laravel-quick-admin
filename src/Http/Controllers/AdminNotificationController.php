<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Controllers;

use HoangPhamDev\LaravelQuickAdmin\Models\AdminDatabaseNotification;
use HoangPhamDev\LaravelQuickAdmin\Services\AdminNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class AdminNotificationController
{
    public function __construct(private readonly AdminNotifications $notifications)
    {
    }

    public function index(Request $request): Response
    {
        $admin = $request->user(config('lqa.guard'));
        $size = min(100, max(1, (int) config('lqa.per_page')));
        $page = $this->notifications->forAdmin($admin)->orderByDesc('id')->paginate($size);

        return Inertia::render('notifications/index', [
            'entries' => array_map(
                fn (AdminDatabaseNotification $entry): array => $this->notifications->item($entry, $request),
                $page->items(),
            ),
            'pagination' => [
                'page' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'previous' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ],
        ]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $admin = $request->user(config('lqa.guard'));
        $this->notifications->forAdmin($admin)->whereKey($notification)->firstOrFail();

        if ($this->notifications->markRead($admin, $notification)) {
            $this->flash(__('Notification marked as read.'));
        }

        return $this->backToInbox($request);
    }

    public function open(Request $request, string $notification): HttpResponse
    {
        $admin = $request->user(config('lqa.guard'));
        $entry = $this->notifications->forAdmin($admin)->whereKey($notification)->firstOrFail();
        $changed = $this->notifications->markRead($admin, $notification);
        $destination = $this->notifications->destination($entry, $request);
        if ($destination !== null) {
            return Inertia::location($destination);
        }

        if ($changed) {
            $this->flash(__('Notification marked as read.'));
        }

        return $this->backToInbox($request);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $admin = $request->user(config('lqa.guard'));
        if ($this->notifications->markAllRead($admin)) {
            $this->flash(__('All notifications marked as read.'));
        }

        return $this->backToInbox($request);
    }

    private function flash(string $message): void
    {
        Inertia::flash('lqaToast', ['id' => (string) Str::uuid(), 'message' => $message]);
    }

    private function backToInbox(Request $request): RedirectResponse
    {
        $page = $request->integer('page', 1);

        return to_route('lqa.notifications.index', $page > 1 ? ['page' => $page] : []);
    }
}
