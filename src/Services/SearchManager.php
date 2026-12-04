<?php

namespace HoangPhamDev\LaravelQuickAdmin\Services;

use HoangPhamDev\LaravelQuickAdmin\Contracts\SearchProvider;
use HoangPhamDev\LaravelQuickAdmin\Data\SearchResult;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Gate;
use LogicException;

final class SearchManager
{
    public const MIN_LENGTH = 2;

    public const MAX_LENGTH = 200;

    private const LIMIT = 10;

    private const PER_PROVIDER = 5;

    public function __construct(private readonly Container $container)
    {
    }

    public function search(string $keyword, Admin $admin): array
    {
        $gate = Gate::forUser($admin);
        $results = [];

        foreach (config('lqa.search.providers', []) as $class) {
            if (!is_string($class) || !is_subclass_of($class, SearchProvider::class)) {
                throw new LogicException('Configured LQA search providers must implement SearchProvider.');
            }

            $provider = $this->container->make($class);
            if (!$gate->allows($provider->ability())) {
                continue;
            }

            $limit = min(self::PER_PROVIDER, self::LIMIT - count($results));
            $count = 0;
            foreach ($provider->search($keyword, $admin, $limit) as $result) {
                if (!$result instanceof SearchResult) {
                    throw new LogicException('LQA search providers must yield SearchResult objects.');
                }

                if ($gate->allows($result->ability, $result->subject === null ? [] : [$result->subject])) {
                    $results[] = [
                        'title' => $result->title,
                        'description' => $result->description,
                        'url' => $result->url,
                        'provider_label' => $provider->label(),
                    ];
                }

                if (++$count >= $limit) {
                    break;
                }
            }

            if (count($results) === self::LIMIT) {
                break;
            }
        }

        return $results;
    }
}
