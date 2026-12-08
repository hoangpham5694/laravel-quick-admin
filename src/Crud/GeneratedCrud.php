<?php

namespace HoangPhamDev\LaravelQuickAdmin\Crud;

use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Auth\Access\Response as AccessResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
    public const BULK_DELETE = false;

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

        $this->matchKeyword($query, trim($input['q'] ?? ''), $this->fields('searchable'));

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
            if ($this->allowed($request, 'view', $record)) {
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
                ...(static::BULK_DELETE ? ['bulkDelete' => $this->url('bulk-delete')] : []),
            ],
            'pagination' => ['page' => $page->currentPage(), 'perPage' => $perPage, 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
            'filters' => $input,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize($request, 'create', static::MODEL);
        $this->scope($this->admin($request));

        return Inertia::render(static::PAGE.'/create', [
            'actions' => ['index' => $this->allowed($request, 'viewAny', static::MODEL) ? $this->url('index') : null, 'save' => $this->url('store')],
            'relations' => fn () => $this->relationOptions($request),
            'relationSearch' => $this->relationSearchUrls(),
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

    public function bulkDestroy(Request $request): RedirectResponse
    {
        abort_unless(static::BULK_DELETE, 404);
        $input = $request->validate(['records' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'records.*' => ['required', 'string', 'distinct', 'max:255']]);
        $ids = $input['records'];
        sort($ids, SORT_STRING);

        $this->write(new (static::MODEL)(), function () use ($request, $ids): void {
            foreach ($ids as $id) {
                $record = $this->authorizedRecord($request, $id, 'delete', lock: true);
                if (!$record->delete()) {
                    throw ValidationException::withMessages(['record' => __('The record could not be deleted.')]);
                }
            }
        });

        return $this->redirect(__('Deleted :count records.', ['count' => count($ids)]));
    }

    public function searchRelation(Request $request, string ...$parameters): JsonResponse
    {
        $name = $parameters[array_key_last($parameters)] ?? '';
        $field = static::FIELDS[$name] ?? [];
        $relation = $field['relation'] ?? null;
        abort_unless(($field['editable'] ?? false) && ($relation['async'] ?? false), 404);
        if (count($parameters) === 2) {
            $this->authorizedRecord($request, $parameters[0], 'update');
        } else {
            $this->authorize($request, 'create', static::MODEL);
        }

        $admin = $this->admin($request);
        $model = new (static::MODEL)();
        $query = $model->getConnection()->table($relation['table']);
        $scope = $this->scope($admin);
        if ($scope !== null) {
            $allowed = false;
            $query->where(function ($restricted) use ($scope, $admin, $name, &$allowed): void {
                $allowed = $scope->constrainRelation($restricted, $admin, $name);
            });
            if (!$allowed) {
                return response()->json(['values' => [], 'more' => false]);
            }
        }
        $input = $request->validate(['q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000']]);
        $keyword = trim($input['q'] ?? '');
        $column = $relation['column'];
        if ($keyword !== '') {
            $sqlColumn = $query->getGrammar()->wrap($column);
            $cast = $model->getConnection()->getDriverName() === 'mysql' ? 'CHAR' : 'TEXT';
            $pattern = '%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("CAST(".$sqlColumn." AS ".$cast.") LIKE ? ESCAPE '!'", [$pattern]);
        }

        $values = $query->reorder()->orderBy($column)
            ->offset(((int) ($input['page'] ?? 1) - 1) * 25)->limit(26)->pluck($column);
        return response()->json(['values' => $values->take(25)->map(static fn ($value): string => (string) $value)->all(),
            'more' => $values->count() > 25]);
    }

    private function relationSearchUrls(?Model $record = null): array
    {
        $urls = [];
        foreach (static::FIELDS as $name => $field) {
            if ($field['editable'] && ($field['relation']['async'] ?? false)) {
                $suffix = $record === null ? 'relations.search' : 'relations.edit';
                $parameters = ['field' => $name];
                if ($record !== null) {
                    $parameters['record'] = $record->getKey();
                }
                $urls[$name] = route(static::ROUTE.'.'.$suffix, $parameters, absolute: false);
            }
        }

        return $urls;
    }

    public function admin(Request $request): Admin
    {
        $admin = $request->user(config('lqa.guard'));
        abort_unless($admin instanceof Admin, 403);

        return $admin;
    }

    public function scope(Admin $admin): ?CrudScope
    {
        $key = 'lqa.crud.scope.'.static::ROUTE;
        if ($admin->is_super_user || !app()->bound($key)) {
            return null;
        }

        $scope = app($key);
        abort_unless($scope instanceof CrudScope, 403);

        return $scope;
    }

    public function authorize(Request $request, string $ability, Model|string $subject): void
    {
        static::access($this->admin($request), $ability, $subject)->authorize();
    }

    public static function canAccess(Admin $admin, string $ability, Model|string $subject): bool
    {
        return static::access($admin, $ability, $subject)->allowed();
    }

    private static function access(Admin $admin, string $ability, Model|string $subject): AccessResponse
    {
        if ($admin->is_super_user) {
            return AccessResponse::allow();
        }

        $name = static::ROUTE.'.'.$ability;
        $gate = Gate::forUser($admin);
        $result = $gate->raw($name, $subject);

        if ($result instanceof AccessResponse) {
            return $result;
        }

        return ($result ?? !$gate->has($name)) ? AccessResponse::allow() : AccessResponse::deny();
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
        $this->writeUploads($model, function (array &$newPaths) use ($request, $model): void {
            $this->authorize($request, 'create', static::MODEL);
            $this->scope($this->admin($request));
            $this->save($request, $model, $newPaths);
            // Roll back a creation outside the caller's scope.
            $this->query($request)->findOrFail($model->getKey());
        });

        return $this->redirect(__('Record created.'));
    }

    protected function updateValidated(CrudFormRequest $request, string $record): RedirectResponse
    {
        $this->writeUploads(new (static::MODEL)(), function (array &$newPaths) use ($request, $record): void {
            $model = $this->authorizedRecord($request, $record, 'update', lock: true);
            $this->save($request, $model, $newPaths);
            $this->query($request)->findOrFail($model->getKey());
        });

        return $this->redirect(__('Record updated.'));
    }

    public function searchRecords(Admin $admin, string $keyword): Builder
    {
        $query = $this->recordsFor($admin);
        $searchable = array_intersect($this->fields('searchable'), $this->fields('visible'));
        if ($searchable === [] || trim($keyword) === '') {
            return $query->whereRaw('1 = 0');
        }

        $this->matchKeyword($query, $keyword, $searchable);

        return $query;
    }

    private function query(Request $request): Builder
    {
        return $this->recordsFor($this->admin($request));
    }

    private function recordsFor(Admin $admin): Builder
    {
        $model = new (static::MODEL)();
        $query = $model->newQuery()->select(array_map($model->qualifyColumn(...), $this->fields('visible')));
        if ($scope = $this->scope($admin)) {
            $query->where(function (Builder $restricted) use ($scope, $admin, $query): void {
                $scope->constrain($restricted, $admin);
                if ($restricted->getQuery()->columns !== null) {
                    $query->addSelect($restricted->getQuery()->columns);
                }
            });
        }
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

    private function matchKeyword(Builder $query, string $keyword, array $searchable): void
    {
        if ($keyword !== '' && $searchable !== []) {
            $pattern = '%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(static function (Builder $nested) use ($searchable, $pattern): void {
                foreach ($searchable as $field) {
                    $column = $nested->getQuery()->getGrammar()->wrap($nested->getModel()->qualifyColumn($field));
                    $nested->orWhereRaw($column." LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }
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
            ...($page === 'edit' ? ['relations' => fn () => $this->relationOptions($request),
                'relationSearch' => $this->relationSearchUrls($record)] : []),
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
        return static::canAccess($this->admin($request), $ability, $subject);
    }

    private function url(string $suffix, ?Model $model = null): string
    {
        return route(static::ROUTE.'.'.$suffix, $model === null ? [] : ['record' => $model->getKey()], absolute: false);
    }

    private function relationOptions(Request $request): array
    {
        $model = new (static::MODEL)();
        $options = [];
        $admin = $this->admin($request);
        $scope = $this->scope($admin);
        foreach (static::FIELDS as $name => $field) {
            $relation = $field['relation'];
            if (!$field['editable'] || $relation === null || ($relation['async'] ?? false)) {
                continue;
            }
            $query = $model->getConnection()->table($relation['table']);
            if ($scope !== null && !$scope->constrainRelation($query, $admin, $name)) {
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

    private function writeUploads(Model $model, \Closure $action): void
    {
        $newPaths = [];
        try {
            $this->write($model, function () use ($action, &$newPaths): void {
                $action($newPaths);
            });
        } catch (\Throwable $exception) {
            if ($newPaths !== []) {
                Storage::disk(config('lqa.crud.upload_disk', 'local'))->delete($newPaths);
            }

            throw $exception;
        }
    }

    private function save(CrudFormRequest $request, Model $model, array &$newPaths): void
    {
        $data = $request->values($model);
        foreach ($data as $field => $value) {
            if (!isset(static::FIELDS[$field]['validation']['upload'])) {
                continue;
            }

            $disk = config('lqa.crud.upload_disk', 'local');
            $directory = 'lqa/'.substr(hash('sha256', static::ROUTE.':'.$field), 0, 16);
            if ($value instanceof UploadedFile) {
                $path = $value->store($directory, $disk);
                if ($path === false) {
                    throw ValidationException::withMessages([$field => __('The file could not be stored.')]);
                }

                $newPaths[] = $path;
                $data[$field] = $path;
            }
            $previous = $model->getRawOriginal($field);
            if (is_string($previous) && dirname($previous) === $directory
                && preg_match('/^[a-zA-Z0-9]{40}\.[a-zA-Z0-9]+$/D', basename($previous))) {
                $model->getConnection()->afterCommit(static function () use ($disk, $previous): void {
                    try {
                        Storage::disk($disk)->delete($previous);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                });
            }
        }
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
