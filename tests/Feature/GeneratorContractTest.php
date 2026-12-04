<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Models\AdminMenuItem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;

final class GeneratorContractTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [\Inertia\ServiceProvider::class, LaravelQuickAdminServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
        $app['config']->set('database.connections.catalog', ['driver' => 'sqlite', 'database' => ':memory:']);
        $app['config']->set('lqa.prefix', 'backoffice');
        $app['config']->set('lqa.paths.resources', 'resources/office');
    }

    public function test_artisan_discovers_canonical_generator_commands_and_options(): void
    {
        $this->artisan('list', ['namespace' => 'lqa', '--raw' => true])
            ->expectsOutputToContain('lqa:generate-ui')
            ->expectsOutputToContain('lqa:generate-crud')
            ->assertExitCode(0);

        self::assertSame(0, Artisan::call('help', ['command_name' => 'lqa:generate-crud']));
        $crud = Artisan::output();
        foreach (['--model', '--table', '--model-class', '--connection', '--dry-run', '--with-policy', '--with-menu'] as $option) {
            self::assertStringContainsString($option, $crud);
        }

        self::assertSame(0, Artisan::call('help', ['command_name' => 'lqa:generate-ui']));
        $ui = Artisan::output();
        foreach (['<name>', '--route', '--title', '--dry-run'] as $option) {
            self::assertStringContainsString($option, $ui);
        }
    }

    public function test_ui_preview_respects_host_prefix_and_frontend_resource_root(): void
    {
        $before = $this->filesystem();
        $this->artisan('lqa:generate-ui', [
            'name' => 'ProductCategory', '--title' => 'Danh mục', '--with-menu' => true, '--dry-run' => true,
        ])->expectsOutput('Title: Danh mục')
            ->expectsOutput('Route: /backoffice/product-categories (lqa.product-categories.index)')
            ->expectsOutput('  Plan routes/lqa/product-categories.php')
            ->expectsOutput('  Plan resources/office/js/lqa/pages/product-categories/components/form.tsx')
            ->expectsOutput('  Plan menu item for lqa.product-categories.index')
            ->assertExitCode(0);
        $this->artisan('lqa:generate-ui', ['name' => '../Unsafe', '--dry-run' => true])
            ->expectsOutputToContain('UI resource name')
            ->assertExitCode(2);
        self::assertSame($before, $this->filesystem());
    }

    public function test_crud_validates_two_source_modes_and_distinguishes_new_and_existing_models(): void
    {
        $this->createTables();
        $before = $this->filesystem();

        $this->artisan('lqa:generate-crud', [
            '--model' => '\App\Models\Catalog\Product', '--connection' => 'catalog',
            '--route' => 'inventory', '--with-policy' => true, '--dry-run' => true,
        ])->expectsOutput('Model: App\Models\Catalog\Product')
            ->expectsOutput('Table: products')
            ->expectsOutput('Connection: catalog')
            ->expectsOutput('Route: /backoffice/inventory (lqa.inventory.index)')
            ->expectsOutput('  Plan app/Policies/ProductPolicy.php')
            ->doesntExpectOutput('  Plan app/Models/Catalog/Product.php')
            ->assertExitCode(0);

        $this->artisan('lqa:generate-crud', ['--model' => 'GeneratorWidget', '--dry-run' => true])
            ->expectsOutput('Model: App\Models\GeneratorWidget')
            ->expectsOutput('Route: /backoffice/generator-widgets (lqa.generator-widgets.index)')
            ->doesntExpectOutput('  Plan app/Models/GeneratorWidget.php')
            ->assertExitCode(0);

        $this->artisan('lqa:generate-crud', ['--table' => 'warehouses', '--dry-run' => true])
            ->expectsOutput('Model: App\Models\Warehouse')
            ->expectsOutput('  Plan app/Models/Warehouse.php')
            ->expectsOutput('  Plan app/Http/Requests/Lqa/StoreWarehouseRequest.php')
            ->expectsOutput('  Plan resources/office/js/lqa/pages/warehouses/show.tsx')
            ->doesntExpectOutput('  Plan app/Policies/WarehousePolicy.php')
            ->doesntExpectOutput('  Plan menu item for lqa.warehouses.index')
            ->assertExitCode(0);

        $this->artisan('lqa:generate-crud', [
            '--table' => 'products', '--connection' => 'catalog',
            '--model-class' => 'App\Models\Catalog\Product', '--dry-run' => true,
        ])->expectsOutput('Model: App\Models\Catalog\Product')
            ->doesntExpectOutput('  Plan app/Models/Catalog/Product.php')
            ->assertExitCode(0);

        self::assertSame($before, $this->filesystem());
    }

    public function test_invalid_options_leave_the_host_unchanged_in_both_modes(): void
    {
        $this->createTables();
        $this->artisan('migrate')->assertExitCode(0);
        AdminMenuItem::query()->create(['key' => 'fixture', 'title' => 'Keep existing']);
        $menu = AdminMenuItem::query()->get()->toArray();
        $routes = array_keys(Route::getRoutes()->getRoutesByName());
        $files = $this->filesystem();

        foreach ([
            [[], 'Provide exactly one of --model or --table.'],
            [['--model' => 'GeneratorWidget', '--table' => 'widgets'], 'Provide exactly one of --model or --table.'],
            [['--model' => ''], '--model requires a non-empty value.'],
            [['--model' => 'GeneratorWidget', '--model-class' => 'Widget'], '--model-class can only be used with --table.'],
            [['--model' => 'App\Models\..\GeneratorWidget'], 'Model names must be valid PHP class names or FQCNs.'],
            [['--model' => 'NoSuchModel'], 'is not an Eloquent model.'],
            [['--model' => 'AbstractGeneratorModel'], 'must be instantiable without arguments.'],
            [['--model' => 'MissingGeneratorTable'], 'Table [missing_generator_table] does not exist'],
            [['--table' => 'unknown_table'], 'Table [unknown_table] does not exist'],
            [['--table' => 'some_schema.widgets'], 'Table must be an unqualified SQL identifier'],
            [['--table' => 'widgets', '--route' => '../widgets'], '--route must be a kebab-case URL segment'],
            [['--table' => 'widgets', '--title' => "Unsafe\nTitle"], '--title must be plain UTF-8 text'],
            [['--table' => 'widgets', '--model-class' => 'Other\Models\Widget'], 'must be in the host Models namespace'],
            [['--table' => 'widgets', '--model-class' => 'App\Models\String'], 'must be a valid PHP class identifier'],
            [['--table' => 'warehouses', '--model-class' => 'GeneratorWidget'], 'does not use table [warehouses]'],
            [['--table' => 'widgets', '--connection' => 'unknown'], 'Use a configured database connection'],
            [['--model' => 'GeneratorWidget', '--connection' => 'catalog'], '--connection must match the model connection'],
        ] as [$arguments, $message]) {
            $this->artisan('lqa:generate-crud', [...$arguments, '--with-menu' => true, '--dry-run' => true])
                ->expectsOutputToContain($message)
                ->assertExitCode(2);
        }

        $this->artisan('lqa:generate-crud', ['--table' => 'absent', '--with-menu' => true])
            ->expectsOutputToContain('does not exist')
            ->assertExitCode(2);
        $this->artisan('lqa:generate-ui', ['name' => 'Widget', '--route' => '../widgets'])
            ->expectsOutputToContain('--route must be a kebab-case URL segment')
            ->assertExitCode(2);

        self::assertSame($files, $this->filesystem());
        self::assertSame($menu, AdminMenuItem::query()->get()->toArray());
        self::assertSame($routes, array_keys(Route::getRoutes()->getRoutesByName()));
    }

    public function test_unavailable_connection_returns_execution_failure(): void
    {
        config(['database.connections.broken' => ['driver' => 'sqlite', 'database' => base_path('absent-db.sqlite')]]);
        $this->artisan('lqa:generate-crud', ['--table' => 'widgets', '--connection' => 'broken', '--dry-run' => true])
            ->expectsOutput('Unable to inspect tables on connection [broken].')
            ->assertExitCode(1);
        self::assertFileDoesNotExist(base_path('absent-db.sqlite'));
    }

    private function createTables(): void
    {
        require_once __DIR__.'/../Fixtures/Generation/Models.php';
        foreach (['widgets', 'warehouses'] as $name) {
            Schema::create($name, static fn (Blueprint $table) => $table->id());
        }
        Schema::connection('catalog')->create('products', static fn (Blueprint $table) => $table->id());
    }

    private function filesystem(): array
    {
        $files = [];
        foreach ([app_path(), base_path('routes'), base_path('resources')] as $dir) {
            foreach (File::allFiles($dir) as $file) {
                $files[$file->getPathname()] = hash_file('sha256', $file->getPathname());
            }
        }
        ksort($files);

        return $files;
    }
}
