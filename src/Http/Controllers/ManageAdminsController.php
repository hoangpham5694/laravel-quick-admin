<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Controllers;

use Closure;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Support\AdminAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ManageAdminsController
{
    public function index(): Response
    {
        $admins = Admin::query()->orderBy('id')->paginate(min(100, max(1, (int) config('lqa.per_page'))));

        return Inertia::render('admins/index', [
            'accounts' => array_map(static fn (Admin $admin): array => [
                ...AdminAccount::data($admin),
                'edit' => route('lqa.admins.edit', $admin, absolute: false),
            ], $admins->items()),
            'pagination' => [
                '
                
                
                page' => $admins->currentPage(),
                'lastPage' => $admins->lastPage(),
                'previous' => $admins->previousPageUrl(),
                'next' => $admins->nextPageUrl(),
            ],
            'create' => route('lqa.admins.create', absolute: false),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admins/edit', [
            'account' => null,
            'actions' => ['save' => route('lqa.admins.store', absolute: false), 'delete' => null],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...AdminAccount::identityRules(),
            'is_super_user' => ['sometimes', 'boolean'],
            'password' => AdminAccount::passwordRules(),
        ]);
        $this->mutate($request, null, static fn () => AdminAccount::save(new Admin(), $data));

        return to_route('lqa.admins.index');
    }

    public function edit(Request $request, string $admin): Response
    {
        $admin = Admin::query()->findOrFail($admin);
        $self = $admin->is($request->user(config('lqa.guard')));

        return Inertia::render('admins/edit', [
            'account' => AdminAccount::data($admin),
            'actions' => [
                'save' => route('lqa.admins.update', $admin, absolute: false),
                'delete' => $self ? null : route('lqa.admins.destroy', $admin, absolute: false),
            ],
        ]);
    }

    public function update(Request $request, string $admin): RedirectResponse
    {
        $admin = Admin::query()->findOrFail($admin);
        $data = $request->validate([
            ...AdminAccount::identityRules($admin),
            'is_super_user' => ['sometimes', 'boolean'],
            'password' => AdminAccount::passwordRules(required: false),
        ]);

        $this->mutate($request, $admin->getKey(), static function (Admin $target, bool $self) use ($data): void {
            if ($self && !(bool) ($data['is_super_user'] ?? true)) {
                throw ValidationException::withMessages(['is_super_user' => __('You cannot remove your own super-user access.')]);
            }

            $password = $data['password'] ?? null;
            unset($data['password']);

            if ($password !== null) {
                if ($self) {
                    throw ValidationException::withMessages(['password' => __('Change your own password from Profile.')]);
                }

                $target->setRememberToken(Str::random(60));
                $data['password'] = $password;
            }

            AdminAccount::save($target, $data);
        });

        return to_route('lqa.admins.edit', $admin);
    }

    public function destroy(Request $request, string $admin): RedirectResponse
    {
        $this->mutate($request, $admin, static function (Admin $target, bool $self): void {
            abort_if($self, 403);
            $target->delete();
        });

        return to_route('lqa.admins.index');
    }

    private function mutate(Request $request, int|string|null $targetId, Closure $change): void
    {
        $actorId = $request->user(config('lqa.guard'))->getKey();

        DB::transaction(static function () use ($actorId, $targetId, $change): void {
            // Lock in a stable order so two managers cannot remove each other's access concurrently.
            $accounts = Admin::query()->whereKey([$actorId, $targetId ?? $actorId])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $accounts->get($actorId);
            abort_unless($actor, 403);
            Gate::forUser($actor)->authorize(AdminAccount::MANAGE);

            if ($targetId === null) {
                $change();

                return;
            }

            $target = $accounts->get($targetId);
            abort_unless($target, 404);
            $change($target, $actor->is($target));
        }, attempts: 3);
    }
}
