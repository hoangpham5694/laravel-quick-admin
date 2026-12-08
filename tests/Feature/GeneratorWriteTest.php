<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\Generation\GeneratorContract;
use HoangPhamDev\LaravelQuickAdmin\Generation\StubRenderer;
use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Models\AdminMenuItem;
use Illuminate\Auth\GenericUser;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase;

final class GeneratorWriteTest extends TestCase
{
    private string $host;

    protected function getPackageProviders($app): array
    {
        return [\Inertia\ServiceProvider::class, LaravelQuickAdminServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->host = sys_get_temp_dir().'/lqa-writer-'.bin2hex(random_bytes(8));
        mkdir($this->host.'/app', 0700, true);
        file_put_contents($this->host.'/composer.json', json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]], JSON_THROW_ON_ERROR));
        $this->app->setBasePath($this->host);
        config(['database.default' => 'generated_fixture', 'database.connections.generated_fixture' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->host);
        parent::tearDown();
    }

    public function test_ui_dry_run_matches_exact_files_and_apply_is_repeatable(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $args = ['name' => 'Report', '--title' => 'Report "summary" {{literal}}', '--with-menu' => true];
        $preview = app(GeneratorContract::class)->ui('Report', null, $args['--title'], true);
        $output = app(StubRenderer::class)->render($preview);
        $this->artisan('lqa:generate-ui', [...$args, '--dry-run' => true])->assertExitCode(0);
        foreach ($output as $file => $contents) {
            self::assertFileDoesNotExist($this->host.'/'.$file);
        }

        $this->artisan('lqa:generate-ui', $args)->assertExitCode(0);
        require $this->host.'/routes/lqa/reports.php';
        $this->artisan('lqa:generate-ui', $args)->assertExitCode(0);
        self::assertSame(1, AdminMenuItem::query()->where('key', 'generated.reports')->count());
        foreach ($output as $file => $contents) {
            self::assertSame($contents, file_get_contents($this->host.'/'.$file));
        }
    }

    public function test_custom_stub_uses_host_override_and_falls_back_to_package(): void
    {
        config(['lqa.generator.stubs' => 'stubs/lqa']);
        mkdir($this->host.'/stubs/lqa', 0700, true);
        file_put_contents($this->host.'/stubs/lqa/page.tsx.stub', 'export default {{title}};');
        $preview = app(GeneratorContract::class)->ui('Report', null, 'Example', false);
        $output = app(StubRenderer::class)->render($preview);
        self::assertContains('export default "Example";', $output);
        self::assertCount(count($preview->files), $output);
    }

    public function test_last_file_collision_prevents_any_write(): void
    {
        $preview = app(GeneratorContract::class)->ui('Report', null, null, false);
        $last = $preview->files[array_key_last($preview->files)];
        mkdir(dirname($this->host.'/'.$last), 0755, true);
        file_put_contents($this->host.'/'.$last, 'host customization');

        $this->artisan('lqa:generate-ui', ['name' => 'Report'])->expectsOutputToContain('file collision')->assertExitCode(1);
        self::assertSame('host customization', file_get_contents($this->host.'/'.$last));
        self::assertFileDoesNotExist($this->host.'/'.$preview->files[0]);
    }

    public function test_publish_failure_rolls_back_the_files_already_installed(): void
    {
        $collision = $this->host.'/routes/lqa/reports.php';
        $this->app->instance(Filesystem::class, new class($collision) extends Filesystem {
            private int $calls = 0;

            public function __construct(private readonly string $collision)
            {
            }

            public function put($path, $contents, $lock = false)
            {
                $written = parent::put($path, $contents, $lock);
                if (++$this->calls === 2) {
                    file_put_contents($this->collision, 'concurrent file');
                }

                return $written;
            }
        });
        $preview = app(GeneratorContract::class)->ui('Report', null, null, false);
        $this->artisan('lqa:generate-ui', ['name' => 'Report'])
            ->expectsOutputToContain('Cannot publish')->assertExitCode(1);
        foreach ($preview->files as $file) {
            if ($this->host.'/'.$file !== $collision) {
                self::assertFileDoesNotExist($this->host.'/'.$file);
            }
        }
        self::assertSame('concurrent file', file_get_contents($collision));
        self::assertSame([], glob(dirname($collision).'/.lqa-*'));
    }

    public function test_crud_renders_definition_and_can_repeat_with_the_existing_model(): void
    {
        $schema = DB::connection()->getSchemaBuilder();
        $schema->create('products', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->bigIncrements('product_key');
            $table->string('title');
            $table->string('secret_token');
        });
        $args = ['--table' => 'products', '--model-class' => 'GeneratedProduct', '--with-policy' => true];
        $preview = app(GeneratorContract::class)->crud(null, 'products', 'GeneratedProduct', null, null, null, true, false);
        $output = app(StubRenderer::class)->render($preview);
        $this->artisan('lqa:generate-crud', [...$args, '--dry-run' => true])->assertExitCode(0);
        $this->artisan('lqa:generate-crud', $args)->assertExitCode(0);
        foreach ($output as $path => $contents) {
            self::assertSame($contents, file_get_contents($this->host.'/'.$path));
            self::assertDoesNotMatchRegularExpression('/\{\{\w+\}\}/', $contents);
            if (str_ends_with($path, '.php')) {
                self::assertNotEmpty(token_get_all($contents, TOKEN_PARSE));
            }
        }

        require $this->host.'/app/Models/GeneratedProduct.php';
        require $this->host.'/routes/lqa/products.php';
        $this->artisan('lqa:generate-crud', $args)->assertExitCode(0);
        self::assertStringContainsString('"product_key": string', file_get_contents($this->host.'/resources/js/lqa/types/generated-product.ts'));
        self::assertStringNotContainsString('secret_token', file_get_contents($this->host.'/resources/js/lqa/types/generated-product.ts'));
    }

    public function test_host_route_collision_is_detected_before_writing(): void
    {
        \Illuminate\Support\Facades\Route::get('/admin/reports', static fn () => 'host route');
        $this->artisan('lqa:generate-ui', ['name' => 'Report'])->expectsOutputToContain('route collision')->assertExitCode(1);
        self::assertFileDoesNotExist($this->host.'/routes/lqa/reports.php');
    }

    public function test_generated_http_crud_enforces_scopes_policies_and_validated_writes(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->artisan('migrate')->assertExitCode(0);
        $schema = DB::connection()->getSchemaBuilder();
        $schema->create('crud_categories', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->integer('owner');
        });
        $schema->create('crud_products', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->bigIncrements('product_key');
            $table->string('title')->unique();
            $table->string('attachment')->nullable();
            $table->text('description')->nullable();
            $table->json('tags')->nullable();
            $table->integer('tenant_id')->default(1);
            $table->string('secret_token')->default('private');
            $table->foreignId('category_id')->constrained('crud_categories');
            $table->decimal('price')->nullable();
            $table->boolean('enabled')->default(false);
        });
        $schema->create('crud_product_refs', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->unsignedBigInteger('product_key');
            $table->foreign('product_key')->references('product_key')->on('crud_products');
        });
        DB::table('crud_categories')->insert([['id' => 1, 'owner' => 1], ['id' => 2, 'owner' => 2]]);
        DB::table('crud_products')->insert([
            ['product_key' => 71, 'title' => 'Own_1', 'tenant_id' => 1, 'category_id' => 1],
            ['product_key' => 72, 'title' => 'Other', 'tenant_id' => 2, 'category_id' => 2],
            ['product_key' => 73, 'title' => 'OwnX1', 'tenant_id' => 1, 'category_id' => 1],
            ['product_key' => 74, 'title' => 'Policy denied', 'tenant_id' => 1, 'category_id' => 1],
        ]);
        $override = $this->host.'/schema.json';
        $arguments = ['--table' => 'crud_products', '--model-class' => 'BackendProduct', '--with-menu' => true,
            '--schema' => $override, '--with-bulk-delete' => true];
        file_put_contents($override, '{"version":1,"fields":[{"name":"title","input":null}]}');
        $this->artisan('lqa:generate-crud', $arguments)->assertExitCode(2);
        self::assertDirectoryDoesNotExist($this->host.'/routes/lqa');
        file_put_contents($override, '{"version":1,"fields":[
            {"name":"title","label":"Product title","validation":{"length":100}},
            {"name":"category_id","relation":{"async":true}},
            {"name":"description","input":"rich-text"},
            {"name":"tags","input":"multi-select","choices":["internal","public"]},
            {"name":"attachment","upload":{"kind":"file","maxKiB":128}}
        ]}');
        $this->artisan('lqa:generate-crud', $arguments)->assertExitCode(0);
        foreach (['app/Models/BackendProduct.php', 'app/Http/Requests/Lqa/StoreBackendProductRequest.php',
            'app/Http/Requests/Lqa/UpdateBackendProductRequest.php', 'app/Http/Controllers/Lqa/BackendProductController.php',
            'routes/lqa/crud-products.php'] as $file) {
            require $this->host.'/'.$file;
        }
        \Illuminate\Support\Facades\Route::getRoutes()->refreshNameLookups();

        $providerPath = $this->host.'/app/Search/BackendProductSearchProvider.php';
        $this->artisan('lqa:generate-search-provider', ['controller' => 'MissingController'])->assertExitCode(2);
        $args = ['controller' => 'BackendProductController'];
        $this->artisan('lqa:generate-search-provider', [...$args, '--dry-run' => true])->assertExitCode(0);
        self::assertFileDoesNotExist($providerPath);
        $this->artisan('lqa:generate-search-provider', $args)->assertExitCode(0);
        $source = file_get_contents($providerPath);
        $this->artisan('lqa:generate-search-provider', $args)->assertExitCode(0);
        self::assertSame($source, file_get_contents($providerPath));
        file_put_contents($providerPath, "<?php // host customization\n");
        $this->artisan('lqa:generate-search-provider', $args)->assertExitCode(1);
        self::assertSame("<?php // host customization\n", file_get_contents($providerPath));
        file_put_contents($providerPath, $source);
        require $providerPath;
        config(['lqa.search.providers' => [\App\Search\BackendProductSearchProvider::class]]);
        \App\Search\BackendProductSearchProvider::registerGates();

        $url = '/admin/crud-products';
        $ability = 'lqa.crud-products.';
        $this->getJson($url)->assertUnauthorized();
        Auth::guard('web')->setUser(new GenericUser(['id' => 1, 'is_super_user' => true]));
        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url, ['title' => 'Host user', 'category_id' => 2])->assertUnauthorized();
        self::assertSame(4, DB::table('crud_products')->count());
        $admin = new \HoangPhamDev\LaravelQuickAdmin\Models\Admin();
        $admin->forceFill(['id' => 1, 'first_name' => 'Fixture']);
        $this->actingAs($admin, config('lqa.guard'));
        $inertia = ['X-Inertia' => 'true'];
        $this->get($url, $inertia)->assertOk()->assertJsonCount(4, 'props.records')
            ->assertJsonPath('props.menu.0.href', url($url))
            ->assertJsonPath('props.actions.create', $url.'/create');
        $this->getJson('/admin/search?q=Own_1')->assertOk()->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.url', $url.'/71')
            ->assertJsonPath('results.0.title', 'Own_1');
        $this->app->instance('env', 'local');
        $this->withSession(['_token' => 'fixture-csrf-token']);
        try {
            $payload = ['title' => 'Default access', 'category_id' => 2];
            $this->postJson($url, $payload)->assertStatus(419);
            $this->postJson($url, [...$payload, '_token' => 'incorrect'])->assertStatus(419);
            self::assertSame(4, DB::table('crud_products')->count());

            $token = ['_token' => session()->token()];
            $this->post($url, [...$payload, ...$token])->assertRedirect($url);
            $record = DB::table('crud_products')->where('title', 'Default access')->value('product_key');
            $this->get($url.'/'.$record, $inertia)->assertOk()->assertJsonPath('props.record.title', 'Default access');
            $this->patchJson($url.'/'.$record, ['title' => 'Missing token'])->assertStatus(419);
            $this->deleteJson($url.'/'.$record, ['_token' => 'incorrect'])->assertStatus(419);
            self::assertSame('Default access', DB::table('crud_products')->where('product_key', $record)->value('title'));
            $this->patch($url.'/'.$record, [...$token, 'title' => 'Updated by regular admin'])->assertRedirect($url);
            self::assertSame('Updated by regular admin', DB::table('crud_products')->where('product_key', $record)->value('title'));
            $this->delete($url.'/'.$record, $token)->assertRedirect($url);
            self::assertFalse(DB::table('crud_products')->where('product_key', $record)->exists());
        } finally {
            $this->app->instance('env', 'testing');
        }

        \Illuminate\Support\Facades\Gate::define($ability.'viewAny', static fn (): bool => false);
        $this->getJson($url)->assertForbidden();
        $this->get('/admin', $inertia)->assertOk()->assertJsonCount(0, 'props.menu');
        $this->getJson('/admin/search?q=Own_1')->assertOk()->assertJsonCount(0, 'results');
        \Illuminate\Support\Facades\Gate::define($ability.'viewAny', static fn ($user, $model): bool => true);
        foreach (['view', 'update', 'delete'] as $gate) {
            \Illuminate\Support\Facades\Gate::define($ability.$gate, static fn ($user, $record): bool =>
                (int) $record->tenant_id === $user->id && (string) $record->getKey() !== '74'
            );
        }
        $this->app->instance('lqa.crud.scope.lqa.crud-products', new class implements \HoangPhamDev\LaravelQuickAdmin\Crud\CrudScope {
            public function constrain(\Illuminate\Database\Eloquent\Builder $query, \HoangPhamDev\LaravelQuickAdmin\Models\Admin $admin): void
            {
                $query->where('tenant_id', $admin->id)->addSelect('tenant_id');
            }

            public function constrainRelation(\Illuminate\Database\Query\Builder $query, \HoangPhamDev\LaravelQuickAdmin\Models\Admin $admin, string $field): bool
            {
                $query->where('owner', $admin->id);

                return $field === 'category_id';
            }
        });

        $this->getJson('/admin/search?q=Other')->assertOk()->assertJsonCount(0, 'results');
        $this->getJson('/admin/search?q=Policy')->assertOk()->assertJsonCount(0, 'results');

        $this->get($url.'?q=Own_1&sort=title&per_page=1', $inertia)->assertOk()
            ->assertJsonCount(1, 'props.records')
            ->assertJsonPath('props.records.0.product_key', '71')
            ->assertJsonPath('props.actions.create', $url.'/create')
            ->assertJsonPath('props.rowActions.0.edit', $url.'/71/edit')
            ->assertJsonPath('props.rowActions.0.delete', $url.'/71')
            ->assertJsonPath('props.pagination.perPage', 1)
            ->assertJsonMissingPath('props.records.0.tenant_id')
            ->assertJsonMissingPath('props.records.0.secret_token');
        $this->get($url.'?filter[title]=OwnX1', $inertia)->assertOk()
            ->assertJsonPath('props.records.0.product_key', '73');
        $this->get($url, $inertia)->assertOk()->assertJsonCount(2, 'props.records')
            ->assertJsonPath('props.menu.0.href', url($url));
        config(['lqa.template' => 'shadcn-admin']);
        $this->get($url, $inertia)->assertOk()->assertJsonCount(2, 'props.records')
            ->assertJsonPath('props.template', 'shadcn-admin');

        $this->getJson($url.'?sort=secret_token')->assertUnprocessable()->assertJsonValidationErrors('sort');
        $this->getJson($url.'?filter[tenant_id]=2')->assertUnprocessable()->assertJsonValidationErrors('filter');
        $this->getJson($url.'?per_page=101')->assertUnprocessable();
        $this->getJson($url.'/72')->assertNotFound();
        $this->getJson($url.'/74')->assertForbidden();
        $this->getJson($url.'/71x')->assertNotFound();
        $this->get($url.'/71/edit', $inertia)->assertOk()->assertJsonPath('props.record.product_key', '71');
        $this->get($url.'/create', $inertia)->assertOk()->assertJsonPath('component', 'crud-products/create')
            ->assertJsonPath('props.relationSearch.category_id', $url.'/relations/category_id')
            ->assertJsonPath('props.actions.save', $url);
        $this->get($url.'/71/edit', $inertia)->assertOk()->assertJsonPath('props.actions.save', $url.'/71')
            ->assertJsonPath('props.relationSearch.category_id', $url.'/71/relations/category_id');
        $this->getJson($url.'/relations/category_id')->assertOk()->assertExactJson(['values' => ['1'], 'more' => false]);
        $this->getJson($url.'/71/relations/category_id?q=2')->assertOk()->assertJsonPath('values', []);
        $this->getJson($url.'/72/relations/category_id')->assertNotFound();
        $this->getJson($url.'/relations/category_id?page=0')->assertUnprocessable();

        $this->postJson($url, ['title' => 'Invalid', 'category_id' => 2])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->postJson($url, ['category_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->postJson($url, ['title' => 'New', 'category_id' => 1, 'price' => 1.2])->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->post($url, ['title' => 'New', 'category_id' => 1, 'price' => '1.2', 'enabled' => '1',
            'product_key' => 90, 'tenant_id' => 2, 'secret_token' => 'injected'])->assertRedirect($url);
        $created = DB::table('crud_products')->where('title', 'New')->first();
        self::assertNotSame(90, $created->product_key);
        self::assertSame(1, $created->tenant_id);
        self::assertSame('private', $created->secret_token);
        $this->get($url.'/'.$created->product_key, $inertia)->assertOk()
            ->assertJsonPath('props.record.price', '1.2')->assertJsonPath('props.record.enabled', true);

        $this->patchJson($url.'/72', ['title' => 'Attack'])->assertNotFound();
        $this->patchJson($url.'/71', ['title' => 'OwnX1'])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->patch($url.'/71', ['title' => 'Own_1', 'category_id' => 1, 'product_key' => 73])->assertRedirect($url);
        self::assertSame('Own_1', DB::table('crud_products')->where('product_key', 71)->value('title'));
        $disk = \Illuminate\Support\Facades\Storage::fake('local');
        $pdf = static fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf', "%PDF-1.4\n");
        $this->patchJson($url.'/71', ['attachment' => 'unsafe/path'])->assertUnprocessable()->assertJsonValidationErrors('attachment');
        $this->patch($url.'/71', ['attachment' => $pdf()])->assertRedirect($url);
        $oldPath = DB::table('crud_products')->where('product_key', 71)->value('attachment');
        $disk->assertExists($oldPath);
        \App\Models\BackendProduct::updating(static function ($product): void {
            if ($product->title === 'Reject upload') {
                throw \Illuminate\Validation\ValidationException::withMessages(['title' => 'Rejected']);
            }
        });
        $this->patch($url.'/71', ['title' => 'Reject upload', 'attachment' => $pdf()])->assertSessionHasErrors('title');
        self::assertSame($oldPath, DB::table('crud_products')->where('product_key', 71)->value('attachment'));
        self::assertSame([$oldPath], $disk->allFiles());
        $this->patch($url.'/71', ['attachment' => $pdf()])->assertRedirect($url);
        $disk->assertMissing($oldPath);
        $latestPath = DB::table('crud_products')->where('product_key', 71)->value('attachment');
        $this->patch($url.'/71', ['attachment' => null])->assertRedirect($url);
        self::assertNull(DB::table('crud_products')->where('product_key', 71)->value('attachment'));
        $disk->assertMissing($latestPath);

        $this->patchJson($url.'/71', ['tags' => '["unknown"]'])->assertUnprocessable()->assertJsonValidationErrors('tags');
        $this->patchJson($url.'/71', ['tags' => '["internal","internal"]'])->assertUnprocessable()->assertJsonValidationErrors('tags');
        $this->patch($url.'/71', ['tags' => '["internal","public"]', 'description' => '**Details**'])->assertRedirect($url);
        $this->get($url.'/71', $inertia)->assertOk()
            ->assertJsonPath('props.record.tags', ['internal', 'public'])
            ->assertJsonPath('props.record.description', '**Details**');

        $this->postJson($url.'/bulk-delete', ['records' => ['73', '74']])->assertForbidden();
        self::assertTrue(DB::table('crud_products')->where('product_key', 73)->exists());
        $this->deleteJson($url.'/72')->assertNotFound();
        DB::table('crud_product_refs')->insert(['product_key' => 71]);
        $this->deleteJson($url.'/71')->assertUnprocessable()->assertJsonValidationErrors('record');
        $this->post($url.'/bulk-delete', ['records' => ['73']])->assertRedirect($url);
        self::assertFalse(DB::table('crud_products')->where('product_key', 73)->exists());

        \Illuminate\Support\Facades\Gate::define($ability.'viewAny', static fn (): bool => false);
        $super = new \HoangPhamDev\LaravelQuickAdmin\Models\Admin(['is_super_user' => true]);
        $this->actingAs($super, config('lqa.guard'));
        $this->getJson('/admin/search?q=Other')->assertOk()->assertJsonPath('results.0.url', $url.'/72');
        $this->get($url.'/72', $inertia)->assertOk()->assertJsonPath('props.record.product_key', '72');
        $this->getJson($url.'/74/relations/category_id')->assertOk()->assertJsonPath('values', ['1', '2']);
        $this->patch($url.'/74', ['title' => 'Updated by super user', 'category_id' => 2])->assertRedirect($url);
        self::assertSame('Updated by super user', DB::table('crud_products')->where('product_key', 74)->value('title'));
        $this->actingAs($admin, config('lqa.guard'));

        $schema->create('crud_archived', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->softDeletes();
        });
        DB::table('crud_archived')->insert(['id' => 3, 'title' => 'Archive']);
        $this->artisan('lqa:generate-crud', ['--table' => 'crud_archived', '--model-class' => 'ArchivedProduct'])->assertExitCode(0);
        require $this->host.'/app/Models/ArchivedProduct.php';
        require $this->host.'/app/Http/Controllers/Lqa/ArchivedProductController.php';
        require $this->host.'/routes/lqa/crud-archived.php';
        \Illuminate\Support\Facades\Route::getRoutes()->refreshNameLookups();
        $this->app->instance('lqa.crud.scope.lqa.crud-archived', new class implements \HoangPhamDev\LaravelQuickAdmin\Crud\CrudScope {
            public function constrain(\Illuminate\Database\Eloquent\Builder $query, \HoangPhamDev\LaravelQuickAdmin\Models\Admin $admin): void
            {
                $query->whereKey(3);
            }

            public function constrainRelation(\Illuminate\Database\Query\Builder $query, \HoangPhamDev\LaravelQuickAdmin\Models\Admin $admin, string $field): bool
            {
                return false;
            }
        });
        foreach (['viewAny', 'delete'] as $gate) {
            \Illuminate\Support\Facades\Gate::define('lqa.crud-archived.'.$gate, static fn ($user, $record): bool => true);
        }
        $this->delete('/admin/crud-archived/3')->assertRedirect('/admin/crud-archived');
        self::assertNotNull(DB::table('crud_archived')->where('id', 3)->value('deleted_at'));
        $this->getJson('/admin/crud-archived/3')->assertNotFound();

    }

    public function test_menu_database_failure_rolls_back_files(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        DB::statement("create trigger reject_generated_menu before insert on lqa_admin_menu_items begin select raise(abort, 'fixture'); end");
        $this->artisan('lqa:generate-ui', ['name' => 'Report', '--with-menu' => true])->assertExitCode(1);
        self::assertFileDoesNotExist($this->host.'/routes/lqa/reports.php');
        self::assertSame(0, AdminMenuItem::query()->count());
    }
}
