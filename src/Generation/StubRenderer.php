<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

use Illuminate\Foundation\Application;
use Illuminate\Support\Str;
use RuntimeException;

final class StubRenderer
{
    public function __construct(
        private readonly Application $app,
        private readonly ResourceDefinitionFactory $definitions,
    ) {
    }

    /** @return array<string,string> */
    public function render(GenerationPreview $preview): array
    {
        $resource = $preview->schema === null ? null : $preview->resource($this->definitions);
        $slug = basename($preview->uri);
        $namespace = rtrim($this->app->getNamespace(), '\\');
        $controller = basename($preview->files[$preview->source?->createModel ? 1 : 0], '.php');
        $extraRoutes = '';
        if ($preview->bulkDelete) {
            $extraRoutes .= "\n        Route::post('/bulk-delete', 'bulkDestroy')->name('bulk-delete');";
        }
        foreach ($resource?->fields ?? [] as $field) {
            if (($field->relation['async'] ?? false) && $field->editable) {
                $extraRoutes .= "\n        Route::get('/relations/{field}', 'searchRelation')->name('relations.search');"
                    ."\n        Route::get('/{record}/relations/{field}', 'searchRelation')->name('relations.edit');";
                break;
            }
        }
        $files = [];
        foreach ($preview->files as $path) {
            $class = basename($path, '.php');
            $files[$path] = match (true) {
                str_starts_with($path, 'routes/lqa/') => $this->stub('routes.php', [
                    'slug' => $this->php($slug),
                    'routePrefix' => $this->php(substr($preview->indexRoute, 0, -strlen('index'))),
                    'controller' => $namespace.'\\Http\\Controllers\\Lqa\\'.$controller,
                    'recordRoutes' => $resource === null
                        ? "        Route::get('/{record}/edit', 'edit')->name('edit');"
                        : "        Route::get('/{record}/edit', 'edit')->name('edit');\n        Route::get('/{record}', 'show')->name('show');\n        Route::post('/', 'store')->name('store');\n        Route::match(['PUT', 'PATCH'], '/{record}', 'update')->name('update');\n        Route::delete('/{record}', 'destroy')->name('destroy');".$extraRoutes,
                ]),
                str_ends_with($path, '/'.$controller.'.php') => $resource !== null
                    ? $this->crudController($resource, $preview->schema, $namespace, $controller, $preview->bulkDelete)
                    : $this->stub('controller.php', [
                    'namespace' => $namespace.'\\Http\\Controllers\\Lqa',
                    'class' => $controller,
                    'indexGate' => '',
                    'createGate' => '',
                    'indexPage' => $this->php($slug.'/index'),
                    'createPage' => $this->php($slug.'/create'),
                    'recordMethods' => $this->recordMethods($slug),
                ]),
                str_ends_with($path, '.php') && str_contains($path, '/Models/') => $this->model($resource, $preview->schema),
                str_ends_with($path, '.php') && str_contains($path, '/Requests/') => $this->stub('request.php', [
                    'namespace' => $namespace.'\\Http\\Requests\\Lqa', 'class' => $class,
                    'controller' => $namespace.'\\Http\\Controllers\\Lqa\\'.$controller,
                    'updating' => $this->php(str_starts_with($class, 'Update')),
                ]),
                str_ends_with($path, '.php') && str_contains($path, '/Policies/') => $this->stub('policy.php', [
                    'namespace' => $namespace.'\\Policies', 'class' => $class,
                    'methods' => $this->policyMethods($resource),
                ]),
                str_contains($path, '/components/') => $this->component($path, $resource),
                str_ends_with($path, '.ts') => $this->stub('types.ts', [
                    'fields' => implode("\n", array_map(fn (FieldDefinition $field): string =>
                        '    '.$this->json($field->name).': '.$field->typescript,
                        array_filter($resource->fields, static fn (FieldDefinition $field): bool => $field->visible))),
                ]),
                str_ends_with($path, '.tsx') => $resource === null
                    ? $this->stub('page.tsx', ['title' => $this->json($preview->title)])
                    : $this->crudPage($path, $resource),
                default => throw new RuntimeException('No generator stub matches ['.$path.'].'),
            };
        }

        return $files;
    }

    private function crudController(ResourceDefinition $resource, SchemaMetadata $schema, string $namespace, string $controller, bool $bulkDelete): string
    {
        $name = class_basename($resource->source->modelClass);
        $fields = [];
        foreach ($resource->fields as $field) {
            if ($field->visible || $field->editable) {
                $fields[$field->name] = [
                    'transport' => $field->transport, 'visible' => $field->visible, 'editable' => $field->editable,
                    'searchable' => $field->searchable, 'sortable' => $field->sortable,
                    'validation' => $field->validation, 'relation' => $field->relation,
                ];
            }
        }
        $key = $schema->columns[$resource->primaryKey];

        return $this->stub('crud-controller.php', [
            'namespace' => $namespace.'\Http\Controllers\Lqa',
            'class' => $controller,
            'storeRequest' => $namespace.'\Http\Requests\Lqa\Store'.$name.'Request',
            'updateRequest' => $namespace.'\Http\Requests\Lqa\Update'.$name.'Request',
            'storeClass' => 'Store'.$name.'Request',
            'updateClass' => 'Update'.$name.'Request',
            'model' => $resource->source->modelClass,
            'route' => $this->php($resource->routeName),
            'page' => $this->php($resource->pagePath),
            'key' => $this->php($resource->primaryKey),
            'keyBits' => $this->php($key->integerBits ?? 64),
            'keyUnsigned' => $this->php($key->unsigned),
            'fields' => $this->php($fields),
            'bulkDelete' => $bulkDelete ? "\n    public const BULK_DELETE = true;" : '',
        ]);
    }

    private function recordMethods(string $slug): string
    {
        $page = $this->php($slug.'/edit');

        return <<<PHP

    public function edit(Request \$request, string \$record): Response
    {
        return Inertia::render({$page});
    }
PHP;
    }

    private function model(ResourceDefinition $resource, SchemaMetadata $schema): string
    {
        $class = $resource->source->modelClass;
        $field = $resource->fields[$resource->primaryKey];

        return $this->stub('model.php', [
            'namespace' => substr($class, 0, strrpos($class, '\\')),
            'class' => class_basename($class),
            'table' => $this->php($resource->source->table),
            'traits' => ($schema->columns['deleted_at']->nullable ?? false) && ($schema->columns['deleted_at']->kind ?? null) === 'datetime'
                ? "    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n" : '',
            'connection' => $this->php($resource->source->connection),
            'primaryKey' => $this->php($resource->primaryKey),
            'fillable' => $this->php(array_keys(array_filter($resource->fields, static fn (FieldDefinition $field): bool => $field->editable))),
            'keyType' => $this->php($field->transport === 'integer' ? 'int' : 'string'),
            'incrementing' => $this->php($schema->columns[$resource->primaryKey]->autoIncrement),
            'timestamps' => $this->php(isset($resource->fields['created_at'], $resource->fields['updated_at'])),
        ]);
    }

    private function policyMethods(ResourceDefinition $resource): string
    {
        $methods = [];
        foreach ($resource->abilities as $ability) {
            $method = $ability['policy'];
            $record = $ability['subject'] === 'record' ? ', \\'.$resource->source->modelClass.' $record' : '';
            $methods[$method] = "    public function {$method}(Admin \$admin{$record}): bool\n    {\n        return false;\n    }";
        }

        return implode("\n\n", $methods);
    }

    private function component(string $path, ?ResourceDefinition $resource): string
    {
        if ($resource === null) {
            return $this->stub('fields.tsx', ['exportName' => 'formFields', 'fields' => '[]']);
        }

        if (str_ends_with($path, '/columns.tsx')) {
            $columns = array_filter($resource->fields, static fn (FieldDefinition $field): bool => $field->visible);

            return $this->stub('fields.tsx', [
                'exportName' => 'columns',
                'fields' => $this->json(array_values(array_map(static fn (FieldDefinition $field): array => [
                    'name' => $field->name, 'label' => $field->label ?? Str::headline($field->name),
                    'sortable' => $field->sortable, 'searchable' => $field->searchable,
                ], $columns))),
            ]);
        }

        $editable = array_filter($resource->fields, static fn (FieldDefinition $field): bool => $field->editable);

        return $this->stub('crud-form.tsx', [
            'typeImport' => $this->json('@lqa/types/'.$this->componentName($resource)),
            'fields' => $this->json(array_values(array_map(static fn (FieldDefinition $field): array => [
                'name' => $field->name, 'label' => $field->label ?? Str::headline($field->name), 'input' => $field->input,
                'nullable' => $field->nullable, 'required' => $field->validation['requiredOnCreate'],
                'hasDefault' => $field->default !== null, 'length' => $field->validation['length'],
                'choices' => $field->validation['choices'],
            ], $editable))),
        ]);
    }

    private function crudPage(string $path, ResourceDefinition $resource): string
    {
        $page = basename($path, '.tsx');
        $component = $this->componentName($resource);
        $values = [
            'title' => $this->json(match ($page) {
                'create' => 'Add record · '.$resource->title,
                'edit' => 'Edit record · '.$resource->title,
                'show' => 'Record details · '.$resource->title,
                default => $resource->title,
            }),
            'typeImport' => $this->json('@lqa/types/'.$component),
            'formImport' => $this->json('./components/'.$component.'-form'),
            'primaryKey' => $this->json($resource->primaryKey),
        ];

        return $this->stub(match ($page) {
            'index' => 'crud-index.tsx',
            'create', 'edit' => 'crud-form-page.tsx',
            'show' => 'crud-show.tsx',
        }, $values);
    }

    private function componentName(ResourceDefinition $resource): string
    {
        return Str::kebab(Str::studly(class_basename($resource->source->modelClass)));
    }

    private function stub(string $file, array $values): string
    {
        $path = __DIR__.'/../../stubs/generator/'.$file.'.stub';
        $customDirectory = config('lqa.generator.stubs');
        if (is_string($customDirectory) && $customDirectory !== '') {
            if (!preg_match('~\A[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\z~', $customDirectory)) {
                throw new RuntimeException('Custom stubs must use a host-relative directory.');
            }
            $custom = $this->app->basePath($customDirectory.'/'.$file.'.stub');
            if (is_file($custom)) {
                $path = $custom;
            }
        }
        $stub = is_file($path) ? file_get_contents($path) : false;
        if ($stub === false) {
            throw new RuntimeException('Missing generator stub ['.$file.'].');
        }

        return preg_replace_callback('/\{\{(\w+)\}\}/', static fn (array $token): string =>
            $values[$token[1]] ?? throw new RuntimeException('Unknown stub placeholder ['.$token[1].'].'),
            $stub);
    }

    private function php(mixed $value): string
    {
        return var_export($value, true);
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_PRETTY_PRINT);
    }
}
