<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Models\AdminMenuItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;

class AdminMenuTest extends TestCase
{
    private const INERTIA = ['X-Inertia' => 'true'];

    protected function getPackageProviders($app): array
    {
        return [\Inertia\ServiceProvider::class, LaravelQuickAdminServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]);
        $app['config']->set('lqa.prefix', 'office');
        $app['config']->set('lqa.guard', 'backoffice');
    }

    public function test_navigation_is_filtered_by_guard_permission_and_ancestor_visibility(): void
    {
        $this->get('/office/menu')->assertRedirect('/office/login');
        $this->get('/office/login', self::INERTIA)->assertOk()->assertJsonPath('props.menu', []);
        $this->admin(super: false);

        Gate::define('reports.access', static fn (Admin $admin): bool => $admin->is_super_user);
        Route::get('/report/{id}', static fn () => 'report')->name('fixture.report');
        Route::get('/restricted', static fn () => 'restricted')->middleware('lqa.super-user')->name('fixture.restricted');
        Route::getRoutes()->refreshNameLookups();
        $shared = $this->item('Operations', ['title' => 'Operations']);
        $this->item('Home', ['parent_id' => $shared->id, 'link_type' => 'admin_path', 'target' => '/']);
        $this->item('Published report', [
            'parent_id' => $shared->id, 'link_type' => 'route', 'target' => 'fixture.report', 'parameters' => ['id' => 7],
        ]);
        $secret = $this->item('Restricted', ['permission' => 'reports.access']);
        $this->item('Secret path', ['parent_id' => $secret->id, 'link_type' => 'root_path', 'target' => '/secret']);
        $inactive = $this->item('Inactive', ['is_active' => false]);
        $this->item('Invisible child', ['parent_id' => $inactive->id, 'link_type' => 'root_path', 'target' => '/invisible']);
        $this->item('Unknown permission', ['permission' => 'missing.ability', 'link_type' => 'root_path', 'target' => '/unknown']);
        $this->item('Numeric permission', ['permission' => '0', 'link_type' => 'root_path', 'target' => '/restricted-zero']);
        $this->item('Legacy unsafe', ['link_type' => 'url', 'target' => 'javascript:alert(1)']);
        $this->item('Missing params', ['link_type' => 'route', 'target' => 'fixture.report']);
        $this->item('Super route', ['link_type' => 'route', 'target' => 'fixture.restricted']);

        $this->get('/office', self::INERTIA)->assertOk()
            ->assertJsonCount(1, 'props.menu')
            ->assertJsonPath('props.menu.0.title', 'Operations')
            ->assertJsonPath('props.menu.0.children.0.href', '/office')
            ->assertJsonPath('props.menu.0.children.0.active', true)
            ->assertJsonPath('props.menu.0.children.1.href', url('/report/7'))
            ->assertJsonMissingPath('props.menu.0.children.1.permission')
            ->assertJsonPath('props.permissions.manageMenu', false)
            ->assertDontSee('Secret path')
            ->assertDontSee('Invisible child');

        $this->getJson('/office/menu/export')->assertForbidden();
        $this->postJson('/office/menu', $this->attributes('X'))->assertForbidden();
        $this->patchJson('/office/menu/reorder', ['id' => $shared->id, 'parent_id' => null, 'position' => 0])->assertForbidden();
        $this->postJson('/office/menu/import', ['document' => '{}', 'confirm' => true])->assertForbidden();
        $this->deleteJson('/office/menu/'.$shared->id)->assertForbidden();

        $this->actingAs(Admin::query()->firstOrFail()->forceFill(['is_super_user' => true]), 'backoffice');
        $this->get('/office', self::INERTIA)->assertOk()
            ->assertJsonCount(3, 'props.menu')
            ->assertJsonPath('props.menu.1.children.0.href', '/secret')
            ->assertJsonPath('props.menu.2.href', url('/restricted'))
            ->assertJsonPath('props.permissions.manageMenu', true);
    }

    public function test_editor_persists_order_and_rejects_cycles_invalid_parents_and_link_schemes(): void
    {
        $this->admin();
        $parent = $this->item('Parent');
        $left = $this->item('Left', ['parent_id' => $parent->id]);
        $right = $this->item('Right', ['parent_id' => $parent->id, 'sort_order' => 1]);
        $other = $this->item('Other');

        $this->post('/office/menu', [...$this->attributes('Created'), 'parent_id' => $parent->id])->assertRedirect('/office/menu');
        $this->patch('/office/menu/reorder', ['id' => $right->id, 'parent_id' => $parent->id, 'position' => 0])
            ->assertRedirect('/office/menu');
        $this->get('/office/menu', self::INERTIA)->assertOk()->assertJsonPath('component', 'menu/index')
            ->assertJsonFragment(['key' => 'Right', 'sort_order' => 0, 'parent_id' => $parent->id])
            ->assertJsonFragment(['key' => 'Left', 'sort_order' => 1, 'parent_id' => $parent->id]);
        $this->patch('/office/menu/reorder', ['id' => $left->id, 'parent_id' => $other->id, 'position' => 0])
            ->assertRedirect('/office/menu');
        self::assertSame($other->id, $left->refresh()->parent_id);
        self::assertSame(0, $left->sort_order);

        foreach ([$parent->id, $right->id, 99999] as $invalidParent) {
            $this->patchJson('/office/menu/reorder', ['id' => $parent->id, 'parent_id' => $invalidParent, 'position' => 0])
                ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        }
        $this->patchJson('/office/menu/reorder', ['id' => $parent->id, 'parent_id' => null, 'position' => 999])
            ->assertUnprocessable()->assertJsonValidationErrors('position');
        self::assertNull($parent->refresh()->parent_id);

        foreach ([
            ['url', 'javascript:alert(1)'], ['url', 'data:text/html,a'], ['root_path', '//outside.example.test'],
            ['root_path', '/%2Foutside.example.test'], ['admin_path', '/%2e%2e/private'], ['root_path', '/\\outside.example.test'],
        ] as [$type, $target]) {
            $this->postJson('/office/menu', [...$this->attributes('Unsafe'), 'link_type' => $type, 'target' => $target])
                ->assertUnprocessable()->assertJsonValidationErrors('target');
        }
        $this->postJson('/office/menu', $this->attributes('pArEnT'))->assertUnprocessable()->assertJsonValidationErrors('key');
        $this->patch('/office/menu/'.$left->id, [...$this->attributes('Left'), 'title' => 'Updated', 'parent_id' => $other->id])
            ->assertRedirect('/office/menu');
        self::assertSame('Updated', $left->refresh()->title);
        $this->deleteJson('/office/menu/'.$other->id)->assertUnprocessable()->assertJsonValidationErrors('menu');
        $this->delete('/office/menu/'.$left->id)->assertRedirect('/office/menu');
        self::assertNull($left->fresh());
    }

    public function test_json_roundtrip_restores_parent_keys_and_validation_failure_keeps_tree(): void
    {
        $this->admin();
        $root = $this->item('Root');
        $this->item('Child', [
            'parent_id' => $root->id, 'link_type' => 'url', 'target' => 'https://example.test/',
            'target_window' => '_blank', 'permission' => 'lqa.super-user', 'sort_order' => 4,
        ]);
        $export = $this->getJson('/office/menu/export')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="lqa-menu.json"')
            ->assertJsonPath('items.1.parent_key', 'Root')->json();
        $before = AdminMenuItem::query()->orderBy('id')->get()->toArray();

        $invalid = $export;
        $invalid['items'][0]['parent_key'] = 'Child';
        $this->postJson('/office/menu/import', ['document' => json_encode($invalid), 'confirm' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        foreach (['{', '{"version":1,"items":{}}'] as $document) {
            $this->postJson('/office/menu/import', ['document' => $document, 'confirm' => true])
                ->assertUnprocessable()->assertJsonValidationErrors('document');
        }
        $this->postJson('/office/menu/import', ['document' => json_encode($export)])
            ->assertUnprocessable()->assertJsonValidationErrors('confirm');
        self::assertSame($before, AdminMenuItem::query()->orderBy('id')->get()->toArray());

        $this->item('Temporary');
        $export['items'] = array_reverse($export['items']);
        $this->post('/office/menu/import', ['document' => json_encode($export), 'confirm' => true])->assertRedirect('/office/menu');
        $roundtrip = $this->getJson('/office/menu/export')->assertOk()->json();
        self::assertSame(array_reverse($export['items']), $roundtrip['items']);
        $child = AdminMenuItem::query()->where('key', 'Child')->firstOrFail();
        self::assertSame('Root', $child->parent->key);
        self::assertSame(2, AdminMenuItem::query()->count());
    }

    public function test_artisan_can_export_restore_and_protect_an_existing_menu(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $root = $this->item('Root');
        $this->item('Child', ['parent_id' => $root->id, 'link_type' => 'admin_path', 'target' => 'articles']);
        $file = tempnam(sys_get_temp_dir(), 'lqa-menu-');

        try {
            $this->artisan('lqa:export-menu', ['path' => $file])->assertExitCode(0);
            $document = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('Root', $document['items'][1]['parent_key']);
            self::assertSame('articles', $document['items'][1]['target']);

            $this->item('Server-only');
            $this->artisan('lqa:import-menu', ['path' => $file])->assertExitCode(2);
            self::assertSame(3, AdminMenuItem::query()->count());

            $this->artisan('lqa:import-menu', ['path' => $file, '--force' => true])->assertExitCode(0);
            $this->artisan('lqa:export-menu', ['path' => $file])->assertExitCode(0);
            self::assertSame($document, json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR));
            self::assertSame(2, AdminMenuItem::query()->count());

            AdminMenuItem::query()->delete();
            $this->artisan('lqa:import-menu', ['path' => $file])->assertExitCode(0);
            self::assertSame('Root', AdminMenuItem::query()->where('key', 'Child')->firstOrFail()->parent->key);

            file_put_contents($file, '{');
            $this->artisan('lqa:import-menu', ['path' => $file, '--force' => true])->assertExitCode(2);
            self::assertSame(2, AdminMenuItem::query()->count());
        } finally {
            unlink($file);
        }
    }

    public function test_database_error_during_import_rolls_back_replacement(): void
    {
        $this->admin();
        $original = $this->item('Original');
        DB::unprepared("CREATE TRIGGER reject_menu BEFORE INSERT ON lqa_admin_menu_items
            WHEN NEW.key = 'Blocked' BEGIN SELECT RAISE(ABORT, 'fixture'); END");
        $rows = [
            [...$this->attributes('First'), 'parent_key' => null],
            [...$this->attributes('Blocked'), 'parent_key' => 'First'],
        ];
        $this->postJson('/office/menu/import', [
            'document' => json_encode(['version' => 1, 'items' => $rows]), 'confirm' => true,
        ])->assertStatus(500);
        self::assertSame([$original->id], AdminMenuItem::query()->pluck('id')->all());
    }

    private function admin(bool $super = true): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $admin = Admin::query()->create([
            'first_name' => 'Menu', 'last_name' => 'Admin', 'email' => 'menu@example.test',
            'password' => 'fixture-password', 'is_super_user' => $super,
        ]);
        $this->actingAs($admin, 'backoffice');
    }

    private function attributes(string $key): array
    {
        return ['key' => $key, 'title' => $key, 'link_type' => 'none', 'target_window' => '_self', 'is_active' => true];
    }

    private function item(string $key, array $overrides = []): AdminMenuItem
    {
        return AdminMenuItem::query()->create([...$this->attributes($key), ...$overrides]);
    }
}
