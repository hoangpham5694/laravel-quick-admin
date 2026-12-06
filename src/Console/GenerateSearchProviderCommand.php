<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

use HoangPhamDev\LaravelQuickAdmin\Crud\GeneratedCrud;
use HoangPhamDev\LaravelQuickAdmin\Generation\GenerationWriter;
use Illuminate\Console\Command;
use Illuminate\Foundation\Application;
use Illuminate\Support\Str;
use ReflectionClass;
use RuntimeException;

final class GenerateSearchProviderCommand extends Command
{
    protected $signature = 'lqa:generate-search-provider
        {controller : Generated CRUD controller basename or FQCN}
        {--dry-run : Validate input and preview the provider without writing}';

    protected $description = 'Generate a global search provider for an existing LQA CRUD module';

    public function handle(Application $app, GenerationWriter $writer): int
    {
        $namespace = rtrim($app->getNamespace(), '\\');
        $controller = ltrim((string) $this->argument('controller'), '\\');
        if (!str_contains($controller, '\\')) {
            $controller = $namespace.'\\Http\\Controllers\\Lqa\\'.$controller;
        }

        if (!is_subclass_of($controller, GeneratedCrud::class) || !(new ReflectionClass($controller))->isInstantiable()) {
            $this->error('Provide an existing generated CRUD controller, for example ArticleController.');

            return self::INVALID;
        }

        $searchable = array_filter($controller::FIELDS, static fn (array $field): bool =>
            $field['visible'] && $field['searchable']
        );
        if ($searchable === []) {
            $this->error('The CRUD controller has no visible searchable fields.');

            return self::INVALID;
        }

        $resource = Str::beforeLast(class_basename($controller), 'Controller');
        $class = $resource.'SearchProvider';
        $title = match (true) {
            isset($searchable['title']) => 'title',
            isset($searchable['name']) => 'name',
            default => array_key_first($searchable),
        };
        $stub = file_get_contents(__DIR__.'/../../stubs/generator/search-provider.php.stub');
        if ($stub === false) {
            $this->error('Cannot read the search provider stub.');

            return self::FAILURE;
        }

        $source = strtr($stub, [
            '{{namespace}}' => $namespace.'\\Search',
            '{{class}}' => $class,
            '{{controller}}' => '\\'.$controller,
            '{{label}}' => var_export(Str::plural(Str::headline($resource)), true),
            '{{titleField}}' => var_export($title, true),
        ]);
        $path = 'app/Search/'.$class.'.php';
        $dryRun = (bool) $this->option('dry-run');

        try {
            $writer->writeFiles([$path => $source], $dryRun);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(($dryRun ? 'Plan ' : 'Provider ready at ').$path);
        $this->line('Register \\'.$namespace.'\\Search\\'.$class.'::class in lqa.search.providers.');

        return self::SUCCESS;
    }
}
