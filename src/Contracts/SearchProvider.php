<?php

namespace HoangPhamDev\LaravelQuickAdmin\Contracts;

use HoangPhamDev\LaravelQuickAdmin\Data\SearchResult;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;

interface SearchProvider
{
    public function label(): string;

    public function ability(): string;

    /**
     * Scope the query to this admin and return at most $limit candidates.
     *
     * @return iterable<SearchResult>
     */
    public function search(string $keyword, Admin $admin, int $limit): iterable;
}
