<?php

namespace HoangPhamDev\LaravelQuickAdmin\Services;

use Closure;
use HoangPhamDev\LaravelQuickAdmin\Crud\GeneratedCrud;
use HoangPhamDev\LaravelQuickAdmin\Enums\AdminMenuLinkType;
use HoangPhamDev\LaravelQuickAdmin\Http\Middleware\RequireSuperUser;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Models\AdminMenuItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

final class AdminMenu
{
    public const MANAGE = 'lqa.menu.manage';

    public function navigation(Admin $admin, Request $request): array
    {
        $items = AdminMenuItem::query()->where('is_active', true)->ordered()->get()->groupBy('parent_id');
        $gate = Gate::forUser($admin);
        $abilities = [];

        $walk = static function (?int $parent) use (&$walk, $items, $admin, $gate, $request, &$abilities): array {
            $nodes = [];
            foreach ($items->get($parent ?? '', []) as $item) {
                $route = $item->link_type === AdminMenuLinkType::Route && is_string($item->target)
                    ? Route::getRoutes()->getByName($item->target) : null;
                if (!$admin->is_super_user && $route !== null
                    && in_array(RequireSuperUser::class, Route::gatherRouteMiddleware($route), true)) {
                    continue;
                }
                if ($item->permission !== null && $item->permission !== '') {
                    $controller = $route?->getControllerClass();
                    $generated = $controller !== null && is_subclass_of($controller, GeneratedCrud::class)
                        && $item->permission === $controller::ROUTE.'.viewAny';
                    $abilityKey = $item->permission.'|'.($generated ? $controller : '');
                    if (!($abilities[$abilityKey] ??= $generated
                        ? $controller::canAccess($admin, 'viewAny', $controller::MODEL)
                        : $gate->allows($item->permission))) {
                        continue;
                    }
                }

                $href = MenuDestination::href($item);
                $children = $walk($item->id);
                if ($href === null && $children === []) {
                    continue;
                }

                $active = $href !== null && (
                    $href === $request->getRequestUri() || $href === $request->fullUrl()
                    || $href === $request->getPathInfo() || $href === $request->url()
                );
                $nodes[] = [
                    'id' => $item->id,
                    'title' => $item->title,
                    'href' => $href,
                    'newTab' => $item->target_window === '_blank',
                    'active' => $active,
                    'children' => $children,
                ];
            }

            return $nodes;
        };

        return $walk(null);
    }

    public function editorItems(): array
    {
        return AdminMenuItem::query()->ordered()->get()->map(static fn (AdminMenuItem $item): array => [
            'id' => $item->id,
            'parent_id' => $item->parent_id,
            ...$item->only(array_keys(self::rules())),
        ])->all();
    }

    public function save(array $input, ?int $id = null): void
    {
        $attributes = $this->attributes($input);
        $parent = Validator::make($input, ['parent_id' => ['nullable', 'integer', 'min:1']])->validate();
        $parentId = isset($parent['parent_id']) ? (int) $parent['parent_id'] : null;

        try {
            $this->mutate(function (Collection $items) use ($attributes, $id, $parentId): void {
                $item = $id === null ? new AdminMenuItem() : $this->find($items, $id);
                $this->validateParent($items, $id, $parentId);
                if ($items->contains(static fn (AdminMenuItem $existing): bool =>
                    $existing->id !== $id && strcasecmp($existing->key, $attributes['key']) === 0
                )) {
                    throw ValidationException::withMessages(['key' => __('A menu item already uses this key.')]);
                }
                $oldParent = $item->parent_id;
                $data = $attributes;
                // Creation and a parent change append to the destination group.
                if ($id === null || $item->parent_id !== $parentId) {
                    $siblings = $this->siblings($items, $parentId);
                    $this->persistOrder($siblings, $parentId);
                    $data['sort_order'] = count($siblings);
                } else {
                    unset($data['sort_order']);
                }

                $item->fill([...$data, 'parent_id' => $parentId])->save();
                if ($id !== null && $oldParent !== $parentId) {
                    $this->persistOrder($this->siblings($items, $oldParent), $oldParent);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['key' => __('A menu item already uses this key.')]);
        }
    }

    public function move(int $id, ?int $parentId, int $position): void
    {
        $this->mutate(function (Collection $items) use ($id, $parentId, $position): void {
            $item = $this->find($items, $id);
            $this->validateParent($items, $id, $parentId);
            $siblings = $this->siblings($items, $parentId, $id);

            if ($position > count($siblings)) {
                throw ValidationException::withMessages(['position' => __('The menu position does not exist.')]);
            }

            array_splice($siblings, $position, 0, [$item]);
            $oldParent = $item->parent_id;
            $this->persistOrder($siblings, $parentId);
            if ($oldParent !== $parentId) {
                $this->persistOrder($this->siblings($items, $oldParent), $oldParent);
            }
        });
    }

    public function delete(int $id): void
    {
        $this->mutate(function (Collection $items) use ($id): void {
            $item = $this->find($items, $id);
            if ($this->siblings($items, $id) !== []) {
                throw ValidationException::withMessages(['menu' => __('Move or remove the child items first.')]);
            }

            $item->delete();
            $this->persistOrder($this->siblings($items, $item->parent_id, $id), $item->parent_id);
        });
    }

    public function export(): array
    {
        $items = AdminMenuItem::query()->ordered()->get()->keyBy('id');

        return [
            'version' => 1,
            'items' => $items->map(static fn (AdminMenuItem $item): array => [
                ...$item->only(array_keys(self::rules())),
                'parent_key' => $items->get($item->parent_id)?->key,
            ])->values()->all(),
        ];
    }

    public function import(string $json, bool $replaceExisting = true): void
    {
        try {
            $shape = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['document' => __('The menu file must contain valid JSON.')]);
        }

        if (!$shape instanceof stdClass || !is_array($shape->items ?? null)) {
            throw ValidationException::withMessages(['document' => __('The menu document must contain an items list.')]);
        }

        $document = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        $validator = Validator::make(['document' => $document], [
            'document' => ['required', 'array:version,items'],
            'document.version' => ['required', 'integer', 'in:1'],
            'document.items' => ['present', 'array', 'list'],
            'document.items.*' => ['required', 'array:parent_key,'.implode(',', array_keys(self::rules()))],
            'document.items.*.parent_key' => ['present', 'nullable', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            throw ValidationException::withMessages(['document' => $validator->errors()->first()]);
        }

        $data = [];
        $parents = [];
        foreach ($document['items'] as $row) {
            try {
                $values = $this->attributes($row);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(['document' => $exception->validator->errors()->first()]);
            }
            $key = strtolower($values['key']);
            if (array_key_exists($key, $parents)) {
                throw ValidationException::withMessages(['document' => __('Menu keys must be unique.')]);
            }
            $parents[$key] = $row['parent_key'] === null ? null : strtolower($row['parent_key']);
            $data[$key] = $values;
        }

        foreach ($parents as $key => $parent) {
            $visited = [$key => true];
            while ($parent !== null) {
                if (!array_key_exists($parent, $parents) || isset($visited[$parent])) {
                    throw ValidationException::withMessages(['document' => __('Menu parents must exist and cannot form a cycle.')]);
                }
                $visited[$parent] = true;
                $parent = $parents[$parent];
            }
        }

        $this->mutate(static function (Collection $items) use ($data, $parents, $replaceExisting): void {
            if (!$replaceExisting && $items->isNotEmpty()) {
                throw ValidationException::withMessages(['document' => __('The menu contains items. Use --force to replace the current menu.')]);
            }

            AdminMenuItem::query()->whereKey($items->modelKeys())->delete();
            $created = [];
            foreach ($data as $key => $row) {
                $created[$key] = AdminMenuItem::query()->create($row);
            }
            foreach ($parents as $key => $parent) {
                if ($parent !== null) {
                    $created[$key]->update(['parent_id' => $created[$parent]->id]);
                }
            }
        });
    }

    private function attributes(array $input): array
    {
        $values = Validator::make($input, self::rules())->validate();
        $type = AdminMenuLinkType::from($values['link_type']);
        $target = $values['target'] ?? null;
        $parameters = $values['parameters'] ?? null;

        if (!MenuDestination::valid($type, $target)) {
            throw ValidationException::withMessages(['target' => __('Enter a valid destination for the selected link type.')]);
        }

        if ($parameters !== null && ($type !== AdminMenuLinkType::Route
            || array_filter($parameters, static fn (mixed $value): bool => !is_scalar($value)))) {
            throw ValidationException::withMessages(['parameters' => __('Route parameters must contain only scalar values.')]);
        }

        return array_replace([
            'icon' => null, 'target' => null, 'parameters' => null, 'permission' => null, 'sort_order' => 0,
        ], $values);
    }

    private static function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:255', 'regex:/\A[a-zA-Z0-9][a-zA-Z0-9._-]*\z/'],
            'title' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'link_type' => ['required', Rule::enum(AdminMenuLinkType::class)],
            'target' => ['nullable', 'string', 'max:255'],
            'parameters' => ['nullable', 'array'],
            'permission' => ['nullable', 'string', 'max:255'],
            'target_window' => ['required', Rule::in(['_self', '_blank'])],
            'is_active' => ['required', 'boolean'],
        ];
    }

    private function mutate(Closure $operation): void
    {
        DB::transaction(static function () use ($operation): void {
            $operation(AdminMenuItem::query()->orderBy('id')->lockForUpdate()->get()->keyBy('id'));
        }, attempts: 3);
    }

    private function find(Collection $items, int $id): AdminMenuItem
    {
        $item = $items->get($id);
        abort_unless($item, 404);

        return $item;
    }

    private function validateParent(Collection $items, ?int $id, ?int $parentId): void
    {
        $visited = $id === null ? [] : [$id => true];
        while ($parentId !== null) {
            if (isset($visited[$parentId]) || !$items->has($parentId)) {
                throw ValidationException::withMessages(['parent_id' => __('Choose an existing parent outside this item’s subtree.')]);
            }
            $visited[$parentId] = true;
            $parentId = $items->get($parentId)->parent_id;
        }
    }

    private function siblings(Collection $items, ?int $parentId, ?int $except = null): array
    {
        return $items->filter(static fn (AdminMenuItem $item): bool =>
            $item->parent_id === $parentId && $item->id !== $except
        )->sortBy(['sort_order', 'id'])->values()->all();
    }

    private function persistOrder(array $siblings, ?int $parentId): void
    {
        foreach ($siblings as $index => $item) {
            $item->fill(['parent_id' => $parentId, 'sort_order' => $index]);
            if ($item->isDirty()) {
                $item->save();
            }
        }
    }
}
