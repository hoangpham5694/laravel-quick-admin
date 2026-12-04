<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

final readonly class CrudSource
{
    public function __construct(
        public string $modelClass,
        public string $table,
        public string $connection,
        public bool $createModel,
    ) {
    }
}
