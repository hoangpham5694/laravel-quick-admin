<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Orchestra\Testbench\TestCase;

class AdminAccountTest extends TestCase
{
    private const INERTIA = ['X-Inertia' => 'true'];

    private const DETAILS = ['first_name' => 'Fixture', 'last_name' => 'Admin', 'email' => 'fixture@example.test'];

    private const PASSWORD = 'fixture-password';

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
        $app['config']->set('lqa.locale', 'vi');
        $app['config']->set('lqa.login_captcha.recaptcha.secret_key', 'captcha-private-fixture');
    }

    public function test_guest_and_host_user_cannot_read_or_modify_admin_accounts(): void
    {
        $this->get('/office/login', self::INERTIA)->assertOk()
            ->assertJsonPath('props.admin', null)
            ->assertJsonPath('props.locale', 'vi')
            ->assertJsonPath('props.permissions.manageAdmins', false)
            ->assertJsonPath('props.links.admins', null)
            ->assertDontSee('captcha-private-fixture');
        $this->get('/office/profile')->assertRedirect('/office/login');
        $this->get('/office/admins')->assertRedirect('/office/login');
        $this->get('/office/admins/42/edit')->assertRedirect('/office/login');
        Auth::guard('web')->setUser(new GenericUser(['id' => 7, 'is_super_user' => true]));
        $this->patchJson('/office/profile', self::DETAILS)->assertUnauthorized();
        $this->postJson('/office/admins', self::DETAILS)->assertUnauthorized();
    }

    public function test_regular_admin_can_edit_own_profile_but_cannot_access_management(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $regular = $this->admin();
        $other = $this->admin('other@example.test', super: true);
        $this->actingAs($regular, 'backoffice');

        $this->get('/office/admins', self::INERTIA)->assertForbidden()->assertJsonPath('component', 'error');
        $this->get('/office/admins/create', self::INERTIA)->assertForbidden();
        $this->get('/office/admins/'.$other->id.'/edit', self::INERTIA)->assertForbidden();
        $this->patchJson('/office/admins/999999', ['is_super_user' => true])->assertForbidden();
        $this->deleteJson('/office/admins/'.$other->id)->assertForbidden();
        $this->postJson('/office/admins', self::DETAILS)->assertForbidden();

        $this->get('/office/profile', self::INERTIA)->assertOk()->assertJsonPath('component', 'profile/edit')
            ->assertJsonPath('props.admin', ['id' => $regular->id, 'name' => 'Fixture Admin'])
            ->assertJsonPath('props.profile.email', $regular->email)
            ->assertJsonPath('props.links.profile', '/office/profile')
            ->assertJsonPath('props.links.admins', null)
            ->assertJsonPath('props.permissions.manageAdmins', false)
            ->assertJsonMissingPath('props.profile.password')
            ->assertJsonMissingPath('props.profile.remember_token')
            ->assertDontSee('private-remember-token')
            ->assertDontSee('captcha-private-fixture')
            ->assertDontSee($regular->password);

        $this->patchJson('/office/profile', [...self::DETAILS, 'email' => $other->email])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->patch('/office/profile', [...self::DETAILS, 'email' => 'new@example.test', 'is_super_user' => true])
            ->assertRedirect('/office/profile');
        self::assertSame('new@example.test', $regular->refresh()->email);
        self::assertFalse($regular->is_super_user);
        self::assertNull($regular->email_verified_at);
        self::assertSame('other@example.test', $other->refresh()->email);
    }

    public function test_profile_password_change_requires_current_password_and_rotates_session(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $admin = $this->admin();
        $this->actingAs($admin, 'backoffice')->withSession(['web-state' => 'keep']);
        $id = session()->getId();
        $token = session()->token();
        $newPassword = ['password' => 'new-strong-password', 'password_confirmation' => 'new-strong-password'];

        $this->putJson('/office/profile/password', [...$newPassword, 'current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        self::assertTrue(Hash::check(self::PASSWORD, $admin->refresh()->password));
        $this->put('/office/profile/password', [...$newPassword, 'current_password' => self::PASSWORD])
            ->assertRedirect('/office/profile')->assertSessionHas('web-state', 'keep');
        self::assertNotSame($id, session()->getId());
        self::assertNotSame($token, session()->token());
        self::assertTrue(Hash::check($newPassword['password'], $admin->refresh()->password));
        self::assertNotSame('private-remember-token', $admin->remember_token);
    }

    public function test_super_user_manages_accounts_without_disclosing_credentials_or_removing_own_access(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $super = $this->admin(super: true);
        $this->actingAs($super, 'backoffice');
        $this->get('/office/admins/create', self::INERTIA)->assertOk()->assertJsonPath('component', 'admins/edit');

        $password = ['password' => 'created-password', 'password_confirmation' => 'created-password'];
        $data = [...self::DETAILS, ...$password, 'email' => 'managed@example.test'];
        foreach (["bad\0password-value", str_repeat('é', 37)] as $invalidPassword) {
            $this->postJson('/office/admins', [
                ...$data, 'password' => $invalidPassword, 'password_confirmation' => $invalidPassword,
            ])->assertUnprocessable()->assertJsonValidationErrors('password');
        }

        $this->post('/office/admins', $data)->assertRedirect('/office/admins');
        $managed = Admin::query()->where('email', $data['email'])->firstOrFail();
        self::assertTrue(Hash::check($password['password'], $managed->password));

        $this->get('/office/admins', self::INERTIA)->assertOk()->assertJsonPath('component', 'admins/index')
            ->assertJsonPath('props.permissions.manageAdmins', true)
            ->assertJsonPath('props.links.admins', '/office/admins')
            ->assertJsonPath('props.accounts.1.email', $managed->email)
            ->assertJsonPath('props.pagination.page', 1)
            ->assertJsonMissingPath('props.accounts.1.password')
            ->assertJsonMissingPath('props.accounts.1.remember_token')
            ->assertDontSee($managed->password);
        $this->get('/office/admins/'.$managed->id.'/edit', self::INERTIA)->assertOk()
            ->assertJsonPath('props.account.id', $managed->id)
            ->assertJsonMissingPath('props.account.password');

        $managed->setRememberToken('previous-remember-token');
        $managed->save();
        $newPassword = ['password' => 'updated-password', 'password_confirmation' => 'updated-password'];
        $target = '/office/admins/'.$managed->id;
        $this->patch($target, [...$data, ...$newPassword, 'is_super_user' => true])->assertRedirect($target.'/edit');
        self::assertTrue($managed->refresh()->is_super_user);
        self::assertTrue(Hash::check($newPassword['password'], $managed->password));
        self::assertNotSame('previous-remember-token', $managed->getRememberToken());
        $this->delete($target)->assertRedirect('/office/admins');
        self::assertTrue($managed->refresh()->trashed());
        $this->get($target.'/edit', self::INERTIA)->assertNotFound();
        $this->postJson('/office/admins', $data)->assertUnprocessable()->assertJsonValidationErrors('email');

        $self = '/office/admins/'.$super->id;
        $this->get($self.'/edit', self::INERTIA)->assertOk()->assertJsonPath('props.actions.delete', null);
        $this->patchJson($self, [...self::DETAILS, 'is_super_user' => false])->assertUnprocessable()
            ->assertJsonValidationErrors('is_super_user');
        $this->patchJson($self, [...self::DETAILS, ...$newPassword])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->deleteJson($self)->assertForbidden();
        self::assertTrue($super->refresh()->is_super_user);
    }

    private function admin(string $email = 'fixture@example.test', bool $super = false): Admin
    {
        $admin = Admin::query()->create([
            ...self::DETAILS, 'email' => $email, 'password' => self::PASSWORD, 'is_super_user' => $super,
        ]);
        $admin->forceFill(['remember_token' => 'private-remember-token', 'email_verified_at' => now()])->save();

        return $admin;
    }
}
