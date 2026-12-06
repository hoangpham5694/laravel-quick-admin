<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Models\AdminMenuItem;
use HoangPhamDev\LaravelQuickAdmin\Notifications\AdminNotification;
use HoangPhamDev\LaravelQuickAdmin\Services\AdminNotificationSender;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;

class FoundationTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [\Inertia\ServiceProvider::class, LaravelQuickAdminServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('cache.default', 'array');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('lqa.guard', 'backoffice');
        $app['config']->set('lqa.prefix', 'backoffice');
    }

    public function test_package_registers_a_custom_admin_guard_without_replacing_the_web_guard(): void
    {
        self::assertSame('users', config('auth.guards.web.provider'));
        self::assertSame(Admin::class, Auth::guard('backoffice')->getProvider()->getModel());
        self::assertSame('/backoffice/login', route('lqa.login', absolute: false));
        $this->get('/backoffice')->assertRedirect('/backoffice/login');
        $this->getJson('/backoffice')->assertUnauthorized();
    }

    public function test_protected_gate_uses_the_admin_guard_even_when_the_web_guard_has_a_user(): void
    {
        Route::prefix(config('lqa.prefix'))
            ->middleware(['web', 'lqa.super-user'])
            ->get('/restricted-fixture', static fn () => response()->noContent());

        $this->get('/backoffice/restricted-fixture')->assertRedirect('/backoffice/login');
        $this->getJson('/backoffice/restricted-fixture')->assertUnauthorized();

        Auth::guard('web')->setUser(new GenericUser(['id' => 1, 'is_super_user' => true]));
        $this->getJson('/backoffice/restricted-fixture')->assertUnauthorized();

        Auth::guard('backoffice')->setUser(new Admin(['is_super_user' => false]));
        $this->getJson('/backoffice/restricted-fixture')->assertForbidden();

        Auth::guard('backoffice')->setUser(new Admin(['is_super_user' => true]));
        $this->getJson('/backoffice/restricted-fixture')->assertNoContent();

        self::assertSame('web', Auth::getDefaultDriver());
        self::assertFalse(Gate::allows('lqa.super-user'));
    }

    public function test_package_migrations_use_owned_tables_and_roll_back(): void
    {
        $this->artisan('migrate')->assertExitCode(0);

        $admin = Admin::query()->create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => 'test@example.test',
            'password' => 'test-only-password',
        ]);
        self::assertArrayNotHasKey('password', $admin->toArray());
        self::assertTrue(password_verify('test-only-password', $admin->password));

        $parent = AdminMenuItem::query()->create(['key' => 'parent', 'title' => 'Parent']);
        $child = $parent->children()->create(['key' => 'parent.child', 'title' => 'Child']);
        self::assertTrue($child->parent->is($parent));

        self::assertFalse(Schema::hasTable('admins'));
        self::assertFalse(Schema::hasTable('admin_menu_items'));
        self::assertTrue(Schema::hasTable('lqa_notifications'));

        $this->artisan('migrate:rollback')->assertExitCode(0);
        self::assertFalse(Schema::hasTable('lqa_admins'));
        self::assertFalse(Schema::hasTable('lqa_admin_menu_items'));
        self::assertFalse(Schema::hasTable('lqa_notifications'));
    }

    public function test_seeded_admin_can_log_in_and_log_out_without_using_web_guard(): void
    {
        $this->artisan('migrate')->assertExitCode(0);

        $this->artisan('lqa:seed-admin')
            ->expectsQuestion('First name', 'First')
            ->expectsQuestion('Last name', 'Admin')
            ->expectsQuestion('Email', 'admin@example.test')
            ->expectsQuestion('Password (at least 12 characters)', 'fixture-password-123')
            ->expectsQuestion('Confirm password', 'fixture-password-123')
            ->assertExitCode(0);

        $this->artisan('lqa:seed-admin')
            ->expectsQuestion('First name', 'First')
            ->expectsQuestion('Last name', 'Admin')
            ->expectsQuestion('Email', 'admin@example.test')
            ->assertExitCode(1);
        self::assertSame(1, Admin::query()->count());

        $this->withSession(['host-preference' => 'keep']);
        $beforeLoginId = session()->getId();
        $beforeLoginToken = session()->token();

        $this->post('/backoffice/login', [
            'email' => 'admin@example.test',
            'password' => 'fixture-password-123',
        ])->assertRedirect('/backoffice');

        $this->assertAuthenticated('backoffice');
        $this->assertGuest('web');
        self::assertNotSame($beforeLoginId, session()->getId());
        self::assertNotSame($beforeLoginToken, session()->token());
        $headers = ['X-Inertia' => 'true'];
        $this->get('/backoffice', $headers)->assertOk()
            ->assertJsonPath('flash.lqaToast.message', 'Signed in successfully.');
        $this->get('/backoffice', $headers)->assertOk()
            ->assertJsonMissingPath('flash.lqaToast');
        $hostUser = new GenericUser(['id' => 42]);
        Auth::guard('web')->setUser($hostUser);
        $beforeLogoutId = session()->getId();
        $beforeLogoutToken = session()->token();
        $this->post('/backoffice/logout')->assertRedirect('/backoffice/login')
            ->assertSessionHas('host-preference', 'keep');
        $this->assertGuest('backoffice');
        self::assertSame($hostUser, Auth::guard('web')->user());
        self::assertNotSame($beforeLogoutId, session()->getId());
        self::assertNotSame($beforeLogoutToken, session()->token());
    }

    public function test_remember_me_uses_the_admin_guard_and_invalidates_the_cookie_on_logout_and_password_change(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $this->freezeTime();
        config(['lqa.remember_me.duration_minutes' => 45, 'session.secure' => true]);
        $credentials = ['email' => 'remember@example.test', 'password' => 'fixture-password-123'];
        $admin = Admin::query()->create([...$credentials, 'first_name' => 'Remember', 'last_name' => 'Fixture']);
        $guard = Auth::guard('backoffice');
        $cookieName = $guard->getRecallerName();
        $restart = function (): void {
            $this->flushSession();
            Auth::forgetGuards();
        };

        $this->postJson('/backoffice/login', [...$credentials, 'remember' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('remember')->assertCookieMissing($cookieName);
        $this->post('/backoffice/login', [...$credentials, 'remember' => false])
            ->assertRedirect('/backoffice')->assertCookieMissing($cookieName);
        self::assertEmpty($admin->refresh()->getRememberToken());
        $restart();
        $this->get('/backoffice')->assertRedirect('/backoffice/login');

        $response = $this->postJson('/backoffice/login', [...$credentials, 'remember' => true])
            ->assertRedirect('/backoffice');
        $cookie = $response->getCookie($cookieName, decrypt: false);
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        self::assertTrue($cookie->isSecure());
        self::assertSame(now()->addMinutes(45)->timestamp, $cookie->getExpiresTime());
        $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
        $token = $admin->refresh()->getRememberToken();
        self::assertNotEmpty($token);

        $restart();
        $this->withCredentials()->withUnencryptedCookie($cookieName, $cookie->getValue())
            ->getJson('/backoffice/menu')->assertForbidden();
        $this->assertAuthenticatedAs($admin, 'backoffice');
        self::assertTrue(Auth::guard('backoffice')->viaRemember());
        $this->assertGuest('web');

        $this->withCredentials()->postJson('/backoffice/logout')
            ->assertRedirect('/backoffice/login')->assertCookieExpired($cookieName);
        self::assertNotSame($token, $admin->refresh()->getRememberToken());
        $restart();
        $this->get('/backoffice')->assertRedirect('/backoffice/login');

        $remembered = $this->post('/backoffice/login', [...$credentials, 'remember' => true])->assertRedirect('/backoffice');
        $cookieBeforePasswordChange = $remembered->getCookie($cookieName, decrypt: false);
        self::assertNotNull($cookieBeforePasswordChange);
        $this->put('/backoffice/profile/password', [
            'current_password' => $credentials['password'],
            'password' => 'replacement-password-123',
            'password_confirmation' => 'replacement-password-123',
        ])->assertRedirect('/backoffice/profile');

        $restart();
        $this->withUnencryptedCookie($cookieName, $cookieBeforePasswordChange->getValue())
            ->get('/backoffice')->assertRedirect('/backoffice/login');
        $this->assertGuest('backoffice');
    }

    public function test_login_throttles_failed_credentials_and_allows_login_after_the_window(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        Admin::query()->create([
            'first_name' => 'First',
            'last_name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'fixture-password-123',
        ]);

        $this->freezeTime();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/backoffice/login', [
                'email' => 'ADMIN@example.test',
                'password' => 'wrong-password',
            ])->assertUnprocessable()->assertJsonPath('errors.email.0', 'The provided credentials do not match our records.');
        }

        $credentials = ['email' => 'admin@example.test', 'password' => 'fixture-password-123'];
        $this->postJson('/backoffice/login', $credentials)->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Too many attempts. Try again in 60 seconds.');
        $this->assertGuest('backoffice');

        $this->travel(61)->seconds();
        $this->postJson('/backoffice/login', $credentials)->assertRedirect('/backoffice');
        $this->assertAuthenticated('backoffice');
    }

    public function test_login_and_logout_require_valid_csrf_tokens(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $admin = Admin::query()->create([
            'first_name' => 'First',
            'last_name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'fixture-password-123',
        ]);

        // Laravel bypasses CSRF in the testing environment.
        $this->app->instance('env', 'local');
        $this->withSession(['_token' => 'session-token']);
        $credentials = ['email' => $admin->email, 'password' => 'fixture-password-123'];
        $this->post('/backoffice/login', $credentials)->assertStatus(419);
        $this->assertGuest('backoffice');
        $this->post('/backoffice/login', [...$credentials, '_token' => 'session-token'])
            ->assertRedirect('/backoffice');
        $this->post('/backoffice/logout', ['_token' => 'session-token'])->assertStatus(419);
        $this->assertAuthenticatedAs($admin, 'backoffice');
        $this->post('/backoffice/logout', ['_token' => session()->token()])->assertRedirect('/backoffice/login');
        $this->assertGuest('backoffice');
    }

    public function test_database_notifications_are_stored_and_read_per_admin(): void
    {
        $this->artisan('migrate')->assertExitCode(0);

        $first = Admin::query()->create([
            'first_name' => 'First',
            'last_name' => 'Admin',
            'email' => 'first@example.test',
            'password' => 'test-only-password',
            'is_super_user' => true,
        ]);
        $second = Admin::query()->create([
            'first_name' => 'Second',
            'last_name' => 'Admin',
            'email' => 'second@example.test',
            'password' => 'test-only-password',
        ]);

        $sender = $this->app->make(AdminNotificationSender::class);
        $sender->sendToAdmin($second->id, new AdminNotification('Personal', 'lqa.dashboard'));
        $sender->sendToSuperUsers(new AdminNotification('Super users', 'lqa.dashboard'));
        $sender->sendToAll(new AdminNotification('Everyone', 'lqa.dashboard'));

        self::assertFalse(Schema::hasTable('notifications'));
        self::assertSame(2, $first->unreadNotifications()->count());
        self::assertSame(2, $second->unreadNotifications()->count());

        $personal = $second->unreadNotifications()
            ->where('data->title', 'Personal')
            ->firstOrFail();
        self::assertSame(AdminNotification::class, $personal->type);
        self::assertSame([
            'title' => 'Personal',
            'route_name' => 'lqa.dashboard',
            'route_parameters' => [],
        ], $personal->data);
        self::assertFalse($first->notifications()->whereKey($personal->id)->exists());

        $personal->markAsRead();
        self::assertSame(1, $second->readNotifications()->count());
        self::assertSame(1, $second->unreadNotifications()->count());
        self::assertSame(2, $first->unreadNotifications()->count());
    }
}
