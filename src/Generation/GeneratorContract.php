<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

use HoangPhamDev\LaravelQuickAdmin\Support\FrontendPaths;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionClass;
use RuntimeException;
use Throwable;

final class GeneratorContract
{
    public function __construct(
        private readonly Application $app,
        private readonly Repository $config,
        private readonly DatabaseManager $database,
        private readonly FrontendPaths $frontend,
        private readonly SchemaInspector $inspector,
    ) {
    }

    public function ui(string $name, ?string $route, ?string $title, bool $withMenu): GenerationPreview
    {
        $this->className($name, 'UI resource name');
        $slug = $this->slug($route ?? Str::kebab(Str::pluralStudly(Str::studly($name))));
        $label = $this->label($title ?? Str::headline($slug));
        $pages = $this->frontend->scripts().'/pages/'.$slug;
        $app = $this->appDirectory();

        return $this->preview($slug, $label, [
            $app.'/Http/Controllers/Lqa/'.$name.'Controller.php',
            'routes/lqa/'.$slug.'.php',
            $pages.'/index.tsx',
            $pages.'/create.tsx',
            $pages.'/edit.tsx',
            $pages.'/components/form.tsx',
        ], $withMenu);
    }

    public function crud(
        ?string $model,
        ?string $table,
        ?string $modelClass,
        ?string $connection,
        ?string $route,
        ?string $title,
        bool $withPolicy,
        bool $withMenu,
        ?string $schemaPath = null,
        bool $bulkDelete = false,
    ): GenerationPreview {
        if (($model === null) === ($table === null)) {
            throw new InvalidArgumentException('Provide exactly one of --model or --table.');
        }
        if ($model !== null && $modelClass !== null) {
            throw new InvalidArgumentException('--model-class can only be used with --table.');
        }

        // Validate explicit output options before looking up host models or contacting the database.
        if ($route !== null) {
            $this->slug($route);
        }
        if ($title !== null) {
            $this->label($title);
        }

        $connection = $connection === null ? null : $this->connection($connection);
        [$source, $instance] = $model === null
            ? $this->tableSource($table, $modelClass, $connection)
            : $this->modelSource($model, $connection);
        $name = class_basename($source->modelClass);
        $slug = $this->slug($route ?? ($model === null
            ? Str::kebab(Str::studly($source->table))
            : Str::kebab(Str::pluralStudly(Str::studly($name)))));
        $label = $this->label($title ?? Str::headline($slug));
        $overrides = $schemaPath === null ? [] : SchemaOverrides::read($schemaPath);
        $schema = $this->inspector->inspect($source, $instance);

        $pages = $this->frontend->scripts().'/pages/'.$slug;
        $component = Str::kebab(Str::studly($name));
        $app = $this->appDirectory();
        $files = [
            $app.'/Http/Controllers/Lqa/'.$name.'Controller.php',
            $app.'/Http/Requests/Lqa/Store'.$name.'Request.php',
            $app.'/Http/Requests/Lqa/Update'.$name.'Request.php',
            'routes/lqa/'.$slug.'.php',
            $pages.'/index.tsx',
            $pages.'/create.tsx',
            $pages.'/edit.tsx',
            $pages.'/show.tsx',
            $pages.'/components/'.$component.'-form.tsx',
            $pages.'/components/columns.tsx',
            $this->frontend->scripts().'/types/'.$component.'.ts',
        ];

        if ($source->createModel) {
            array_unshift($files, $app.'/Models/'.str_replace('\\', '/', substr($source->modelClass, strlen($this->modelsNamespace()))).'.php');
        }
        if ($withPolicy) {
            $files[] = $app.'/Policies/'.$name.'Policy.php';
        }

        return $this->preview($slug, $label, $files, $withMenu, $source, $schema, $overrides, $bulkDelete);
    }

    private function modelSource(string $name, ?string $connection): array
    {
        $class = $this->modelClass($name);
        $model = $this->instantiate($class);
        $actual = $this->connection($model->getConnectionName() ?? $this->database->getDefaultConnection());

        if ($connection !== null && $connection !== $actual) {
            throw new InvalidArgumentException('--connection must match the model connection ['.$actual.'].');
        }

        return [new CrudSource($model::class, $this->table($model->getTable()), $actual, false), $model];
    }

    private function tableSource(string $table, ?string $name, ?string $connection): array
    {
        $table = $this->table($table);
        $connection ??= $this->connection($this->database->getDefaultConnection());
        $class = $this->modelClass($name ?? Str::studly(Str::singular($table)));
        if (!str_starts_with($class, $this->modelsNamespace())) {
            throw new InvalidArgumentException('--model-class must be in the host Models namespace.');
        }

        $model = null;
        $exists = class_exists($class);
        if ($exists) {
            $model = $this->instantiate($class);
            $modelConnection = $model->getConnectionName() ?? $this->database->getDefaultConnection();
            if ($model->getTable() !== $table || $modelConnection !== $connection) {
                throw new InvalidArgumentException('Existing model ['.$class.'] does not use table ['.$table.'] on connection ['.$connection.'].');
            }

            $class = $model::class;
        } elseif (interface_exists($class) || trait_exists($class)) {
            throw new InvalidArgumentException('['.$class.'] is not an Eloquent model.');
        }

        return [new CrudSource($class, $table, $connection, !$exists), $model];
    }

    private function appDirectory(): string
    {
        $base = rtrim(str_replace('\\', '/', $this->app->basePath()), '/');
        $path = str_replace('\\', '/', $this->app->path());
        if (!str_starts_with($path, $base.'/')) {
            throw new RuntimeException('The application directory must be inside the host base directory.');
        }

        return substr($path, strlen($base) + 1);
    }

    private function preview(
        string $slug,
        string $title,
        array $files,
        bool $withMenu,
        ?CrudSource $source = null,
        ?SchemaMetadata $schema = null,
        array $overrides = [],
        bool $bulkDelete = false,
    ): GenerationPreview {
        $prefix = trim((string) $this->config->get('lqa.prefix'), '/');
        $uri = '/'.ltrim($prefix.'/'.$slug, '/');

        return new GenerationPreview($title, $uri, 'lqa.'.$slug.'.index', $files, $withMenu, $source, $schema, $overrides, $bulkDelete);
    }

    private function instantiate(string $class): Model
    {
        if (!class_exists($class) || !is_subclass_of($class, Model::class)) {
            throw new InvalidArgumentException('['.$class.'] is not an Eloquent model.');
        }

        $reflection = new ReflectionClass($class);
        if (!$reflection->isInstantiable() || ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
            throw new InvalidArgumentException('Eloquent model ['.$class.'] must be instantiable without arguments.');
        }

        try {
            return $reflection->newInstance();
        } catch (Throwable $exception) {
            throw new RuntimeException('Could not instantiate Eloquent model ['.$class.'].', previous: $exception);
        }
    }

    private function modelClass(string $name): string
    {
        $class = str_starts_with($name, '\\') ? substr($name, 1) : $name;
        if (!preg_match('/\A(?:[a-zA-Z_][a-zA-Z0-9_]*\\\\)*[a-zA-Z_][a-zA-Z0-9_]*\z/', $class)) {
            throw new InvalidArgumentException('Model names must be valid PHP class names or FQCNs.');
        }

        if (!str_contains($name, '\\')) {
            $class = $this->modelsNamespace().$class;
        }

        $this->className(class_basename($class), 'Model class basename');

        return $class;
    }

    private function modelsNamespace(): string
    {
        return rtrim($this->app->getNamespace(), '\\').'\\Models\\';
    }

    private function className(string $name, string $label): void
    {
        if (!preg_match('/\A[A-Z][a-zA-Z0-9_]*\z/', $name)) {
            throw new InvalidArgumentException($label.' must start with an uppercase letter and contain only letters, digits or underscores.');
        }

        if (in_array(strtolower($name), [
            'bool', 'float', 'int', 'string', 'null', 'true', 'false',
            'object', 'mixed', 'never', 'void', 'iterable', 'self', 'parent', 'resource', 'numeric',
        ], true)) {
            throw new InvalidArgumentException($label.' must be a valid PHP class identifier.');
        }

        // Check keywords without executing generated code.
        try {
            token_get_all('<?php class '.$name.' {}', TOKEN_PARSE);
        } catch (\ParseError) {
            throw new InvalidArgumentException($label.' must be a valid PHP class identifier.');
        }
    }

    private function table(string $table): string
    {
        if (!preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $table)) {
            throw new InvalidArgumentException('Table must be an unqualified SQL identifier (letters, digits or underscores).');
        }

        return $table;
    }

    private function connection(string $name): string
    {
        $connections = $this->config->get('database.connections', []);
        if (!preg_match('/\A[a-zA-Z0-9_-]+\z/', $name) || !isset($connections[$name])) {
            throw new InvalidArgumentException('Use a configured database connection.');
        }

        return $name;
    }

    private function slug(string $route): string
    {
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $route)) {
            throw new InvalidArgumentException('--route must be a kebab-case URL segment, for example product-categories.');
        }

        return $route;
    }

    private function label(string $title): string
    {
        if ($title === '' || !mb_check_encoding($title, 'UTF-8') || mb_strlen($title) > 255 || preg_match('/[\x00-\x1f\x7f]/', $title)) {
            throw new InvalidArgumentException('--title must be plain UTF-8 text of up to 255 characters.');
        }

        return $title;
    }
}
