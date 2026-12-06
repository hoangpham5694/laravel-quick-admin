<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

final readonly class FieldDefinition
{
    public function __construct(
        public string $name,
        public string $transport,
        public string $input,
        public string $typescript,
        public bool $nullable,
        public bool $visible,
        public bool $editable,
        public bool $searchable,
        public bool $sortable,
        public ?array $default,
        public array $validation,
        public ?array $relation,
        public ?string $label = null,
    ) {
    }
}
