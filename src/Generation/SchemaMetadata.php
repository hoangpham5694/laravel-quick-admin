<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

final readonly class SchemaMetadata
{
    /**
     * @param array<string, SchemaColumn> $columns
     * @param list<string> $primaryKey
     * @param list<array{name: string, columns: list<string>, type: ?string, primary: bool, unique: bool, partial: bool, prefix: bool, expression: bool}> $indexes
     * @param list<array{name: ?string, columns: list<string>, foreign_schema: ?string, foreign_table: string, foreign_columns: list<string>, on_update: string, on_delete: string}> $foreignKeys
     * @param array{primaryKey: string, keyType: string, incrementing: bool, casts: array, fillable: array, guarded: array, hidden?: array, visible?: array, timestamps?: array, softDeletes: bool, deletedAt: ?string}|null $model
     * @param list<string> $warnings
     */
    public function __construct(
        public CrudSource $source,
        public string $driver,
        public array $columns,
        public array $primaryKey,
        public array $indexes,
        public array $foreignKeys,
        public ?array $model,
        public array $warnings,
    ) {
    }
}
