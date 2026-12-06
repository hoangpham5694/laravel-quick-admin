<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\Http\Middleware\IsolateAdminInertiaRequests;
use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Support\FrontendPaths;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\ServiceProvider as InertiaServiceProvider;
use LogicException;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class FrontendPathsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [InertiaServiceProvider::class, LaravelQuickAdminServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('session.driver', 'array');
        $root = 'resources/lqa-path-test-'.bin2hex(random_bytes(8));
        $app['config']->set('lqa.paths.resources', $root);
        $app['config']->set('view.compiled', $app->basePath($root.'/compiled'));
        $app->useConfigPath($app->basePath($root.'/config'));
    }

    public function test_admin_template_is_shared_and_invalid_configuration_is_reported(): void
    {
        $this->withoutVite();
        $this->get('/admin/login', ['X-Inertia' => 'true'])->assertOk()
            ->assertJsonPath('props.template', 'default');
        config(['lqa.template' => 'shadcn-admin']);
        $this->get('/admin/login', ['X-Inertia' => 'true'])->assertOk()
            ->assertJsonPath('props.template', 'shadcn-admin');
        config(['lqa.template' => 'unknown']);
        $this->get('/admin/login', ['X-Inertia' => 'true'])->assertOk()
            ->assertJsonPath('props.template', 'default');
        $this->artisan('lqa:doctor')
            ->expectsOutputToContain('Invalid LQA template.')
            ->assertExitCode(1);
    }

    public function test_scaffold_commands_select_components_preserve_customizations_and_back_up_originals(): void
    {
        $root = config('lqa.paths.resources');
        $manifestPath = base_path('.lqa/scaffold.json');
        $storage = base_path($root.'/storage');
        $this->app->useStoragePath($storage);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(base_path($root)));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(dirname($manifestPath)));
        $relative = $root.'/js/lqa/components/theme.tsx';
        $target = base_path($relative);
        $options = ['--only' => ['theme.tsx']];
        $this->artisan('lqa:publish-components', [...$options, '--dry-run' => true])
            ->expectsOutput('Create '.$relative)->assertExitCode(0);
        self::assertFileDoesNotExist($target);
        self::assertFileDoesNotExist($manifestPath);
        $this->artisan('lqa:publish-components', $options)->assertExitCode(0);
        $current = File::get($target);
        self::assertFileDoesNotExist(base_path($root.'/js/lqa/app.tsx'));

        $manifest = json_decode(File::get($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        $before = "// Older scaffold\n";
        $manifest['files'][$relative]['sha256'] = hash('sha256', $before);
        File::put($target, $before);
        File::put($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));
        $hostFile = base_path($root.'/js/lqa/components/flash-toasts.tsx');
        File::put($hostFile, "// Host changes\n");

        $status = \Illuminate\Support\Facades\Artisan::call('lqa:update-scaffold', ['--dry-run' => true, '--diff' => true]);
        $output = \Illuminate\Support\Facades\Artisan::output();
        self::assertSame(0, $status, $output);
        self::assertStringContainsString('Update original '.$relative, $output);
        self::assertStringContainsString('Keep host file '.$root.'/js/lqa/components/flash-toasts.tsx', $output);
        self::assertStringContainsString('-// Older scaffold', $output);
        self::assertSame($before, File::get($target));
        self::assertDirectoryDoesNotExist($storage.'/app/lqa-scaffold-backups');
        $this->artisan('lqa:update-scaffold')->assertExitCode(0);
        self::assertSame($current, File::get($target));
        self::assertSame("// Host changes\n", File::get($hostFile));
        $backup = File::directories($storage.'/app/lqa-scaffold-backups');
        self::assertCount(1, $backup);
        self::assertSame($before, File::get($backup[0].'/'.$relative));
        self::assertSame($manifest, json_decode(File::get($backup[0].'/.lqa/scaffold.json'), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_custom_resource_root_is_used_by_install_doctor_and_admin_view(): void
    {
        $root = config('lqa.paths.resources');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(base_path($root)));
        $this->app->usePublicPath(base_path($root.'/public'));
        $entry = $root.'/js/lqa/app.tsx';
        $manifestPath = base_path('.lqa/scaffold.json');
        $packagePath = base_path('package.json');
        $lockPath = base_path('pnpm-lock.yaml');
        $package = '{"private":true,"packageManager":"pnpm@9.0.0","scripts":{"build":"vite build --config custom.js"},"dependencies":{"react":"~19.3.0","existing-package":"^1.0"},"optionalDependencies":{}}';
        self::assertFileDoesNotExist($packagePath);
        self::assertFileDoesNotExist($lockPath);
        self::assertDirectoryDoesNotExist(dirname($manifestPath));
        File::put($packagePath, $package);
        File::put($lockPath, 'lockfileVersion: 9');
        $this->beforeApplicationDestroyed(fn () => File::delete([$packagePath, $lockPath]));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(dirname($manifestPath)));

        $this->artisan('lqa:install', ['--dry-run' => true, '--install-dependencies' => true])
            ->expectsOutput('Create '.$entry)
            ->expectsOutput('Update package.json')
            ->expectsOutput('Create .lqa/scaffold.json')
            ->assertExitCode(0);
        self::assertDirectoryDoesNotExist(base_path($root));
        self::assertFileDoesNotExist($manifestPath);
        self::assertSame($package, File::get($packagePath));

        $this->artisan('lqa:doctor')
            ->expectsOutputToContain('Missing admin root view')
            ->expectsOutputToContain('Missing frontend dependency declarations')
            ->expectsOutputToContain('Production Vite manifest is missing')
            ->assertExitCode(1);

        $this->artisan('lqa:install', ['--install-dependencies' => true, '--skip-npm' => true])
            ->expectsOutput('Run pnpm install in the host to install frontend dependencies.')
            ->assertExitCode(0);
        self::assertFileExists(base_path($root.'/views/lqa/app.blade.php'));
        self::assertFileExists(base_path($root.'/css/lqa.css'));
        self::assertFileExists(base_path($entry));
        $merged = File::get($packagePath);
        $installed = json_decode($merged, flags: JSON_THROW_ON_ERROR);
        self::assertSame('~19.3.0', $installed->dependencies->react);
        self::assertSame('^1.0', $installed->dependencies->{'existing-package'});
        self::assertSame('^19.0', $installed->dependencies->{'react-dom'});
        self::assertSame('^7.0', $installed->devDependencies->vite);
        self::assertSame('vite build --config custom.js', $installed->scripts->build);
        self::assertInstanceOf(\stdClass::class, $installed->optionalDependencies);
        self::assertSame('lockfileVersion: 9', File::get($lockPath));
        $manifest = File::get($manifestPath);
        $record = json_decode($manifest, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $record['schema_version']);
        self::assertSame(hash_file('sha256', base_path($entry)), $record['files'][$entry]['sha256']);


        File::ensureDirectoryExists(public_path('build/assets'));
        $manifestEntries = [$entry => ['file' => 'assets/test-admin.js', 'src' => $entry, 'isEntry' => true]];
        File::put(public_path('build/assets/test-admin.js'), '// entry');
        foreach (File::allFiles(base_path($root.'/js/lqa/pages')) as $page) {
            $path = $page->getRelativePathname();
            $asset = 'assets/'.str_replace('/', '-', substr($path, 0, -4)).'.js';
            $manifestEntries[$root.'/js/lqa/pages/'.$path] = ['file' => $asset, 'isDynamicEntry' => true];
            File::put(public_path('build/'.$asset), '// page');
        }
        File::put(public_path('build/manifest.json'), json_encode($manifestEntries, JSON_THROW_ON_ERROR));

        $this->artisan('lqa:doctor')->assertExitCode(0);
        File::delete(public_path('build/assets/dashboard.js'));
        $this->artisan('lqa:doctor')
            ->expectsOutputToContain('Unable to locate file from Vite manifest')
            ->assertExitCode(1);
        File::put(public_path('build/assets/dashboard.js'), '// page');
        $this->get('/admin/login')->assertOk()->assertSee('assets/test-admin.js');
        File::append(base_path($entry), "\n// Host customization\n");
        $modifiedEntry = File::get(base_path($entry));
        $dashboard = $root.'/js/lqa/pages/dashboard.tsx';
        File::delete(base_path($dashboard));
        File::delete($manifestPath);

        $this->artisan('lqa:install')
            ->expectsOutput('Keep '.$entry)
            ->expectsOutput('Create '.$dashboard)
            ->assertExitCode(0);
        self::assertSame($modifiedEntry, File::get(base_path($entry)));
        self::assertSame($merged, File::get($packagePath));
        self::assertSame('lockfileVersion: 9', File::get($lockPath));
        $restored = File::get($manifestPath);
        $record = json_decode($restored, true, flags: JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey($entry, $record['files']);
        self::assertSame(hash_file('sha256', base_path($dashboard)), $record['files'][$dashboard]['sha256']);

        $this->artisan('lqa:install')->assertExitCode(0);
        self::assertSame($restored, File::get($manifestPath));
    }

    public function test_admin_inertia_excludes_the_hosts_web_middleware_and_shared_props(): void
    {
        require_once __DIR__.'/../Fixtures/Hosts/existing/app/Http/Middleware/HandleHostInertiaRequests.php';

        $this->app->make(Kernel::class)->appendMiddlewareToGroup(
            'web',
            \App\Http\Middleware\HandleHostInertiaRequests::class,
        );
        Route::inertia('/workspace-fixture', 'Home')->middleware('web');
        Inertia::share('hostProviderProp', 'Shared by the host service provider');

        $headers = ['X-Inertia' => 'true'];
        $this->get('/workspace-fixture', $headers)
            ->assertOk()
            ->assertJsonPath('props.hostFixture', 'Existing Inertia workspace')
            ->assertJsonPath('props.hostProviderProp', 'Shared by the host service provider');

        $this->get('/admin/login', $headers)
            ->assertOk()
            ->assertJsonPath('component', 'auth/login')
            ->assertJsonPath('props.links.dashboard', '/admin')
            ->assertJsonMissingPath('props.hostFixture')
            ->assertJsonMissingPath('props.hostProviderProp');

        $this->get('/workspace-fixture', $headers)
            ->assertOk()
            ->assertJsonPath('props.hostFixture', 'Existing Inertia workspace')
            ->assertJsonPath('props.hostProviderProp', 'Shared by the host service provider')
            ->assertJsonMissingPath('props.branding');
    }

    public function test_admin_error_pages_preserve_status_without_exposing_production_errors(): void
    {
        config(['app.debug' => false]);
        Route::middleware(['web', IsolateAdminInertiaRequests::class])->group(function (): void {
            Route::get('/admin/test-denied', static fn () => abort(403));
            Route::get('/admin/test-failure', static fn () => abort(500, 'Private fixture message'));
        });

        $headers = ['X-Inertia' => 'true'];
        $this->get('/admin/nonexistent-fixture', $headers)
            ->assertNotFound()->assertJsonPath('component', 'error')->assertJsonPath('props.status', 404);
        $this->get('/admin/test-denied', $headers)
            ->assertForbidden()->assertJsonPath('component', 'error')->assertJsonPath('props.status', 403);
        $this->get('/admin/test-failure', $headers)
            ->assertStatus(500)->assertJsonPath('component', 'error')->assertJsonPath('props.status', 500)
            ->assertDontSee('Private fixture message');
        $this->get('/nonexistent-fixture', $headers)
            ->assertNotFound()->assertHeaderMissing('X-Inertia');
    }

    #[DataProvider('frontendConflicts')]
    public function test_both_install_modes_reject_frontend_conflicts_without_publishing(
        array $files,
        string $message,
    ): void {
        foreach ($files as $name => $contents) {
            $path = base_path($name);
            self::assertFileDoesNotExist($path);
            File::put($path, $contents);
            $this->beforeApplicationDestroyed(fn () => File::delete($path));
        }

        $this->assertInstallBlocked($message);
    }

    public static function frontendConflicts(): iterable
    {
        yield 'incompatible React' => [
            ['package.json' => '{"dependencies":{"react":"^18.0.0"}}'],
            'Cannot verify a compatible react dependency',
        ];
        yield 'conflicting lockfiles' => [
            ['package-lock.json' => '{}', 'pnpm-lock.yaml' => 'lockfileVersion: 9'],
            'Conflicting frontend lockfiles for npm, pnpm',
        ];
        yield 'lockfile differs from packageManager' => [
            ['package.json' => '{"packageManager":"pnpm@9.0.0"}', 'package-lock.json' => '{}'],
            'The package.json packageManager does not match the host lockfile',
        ];
        yield 'malformed package.json' => [
            ['package.json' => '{invalid'],
            'Invalid JSON object',
        ];
    }

    public function test_install_detects_a_shadowing_host_route(): void
    {
        Route::get('/admin/login', static fn () => 'Host login')->name('host.login');

        $this->assertInstallBlocked('LQA route GET /admin/login (lqa.login) is missing or conflicts with a host route');
    }

    public function test_install_detects_an_admin_guard_changed_by_the_host(): void
    {
        config(['auth.guards.lqa_admin.provider' => 'users']);

        $this->assertInstallBlocked('LQA authentication settings conflict with the host');
    }

    private function assertInstallBlocked(string $message): void
    {
        $this->artisan('lqa:install', ['--dry-run' => true])
            ->expectsOutputToContain($message)
            ->assertExitCode(1);
        $this->artisan('lqa:install')
            ->expectsOutputToContain($message)
            ->assertExitCode(1);
        self::assertDirectoryDoesNotExist(base_path(config('lqa.paths.resources')));
    }

    public function test_resource_root_cannot_traverse_outside_the_host(): void
    {
        config(['lqa.paths.resources' => 'resources/../../outside']);

        $this->expectException(LogicException::class);
        $this->app->make(FrontendPaths::class);
    }
}
