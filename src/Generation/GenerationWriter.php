<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

use HoangPhamDev\LaravelQuickAdmin\Models\AdminMenuItem;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use RuntimeException;
use Throwable;

final class GenerationWriter
{
    public function __construct(
        private readonly Application $app,
        private readonly Filesystem $files,
        private readonly Router $router,
    ) {
    }

    /** @param array<string,string> $output */
    public function run(GenerationPreview $preview, array $output, bool $dryRun): void
    {
        $this->write($output, $dryRun, $preview);
    }

    /** @param array<string,string> $output */
    public function writeFiles(array $output, bool $dryRun): void
    {
        $this->write($output, $dryRun, null);
    }

    private function write(array $output, bool $dryRun, ?GenerationPreview $preview): void
    {
        $base = realpath($this->app->basePath());
        if ($base === false) {
            throw new RuntimeException('Cannot resolve host directory.');
        }

        if ($dryRun) {
            $this->pending($base, $output);
            if ($preview !== null) {
                $this->checkRoutes($base, $preview);
                $this->checkMenu($preview);
            }

            return;
        }

        // Lock the existing app directory without retaining a lock file in the host.
        $lock = @fopen($base, 'r');
        if ($lock === false) {
            throw new RuntimeException('Cannot open the host directory for locking.');
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Cannot lock the host directory.');
            }

            $pending = $this->pending($base, $output);
            if ($preview !== null) {
                $this->checkRoutes($base, $preview);
                $this->checkMenu($preview);
            }
            $this->publish($base, $pending, $preview);
        } finally {
            fclose($lock);
        }
    }

    private function pending(string $base, array $output): array
    {
        $pending = [];
        foreach ($output as $path => $contents) {
            $target = $this->safePath($base, $path);
            if (!is_file($target)) {
                $pending[$path] = $contents;
            } elseif ($this->files->get($target) !== $contents) {
                throw new RuntimeException('Generated file collision ['.$path.'].');
            }
        }

        return $pending;
    }

    private function checkRoutes(string $base, GenerationPreview $preview): void
    {
        $prefix = substr($preview->indexRoute, 0, -strlen('index'));
        $file = 'routes/lqa/'.basename($preview->uri).'.php';
        $routes = [['index', 'GET', ''], ['create', 'GET', '/create'], ['edit', 'GET', '/lqa-preview-record/edit']];
        if ($preview->source !== null) {
            array_push($routes, ['show', 'GET', '/lqa-preview-record'], ['store', 'POST', ''],
                ['update', 'PUT', '/lqa-preview-record'], ['update', 'PATCH', '/lqa-preview-record'],
                ['destroy', 'DELETE', '/lqa-preview-record']);
        }

        if ($preview->bulkDelete) {
            $routes[] = ['bulk-delete', 'POST', '/bulk-delete', 'bulkDestroy', '/bulk-delete'];
        }
        foreach ($preview->overrides as $field) {
            if ($field->relation->async ?? false) {
                $routes[] = ['relations.search', 'GET', '/relations/lqa-preview-field', 'searchRelation', '/relations/{field}'];
                $routes[] = ['relations.edit', 'GET', '/lqa-preview-record/relations/lqa-preview-field', 'searchRelation', '/{record}/relations/{field}'];
                break;
            }
        }

        foreach ($routes as $definition) {
            [$action, $method, $suffix] = $definition;
            $request = Request::create(rtrim((string) config('app.url'), '/').$preview->uri.$suffix, $method);
            foreach ($this->router->getRoutes()->getRoutes() as $route) {
                if ($route->isFallback || ($route->getName() !== $prefix.$action && !$route->matches($request))) {
                    continue;
                }

                $expectedController = $this->app->getNamespace().'Http\\Controllers\\Lqa\\'
                    .basename($preview->files[$preview->source?->createModel ? 1 : 0], '.php');
                $expectedUri = ltrim($preview->uri, '/').($definition[4] ?? match ($action) {
                    'index', 'store' => '', 'create' => '/create', 'edit' => '/{record}/edit',
                    'show', 'update', 'destroy' => '/{record}',
                });
                if (is_file($base.'/'.$file) && $route->getName() === $prefix.$action
                    && $route->uri() === $expectedUri && $route->getActionName() === $expectedController.'@'.($definition[3] ?? $action)) {
                    continue;
                }

                // The show route also matches /create. Its own module registers /create first.
                if (is_file($base.'/'.$file) && $action === 'create' && $route->getName() === $prefix.'show'
                    && $route->uri() === ltrim($preview->uri, '/').'/{record}'
                    && $route->getActionName() === $expectedController.'@show') {
                    continue;
                }

                throw new RuntimeException('Generated route collision ['.$prefix.$action.'].');
            }
        }
    }

    private function publish(string $base, array $pending, ?GenerationPreview $preview): void
    {
        $staged = $published = $directories = [];
        try {
            foreach ($pending as $relative => $contents) {
                $target = $this->safePath($base, $relative);
                $this->ensureDirectory(dirname($target), $directories);
                $temporary = tempnam(dirname($target), '.lqa-');
                if ($temporary === false) {
                    throw new RuntimeException('Cannot stage ['.$relative.'].');
                }
                $staged[$relative] = $temporary;
                if ($this->files->put($temporary, $contents) !== strlen($contents) || !chmod($temporary, 0644)) {
                    throw new RuntimeException('Cannot write staged file ['.$relative.'].');
                }
            }

            $commit = function () use ($base, $preview, $staged, &$published): void {
                foreach ($staged as $relative => $temporary) {
                    $target = $this->safePath($base, $relative);
                    // Hard linking publishes each fully written file atomically without replacing a collision.
                    if (!@link($temporary, $target)) {
                        throw new RuntimeException('Cannot publish ['.$relative.'].');
                    }
                    $published[$target] = $temporary;
                }

                if ($preview?->withMenu) {
                    $this->publishMenu($preview);
                }
            };

            if ($preview?->withMenu) {
                (new AdminMenuItem())->getConnection()->transaction($commit);
            } else {
                $commit();
            }
        } catch (Throwable $exception) {
            $remaining = [];
            foreach (array_reverse($published, true) as $target => $temporary) {
                clearstatcache(true, $target);
                $current = @stat($target);
                $original = @stat($temporary);
                if (!is_link($target) && $current !== false && $original !== false
                    && [$current['dev'], $current['ino']] === [$original['dev'], $original['ino']]
                    && !@unlink($target)) {
                    $remaining[] = $target;
                }
            }
            if ($remaining !== []) {
                throw new RuntimeException('Cannot roll back generated files ['.implode(', ', $remaining).'].', previous: $exception);
            }

            throw new RuntimeException($exception instanceof RuntimeException && !($exception instanceof \PDOException)
                ? $exception->getMessage() : 'Generation failed while publishing files or menu.', previous: $exception);
        } finally {
            foreach ($staged as $temporary) {
                @unlink($temporary);
            }
            foreach (array_reverse($directories) as $directory) {
                @rmdir($directory);
            }
        }
    }

    private function checkMenu(GenerationPreview $preview): void
    {
        if (!$preview->withMenu || !(new AdminMenuItem())->getConnection()->getSchemaBuilder()->hasTable('lqa_admin_menu_items')) {
            return;
        }

        $key = 'generated.'.basename($preview->uri);
        $entry = AdminMenuItem::query()->where('key', $key)->first();
        if ($entry !== null) {
            $this->assertMenu($entry, $preview);
        }
    }

    private function publishMenu(GenerationPreview $preview): void
    {
        $key = 'generated.'.basename($preview->uri);
        $entry = AdminMenuItem::query()->firstOrCreate(['key' => $key], [
            'title' => $preview->title, 'link_type' => 'route', 'target' => $preview->indexRoute,
            'permission' => $this->menuPermission($preview),
        ]);
        $this->assertMenu($entry, $preview);
    }

    private function assertMenu(AdminMenuItem $entry, GenerationPreview $preview): void
    {
        if ($entry->link_type?->value !== 'route' || $entry->target !== $preview->indexRoute
            || $entry->permission !== $this->menuPermission($preview)) {
            throw new RuntimeException('Generated menu collision ['.$entry->key.'].');
        }
    }

    private function menuPermission(GenerationPreview $preview): ?string
    {
        return $preview->source === null ? null : substr($preview->indexRoute, 0, -strlen('index')).'viewAny';
    }

    private function ensureDirectory(string $directory, array &$created): void
    {
        if (is_dir($directory)) {
            return;
        }

        $this->ensureDirectory(dirname($directory), $created);
        if (@mkdir($directory, 0755)) {
            $created[] = $directory;
        } elseif (!is_dir($directory)) {
            throw new RuntimeException('Cannot create the output directory.');
        }
    }

    private function safePath(string $base, string $relative): string
    {
        if (!preg_match('~\A[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*/[a-zA-Z0-9_.-]+\z~', $relative)
            || in_array(basename($relative), ['.', '..'], true)) {
            throw new RuntimeException('Invalid generated path ['.$relative.'].');
        }

        $target = $base.'/'.$relative;
        for ($path = $target; $path !== $base; $path = dirname($path)) {
            clearstatcache(true, $path);
            if (is_link($path) || (file_exists($path) && !($path === $target ? is_file($path) : is_dir($path)))) {
                throw new RuntimeException('Unsafe generated path ['.$relative.'].');
            }
        }

        return $target;
    }
}
