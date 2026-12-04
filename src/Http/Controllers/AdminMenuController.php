<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Controllers;

use HoangPhamDev\LaravelQuickAdmin\Enums\AdminMenuLinkType;
use HoangPhamDev\LaravelQuickAdmin\Services\AdminMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class AdminMenuController
{
    public function __construct(private readonly AdminMenu $menu)
    {
    }

    public function index(): Response
    {
        return Inertia::render('menu/index', [
            'items' => $this->menu->editorItems(),
            'linkTypes' => array_map(static fn (AdminMenuLinkType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ], AdminMenuLinkType::cases()),
            'actions' => [
                'store' => route('lqa.menu.store', absolute: false),
                'reorder' => route('lqa.menu.reorder', absolute: false),
                'import' => route('lqa.menu.import', absolute: false),
                'export' => route('lqa.menu.export', absolute: false),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->menu->save($request->all());

        return $this->saved(__('Menu item added.'));
    }

    public function update(Request $request, int $item): RedirectResponse
    {
        $this->menu->save($request->all(), $item);

        return $this->saved(__('Menu item saved.'));
    }

    public function destroy(int $item): RedirectResponse
    {
        $this->menu->delete($item);

        return $this->saved(__('Menu item removed.'));
    }

    public function reorder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'parent_id' => ['present', 'nullable', 'integer', 'min:1'],
            'position' => ['required', 'integer', 'min:0'],
        ]);
        $this->menu->move((int) $data['id'], isset($data['parent_id']) ? (int) $data['parent_id'] : null, (int) $data['position']);

        return to_route('lqa.menu.index');
    }

    public function export(): JsonResponse
    {
        return response()->json($this->menu->export(), headers: [
            'Content-Disposition' => 'attachment; filename="lqa-menu.json"',
        ], options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate(['document' => ['required', 'string'], 'confirm' => ['accepted']]);
        $this->menu->import($data['document']);

        return $this->saved(__('Menu imported.'));
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('lqaToast', ['id' => (string) Str::uuid(), 'message' => $message]);

        return to_route('lqa.menu.index');
    }
}
