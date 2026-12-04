<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\Contracts\SearchProvider;
use HoangPhamDev\LaravelQuickAdmin\Data\SearchResult;
use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Search\AdminAccountSearchProvider;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Orchestra\Testbench\TestCase;

class AdminSearchTest extends TestCase
{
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
    }

    public function test_search_does_not_use_the_hosts_web_guard_and_validates_the_query(): void
    {
        $this->getJson('/office/search?q=ab')->assertUnauthorized();
        Auth::guard('web')->setUser(new GenericUser(['id' => 1, 'is_super_user' => true]));
        $this->getJson('/office/search?q=ab')->assertUnauthorized();
        $this->actingAs(new Admin(), 'backoffice');
        $this->get('/office/search?q[]=ab')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson('/office/search?q='.str_repeat('a', 201))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson('/office/search?q=%20a%20')->assertOk()->assertExactJson(['query' => 'a', 'results' => []]);

        config(['lqa.search.providers' => []]);
        $this->getJson('/office/search?q=accounts')->assertOk()->assertJsonCount(0, 'results');
    }

    public function test_default_provider_only_returns_accounts_to_an_authorized_admin(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $regular = $this->admin('someone@example.test');
        $manager = $this->admin('manager@example.test', super: true);
        $target = $this->admin('target_1@example.test');
        $this->admin('targetX1@example.test');
        config(['lqa.search.providers' => [AdminAccountSearchProvider::class]]);

        $endpoint = '/office/search?q=target_1';
        $this->actingAs($regular, 'backoffice')->getJson($endpoint)->assertOk()->assertJsonCount(0, 'results');
        $this->actingAs($manager, 'backoffice')->getJson($endpoint)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0', [
                'title' => 'Fixture Admin',
                'description' => $target->email,
                'url' => '/office/admins/'.$target->id.'/edit',
                'provider_label' => 'Admin accounts',
            ])
            ->assertDontSee($target->password);
    }

    public function test_provider_ability_runs_before_query_and_record_gates_and_limits_apply_to_results(): void
    {
        $admin = new Admin();
        $admin->id = 41;
        $this->actingAs($admin, 'backoffice');
        Gate::define('fixture.data', static fn (Admin $admin): bool => true);
        Gate::define('fixture.read', static fn (Admin $admin, SearchRecord $record): bool => $admin->id === $record->ownerId);
        config(['lqa.search.providers' => [
            SearchRestrictedProvider::class,
            SearchFixtureProvider::class,
            SearchSecondProvider::class,
            SearchThirdProvider::class,
        ]]);

        $this->getJson('/office/search?q=fixture')->assertOk()
            ->assertJsonCount(10, 'results')
            ->assertJsonPath('results.0.title', 'Visible 1')
            ->assertJsonPath('results.0.provider_label', 'Records')
            ->assertJsonPath('results.9.provider_label', 'Third provider')
            ->assertDontSee('Hidden record')
            ->assertDontSee('Restricted provider');
    }

    public function test_search_result_rejects_unsafe_destinations(): void
    {
        foreach (['javascript:alert(1)', '//example.test', '/%2Fdiagnostics', '/\\elsewhere'] as $url) {
            try {
                new SearchResult('Fixture', null, $url, 'fixture.read');
                self::fail('The unsafe URL was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('local path', $exception->getMessage());
            }
        }
    }

    private function admin(string $email, bool $super = false): Admin
    {
        return Admin::query()->create([
            'first_name' => 'Fixture', 'last_name' => 'Admin', 'email' => $email,
            'password' => 'fixture-password', 'is_super_user' => $super,
        ]);
    }
}

final readonly class SearchRecord
{
    public function __construct(public int $ownerId)
    {
    }
}

class SearchFixtureProvider implements SearchProvider
{
    public function ability(): string
    {
        return 'fixture.data';
    }

    public function label(): string
    {
        return 'Records';
    }

    public function search(string $keyword, Admin $admin, int $limit): iterable
    {
        // Yield beyond the budget so the manager's hard limits are exercised.
        yield new SearchResult('Hidden record', 'Hidden record', '/hidden', 'fixture.read', new SearchRecord(99));
        for ($index = 1; $index <= 20; $index++) {
            yield new SearchResult('Visible '.$index, null, '/visible/'.$index, 'fixture.read', new SearchRecord($admin->id));
        }
    }
}

final class SearchRestrictedProvider extends SearchFixtureProvider
{
    public function ability(): string
    {
        return 'lqa.super-user';
    }

    public function label(): string
    {
        return 'Restricted provider';
    }

    public function search(string $keyword, Admin $admin, int $limit): iterable
    {
        throw new \RuntimeException('A denied provider must not be queried.');
    }
}

class SearchSecondProvider extends SearchFixtureProvider
{
    public function label(): string
    {
        return 'Second provider';
    }

    public function search(string $keyword, Admin $admin, int $limit): iterable
    {
        foreach (parent::search($keyword, $admin, $limit) as $result) {
            if ($result->title !== 'Hidden record') {
                yield $result;
            }
        }
    }
}

final class SearchThirdProvider extends SearchSecondProvider
{
    public function label(): string
    {
        return 'Third provider';
    }
}
