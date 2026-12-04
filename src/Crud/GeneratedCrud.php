<?php

namespace HoangPhamDev\LaravelQuickAdmin\Crud;

use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

abstract class GeneratedCrud
{
    public const MODEL = Model::class;
    public const ROUTE = '';
    public const PAGE = '';
    public const KEY = 'id';
    public const FIELDS = [];
    public const KEY_BITS = 64;
    public const KEY_UNSIGNED = false;

    public function index(Request $request): Response
    {
        $this->authorize($request, 'viewAny', static::MODEL);
        $query = $this->query($request);
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', 'string', \Illuminate\Validation\Rule::in($this->fields('sortable'))],
            'direction' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'filter' => ['nullable', 'array'],
            'filter.*' => ['nullable', 'string', 'max:255'],
        ]);

        foreach ($input['filter'] ?? [] as $field => $value) {
            if (!in_array($field, $this->fields('sortable'), true)) {
                throw ValidationException::withMessages(['filter' => __('The selected filter is unavailable.')]);
            }
            $query->where($query->getModel()->qualifyColumn($field), $value);
        }

        $keyword = trim($input['q'] ?? '');
        if ($keyword !== '' && ($searchable = $this->fields('searchable')) !== []) {
            $pattern = '%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(static function (Builder $nested) use ($searchable, $pattern): void {
                foreach ($searchable as $field) {
                    $column = $nested->getQuery()->getGrammar()->wrap($nested->getModel()->qualifyColumn($field));
                    $nested->orWhereRaw($column." LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }

        $sort = $input['sort'] ?? static::KEY;
        $query->reorder($query->getModel()->qualifyColumn($sort), $input['direction'] ?? 'asc');
        if ($sort !== static::KEY) {
            $query->orderBy($query->getModel()->qualifyColumn(static::KEY));
        }
        $perPage = (int) ($input['per_page'] ?? max(1, min(100, (int) config('lqa.per_page', 25))));
        $page = $query->simplePaginate($perPage)
            ->appends($input);
        $records = [];
        $rowActions = [];
        foreach ($page as $record) {
            if (Gate::forUser($this->admin($request))->allows(static::ROUTE.'.view', $record)) {
                $records[] = $this->dto($record);
                $rowActions[] = $this->recordActions($request, $record);
            }
        }

        return Inertia::render(static::PAGE.'/index', [
            'records' => $records,
            'rowActions' => $rowActions,
            'actions' => [
                'index' => $this->url('index'),
                'create' => $this->allowed($request, 'create', static::MODEL) ? $this->url('create') : null,
            ],
            'pagination' => ['page' => $page->currentPage(), 'perPage' => $perPage, 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
            'filters' => $input,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize($request, 'create', static::MODEL);
        $this->scope();

        return Inertia::render(static::PAGE.'/create', [
            'actions' => ['index' => $this->allowed($request, 'viewAny', static::MODEL) ? $this->url('index') : null, 'save' => $this->url('store')],
            'relations' => fn () => $this->relationOptions($request),
        ]);
    }

    public function show(Request $request, string $record): Response
    {
        return $this->recordPage($request, $record, 'view', 'show');
    }

    public function edit(Request $request, string $record): Response
    {
        return $this->recordPage($request, $record, 'update', 'edit');
    }

    public function destroy(Request $request, string $record): RedirectResponse
    {
        $this->mutate($request, $record, 'delete', static function (Model $record): void {
            if (!$record->delete()) {
                throw ValidationException::withMessages(['record' => __('The record could not be deleted.')]);
            }
        });

        return $this->redirect(__('Record deleted.'));
    }

    public function admin(Request $request): Admin
    {
        $admin = $request->user(config('lqa.guard'));
        abort_unless($admin instanceof Admin, 403);

        return $admin;
    }

    public function scope(): CrudScope
    {
        $key = 'lqa.crud.scope.'.static::ROUTE;
        abort_unless(app()->bound($key), 403);
        $scope = app($key);
        abort_unless($scope instanceof CrudScope, 403);

        return $scope;
    }

    public function authorize(Request $request, string $ability, Model|string $subject): void
    {
        Gate::forUser($this->admin($request))->authorize(static::ROUTE.'.'.$ability, $subject);
    }

    public function authorizedRecord(Request $request, string $id, string $ability, bool $lock = false): Model
    {
        $this->authorize($request, 'viewAny', static::MODEL);
        if (in_array(static::FIELDS[static::KEY]['transport'], ['integer', 'integer-string'], true)) {
            abort_unless(IntegerValue::valid($id, static::KEY_BITS, static::KEY_UNSIGNED), 404);
        }
        $query = $this->query($request);
        $record = ($lock ? $query->lockForUpdate() : $query)->findOrFail($id);
        $this->authorize($request, $ability, $record);

        return $record;
    }

    protected function storeValidated(CrudFormRequest $request): RedirectResponse
    {
        $model = new (static::MODEL)();
        $this->write($model, function () use ($request, $model): void {
            $this->authorize($request, 'create', static::MODEL);
            $this->scope();
            $this->save($request, $model);
            // Roll back a creation outside the caller's scope.
            $this->query($request)->findOrFail($model->getKey());
        });

        return $this->redirect(__('Record created.'));
    }

    protected function updateValidated(CrudFormRequest $request, string $record): RedirectResponse
    {
        $this->mutate($request, $record, 'update', function (Model $model) use ($request): void {
            $this->save($request, $model);
            $this->query($request)->findOrFail($model->getKey());
        });

        return $this->redirect(__('Record updated.'));
    }

    private function query(Request $request): Builder
    {
        $model = new (static::MODEL)();
        $query = $model->newQuery()->select(array_map($model->qualifyColumn(...), $this->fields('visible')));
        $admin = $this->admin($request);
        $scope = $this->scope();
        $query->where(function (Builder $restricted) use ($scope, $admin, $query): void {
            $scope->constrain($restricted, $admin);
            if ($restricted->getQuery()->columns !== null) {
                $query->addSelect($restricted->getQuery()->columns);
            }
        });
        if ($model->getConnection()->getDriverName() === 'sqlite') {
            foreach (static::FIELDS as $name => $field) {
                if ($field['visible'] && $field['transport'] === 'decimal-string') {
                    $grammar = $query->getQuery()->getGrammar();
                    $query->selectRaw('CAST('.$grammar->wrap($model->qualifyColumn($name)).' AS TEXT) AS '.$grammar->wrap($name));
                }
            }
        }

        return $query;
    }

    private function fields(string $flag): array
    {
        return array_keys(array_filter(static::FIELDS, static fn (array $field): bool => $field[$flag]));
    }

    private function recordPage(Request $request, string $id, string $ability, string $page): Response
    {
        $record = $this->authorizedRecord($request, $id, $ability);
        $actions = ['index' => $this->url('index'), ...$this->recordActions($request, $record)];
        if ($page === 'edit') {
            $actions['save'] = $this->url('update', $record);
        }

        return Inertia::render(static::PAGE.'/'.$page, [
            'record' => $this->dto($record),
            'actions' => $actions,
            ...($page === 'edit' ? ['relations' => fn () => $this->relationOptions($request)] : []),
        ]);
    }

    private function recordActions(Request $request, Model $record): array
    {
        return [
            'show' => $this->allowed($request, 'view', $record) ? $this->url('show', $record) : null,
            'edit' => $this->allowed($request, 'update', $record) ? $this->url('edit', $record) : null,
            'delete' => $this->allowed($request, 'delete', $record) ? $this->url('destroy', $record) : null,
        ];
    }

    private function allowed(Request $request, string $ability, Model|string $subject): bool
    {
        return Gate::forUser($this->admin($request))->allows(static::ROUTE.'.'.$ability, $subject);
    }

    private function url(string $suffix, ?Model $model = null): string
    {
        return route(static::ROUTE.'.'.$suffix, $model === null ? [] : ['record' => $model->getKey()], absolute: false);
    }

    private function relationOptions(Request $request): array
    {
        $model = new (static::MODEL)();
        $options = [];
        foreach (static::FIELDS as $name => $field) {
            $relation = $field['relation'];
            if (!$field['editable'] || $relation === null) {
                continue;
            }
            $query = $model->getConnection()->table($relation['table']);
            if (!$this->scope()->constrainRelation($query, $this->admin($request), $name)) {
                continue;
            }

            $column = $relation['column'];
            $options[$name] = $query->reorder()->orderBy($column)->limit(50)->pluck($column)
                ->map(static fn ($value): string => (string) $value)->all();
        }

        return $options;
    }

    private function dto(Model $record): array
    {
        $payload = [];
        foreach ($this->fields('visible') as $name) {
            if (array_key_exists($name, $record->getAttributes())) {
                $field = static::FIELDS[$name];
                $payload[$name] = FieldValue::serialize($name, $field['transport'], $record->getRawOriginal($name), $field['validation']['choices'] ?? []);
            }
        }

        return $payload;
    }

    private function save(CrudFormRequest $request, Model $model): void
    {
        $data = $request->values($model);
        if (!$model->forceFill($data)->save()) {
            throw ValidationException::withMessages(['record' => __('The record could not be saved.')]);
        }
    }

    private function mutate(Request $request, string $id, string $ability, \Closure $action): void
    {
        $this->write(new (static::MODEL)(), function () use ($request, $id, $ability, $action): void {
            $action($this->authorizedRecord($request, $id, $ability, lock: true));
        });
    }

    private function write(Model $model, \Closure $action): void
    {
        try {
            $model->getConnection()->transaction($action);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23503', '23505'], true)) {
                throw ValidationException::withMessages(['record' => __('A database constraint prevents this change.')]);
            }

            throw $exception;
        }
    }

    private function redirect(string $message): RedirectResponse
    {
        Inertia::flash('lqaToast', ['id' => (string) Str::uuid(), 'message' => $message]);

        return to_route(static::ROUTE.'.index');
    }
}
