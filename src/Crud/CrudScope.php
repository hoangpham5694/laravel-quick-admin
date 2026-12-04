<?php

namespace HoangPhamDev\LaravelQuickAdmin\Crud;

use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as TableQuery;

interface CrudScope
{
    /** Constrain records to this admin. Add any columns required by record policies. */
    public function constrain(Builder $query, Admin $admin): void;

    /** Constrain the related query. Return false if the relation is unavailable to this admin. */
    public function constrainRelation(TableQuery $query, Admin $admin, string $field): bool;
}
