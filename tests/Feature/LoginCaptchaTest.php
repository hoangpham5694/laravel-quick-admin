<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class LoginCaptchaTest extends TestCase
{
    private const CREDENTIALS = ['email' => 'admin@example.test', 'password' => 'fixture-password-123'];

    private const RESPONSE = ['success' => true, 'hostname' => 'admin.example.test', 'action' => 'admin_login', 'score' => 0.9];

    protected function getPackageProviders($app): array
    {
        return [\Inertia\ServiceProvider::class, LaravelQuickAdminServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('app.url', 'http://admin.example.test');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
        $app['config']->set('lqa.login_captcha', [
            'enabled' => true,
            'provider' => 'recaptcha',
            'recaptcha' => ['site_key' => 'public-key', 'secret_key' => 'private-key', 'min_score' => 0.5],
            'turnstile' => ['site_key' => 'public-key', 'secret_key' => 'private-key'],
        ]);
    }

    public static function providers(): array
    {
        return [
            'reCAPTCHA v3' => ['recaptcha', 'https://www.google.com/recaptcha/api/siteverify'],
            'Turnstile' => ['turnstile', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'],
        ];
    }

    #[DataProvider('providers')]
    public function test_valid_captcha_allows_login_and_only_public_settings_reach_inertia(string $provider, string $endpoint): void
    {
        config(['lqa.login_captcha.provider' => $provider]);
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response(self::RESPONSE)]);

        $this->artisan('migrate')->assertExitCode(0);
        Admin::query()->create(['first_name' => 'First', 'last_name' => 'Admin', ...self::CREDENTIALS]);

        $this->get('/admin/login', ['X-Inertia' => 'true'])->assertOk()
            ->assertJsonPath('props.captcha', ['provider' => $provider, 'siteKey' => 'public-key', 'action' => 'admin_login'])
            ->assertDontSee('private-key');
        $this->post('/admin/login', [...self::CREDENTIALS, 'captcha_token' => 'valid-token'])->assertRedirect('/admin');
        $this->assertAuthenticated('lqa_admin');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === $endpoint
            && $request['secret'] === 'private-key' && $request['response'] === 'valid-token');
    }

    public static function invalidResponses(): array
    {
        return [
            'invalid token' => [['success' => false]],
            'mismatched action' => [['action' => 'other']],
            'mismatched hostname' => [['hostname' => 'elsewhere.example.test']],
            'missing hostname' => [['hostname' => null]],
            'low score' => [['score' => 0.4]],
            'provider error' => [['error-codes' => ['timeout-or-duplicate']]],
        ];
    }

    #[DataProvider('invalidResponses')]
    public function test_invalid_provider_responses_reject_login(array $override): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://www.google.com/recaptcha/api/siteverify' => Http::response(array_replace(self::RESPONSE, $override))]);

        $this->postJson('/admin/login', [...self::CREDENTIALS, 'captcha_token' => 'candidate-token'])
            ->assertUnprocessable()->assertJsonValidationErrors('captcha_token');
        $this->assertGuest('lqa_admin');
        Http::assertSentCount(1);
    }

    public function test_missing_oversized_and_unconfigured_turnstile_are_rejected_locally(): void
    {
        config(['lqa.login_captcha.provider' => 'turnstile']);
        Http::preventStrayRequests();
        Http::fake();
        $this->postJson('/admin/login', self::CREDENTIALS)
            ->assertUnprocessable()->assertJsonPath('errors.captcha_token.0', 'Complete CAPTCHA verification and try again.');
        $this->postJson('/admin/login', [...self::CREDENTIALS, 'captcha_token' => str_repeat('a', 2049)])
            ->assertUnprocessable()->assertJsonValidationErrors('captcha_token');

        config(['lqa.login_captcha.turnstile.secret_key' => null]);
        $this->get('/admin/login', ['X-Inertia' => 'true'])->assertOk()
            ->assertJsonPath('props.captcha', ['provider' => 'unavailable']);
        $this->postJson('/admin/login', [...self::CREDENTIALS, 'captcha_token' => 'candidate-token'])
            ->assertUnprocessable()->assertJsonPath('errors.captcha_token.0', 'CAPTCHA verification is unavailable. Please contact the site administrator.');

        Http::assertNothingSent();
    }

    public function test_provider_connection_timeout_returns_a_validation_error_without_flashing_the_token(): void
    {
        config(['lqa.login_captcha.provider' => 'turnstile']);
        Http::preventStrayRequests();
        Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::failedConnection('Operation timed out')]);

        $this->from('/admin/login')
            ->post('/admin/login', [...self::CREDENTIALS, 'captcha_token' => 'candidate-token'])
            ->assertRedirect('/admin/login')->assertSessionHasErrors('captcha_token')
            ->assertSessionMissing('_old_input.captcha_token');
        $this->assertGuest('lqa_admin');
    }
}
