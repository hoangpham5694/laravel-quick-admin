<?php

namespace HoangPhamDev\LaravelQuickAdmin\Search;

use HoangPhamDev\LaravelQuickAdmin\Contracts\SearchProvider;
use HoangPhamDev\LaravelQuickAdmin\Data\SearchResult;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use HoangPhamDev\LaravelQuickAdmin\Support\AdminAccount;
use Illuminate\Database\Eloquent\Builder;

final class AdminAccountSearchProvider implements SearchProvider
{
    public function label(): string
    {
        return __('Admin accounts');
    }

    public function ability(): string
    {
        return AdminAccount::MANAGE;
    }

    public function search(string $keyword, Admin $admin, int $limit): iterable
    {
        $pattern = '%'.strtr(mb_strtolower($keyword), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $accounts = Admin::query()
            ->where(static fn (Builder $query) => $query
                ->whereRaw("LOWER(first_name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(last_name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]))
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'first_name', 'last_name', 'email']);

        foreach ($accounts as $account) {
            yield new SearchResult(
                trim($account->first_name.' '.$account->last_name),
                $account->email,
                route('lqa.admins.edit', $account, absolute: false),
                AdminAccount::MANAGE,
                $account,
            );
        }
    }
}
