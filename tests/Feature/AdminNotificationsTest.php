<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Models\AdminDatabaseNotification;
use HoangPhamDev\LaravelQuickAdmin\Notifications\AdminNotification;
use HoangPhamDev\LaravelQuickAdmin\Services\AdminNotificationSender;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Orchestra\Testbench\TestCase;

class AdminNotificationsTest extends TestCase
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
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
        $app['config']->set('lqa.guard', 'backoffice');
        $app['config']->set('lqa.prefix', 'office');
        $app['config']->set('lqa.per_page', 2);
    }

    public function test_unread_preview_pagination_and_read_actions_are_scoped_to_the_recipient(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $first = $this->admin('first@example.test');
        $second = $this->admin('second@example.test');
        $sender = app(AdminNotificationSender::class);

        $this->freezeTime();
        $sender->sendToAdmin($first->id, new AdminNotification('Old notice', 'lqa.profile'));
        $old = $first->notifications()->firstOrFail();
        $this->travel(1)->minutes();
        $sender->sendToAdmin($first->id, new AdminNotification('Middle notice', 'lqa.profile'));
        $this->travel(1)->minutes();
        $sender->sendToAdmin($first->id, new AdminNotification('New notice', 'lqa.profile'));
        $new = $first->notifications()->firstOrFail();
        $sender->sendToAdmin($second->id, new AdminNotification('Private to second', 'lqa.dashboard'));
        $other = $second->notifications()->firstOrFail();
        $foreignType = $this->record($first, ['title' => 'Host-only notification'], 'host.custom');
        $base = '/office/notifications';
        $this->actingAs($first, 'backoffice');

        $this->get('/office', self::INERTIA)->assertOk()
            ->assertJsonPath('props.notificationInbox.unread', 3)
            ->assertJsonPath('props.notificationInbox.recent.0.id', $new->id)
            ->assertJsonMissingPath('props.notificationInbox.recent.0.data')
            ->assertJsonMissingPath('props.notificationInbox.recent.0.notifiable_id')
            ->assertDontSee('Private to second')
            ->assertDontSee('Host-only notification');
        $this->get($base, self::INERTIA)->assertOk()->assertJsonPath('component', 'notifications/index')
            ->assertJsonCount(2, 'props.entries')
            ->assertJsonPath('props.pagination.lastPage', 2);
        $this->get($base.'?page=2', self::INERTIA)->assertOk()
            ->assertJsonPath('props.entries.0.id', $old->id)
            ->assertJsonPath('props.entries.0.readAt', null)
            ->assertJsonPath('props.pagination.page', 2);

        $this->patchJson($base.'/'.$other->id.'/read')->assertNotFound();
        $this->post($base.'/'.$other->id.'/open', [], self::INERTIA)->assertNotFound();
        $this->patch($base.'/'.$old->id.'/read', ['page' => 2])->assertRedirect($base.'?page=2');
        $readAt = $old->refresh()->read_at->toIso8601String();
        $this->get($base.'?page=2', self::INERTIA)->assertOk()
            ->assertJsonPath('props.entries.0.readAt', $readAt)
            ->assertJsonPath('props.notificationInbox.unread', 2)
            ->assertJsonPath('flash.lqaToast.message', 'Notification marked as read.');
        $this->travel(1)->minutes();
        $this->patch($base.'/'.$old->id.'/read')->assertRedirect($base);
        self::assertSame($readAt, $old->refresh()->read_at->toIso8601String());
        $this->post($base.'/'.$new->id.'/open', [], self::INERTIA)->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/office/profile'));
        self::assertNotNull($new->refresh()->read_at);

        $this->patch($base.'/read-all')->assertRedirect($base);
        $this->get($base, self::INERTIA)->assertOk()
            ->assertJsonPath('props.notificationInbox.unread', 0)
            ->assertJsonPath('flash.lqaToast.message', 'All notifications marked as read.');
        self::assertNull($foreignType->refresh()->read_at);
        self::assertNull($other->refresh()->read_at);
        $this->actingAs($second, 'backoffice');
        $this->get($base, self::INERTIA)->assertOk()
            ->assertJsonPath('props.notificationInbox.unread', 1)
            ->assertJsonCount(1, 'props.entries')
            ->assertJsonPath('props.entries.0.id', $other->id)
            ->assertJsonPath('props.entries.0.readAt', null);
    }

    public function test_guest_and_web_guard_are_isolated_and_an_empty_inbox_stays_empty(): void
    {
        $base = '/office/notifications';
        $this->get('/office/login', self::INERTIA)->assertOk()->assertJsonPath('props.notificationInbox', null);
        $this->get($base)->assertRedirect('/office/login');
        Auth::guard('web')->setUser(new GenericUser(['id' => 8, 'is_super_user' => true]));
        $this->patchJson($base.'/read-all')->assertUnauthorized();

        $this->artisan('migrate')->assertExitCode(0);
        $this->actingAs($this->admin('empty@example.test'), 'backoffice');
        $this->patch($base.'/read-all')->assertRedirect($base);
        $this->get($base, self::INERTIA)->assertOk()
            ->assertJsonPath('props.notificationInbox.unread', 0)
            ->assertJsonPath('props.notificationInbox.recent', [])
            ->assertJsonPath('props.entries', [])
            ->assertJsonMissingPath('flash.lqaToast');
    }

    public function test_missing_and_ineligible_destinations_fall_back_to_inbox(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $admin = $this->admin('recipient@example.test');
        Route::domain('outside.example.test')->get('/outside', static fn () => 'outside')->name('fixture.outside');
        Route::get('/parameter/{id}', static fn () => 'parameter')->name('fixture.parameter');
        Route::post('/write', static fn () => 'write')->name('fixture.write');
        Route::getRoutes()->refreshNameLookups();

        $entries = [];
        foreach (['missing.route', 'fixture.outside', 'fixture.parameter', 'fixture.write'] as $route) {
            $entries[] = $this->record($admin, ['title' => 'Old target', 'route_name' => $route, 'secret' => 'hidden-fixture']);
        }
        $this->actingAs($admin, 'backoffice')->get('/office/notifications', self::INERTIA)->assertOk()
            ->assertJsonPath('props.entries.0.open', null)
            ->assertJsonPath('props.notificationInbox.recent.3.open', null)
            ->assertDontSee('hidden-fixture');
        foreach ($entries as $entry) {
            $this->post('/office/notifications/'.$entry->id.'/open', [], self::INERTIA)
                ->assertRedirect('/office/notifications');
            self::assertNotNull($entry->refresh()->read_at);
        }
    }

    private function admin(string $email): Admin
    {
        return Admin::query()->create([
            'first_name' => 'Recipient', 'last_name' => 'Admin', 'email' => $email, 'password' => 'fixture-password',
        ]);
    }

    private function record(Admin $admin, array $data, string $type = AdminNotification::class): AdminDatabaseNotification
    {
        return $admin->notifications()->create(['id' => (string) Str::uuid(), 'type' => $type, 'data' => $data]);
    }
}
