<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

use BackedEnum;
use UnitEnum;

final readonly class SchemaColumn
{
    /**
     * @param array{kind: 'literal'|'expression', value: string|bool}|null $default
     * @param array{type: ?string, expression: ?string}|null $generation
     * @param list<int|string> $enumValues
     */
    private function __construct(
        public string $name,
        public string $kind,
        public string $nativeType,
        public bool $nullable,
        public ?array $default,
        public bool $autoIncrement,
        public ?array $generation,
        public ?int $length,
        public ?int $precision,
        public ?int $scale,
        public ?int $integerBits,
        public bool $unsigned,
        public array $enumValues,
    ) {
    }

    public static function inspect(array $column, string $driver, ?string $cast, ?string $identifier, bool $defaultIsExpression): self
    {
        $native = $column['type'];
        $type = strtolower(trim($column['type_name']));
        $unsigned = preg_match('/\bunsigned\b/i', $native) === 1;
        $bits = match ($type) {
            'tinyint' => 8,
            'smallint', 'int2' => 16,
            'mediumint' => 24,
            'int', 'integer', 'int4' => 32,
            'bigint', 'int8' => 64,
            default => null,
        };

        $kind = match (true) {
            in_array($type, ['bool', 'boolean'], true), strtolower($native) === 'tinyint(1)' => 'boolean',
            $bits !== null => 'integer',
            in_array($type, ['decimal', 'numeric'], true) => 'decimal',
            in_array($type, ['float', 'double', 'double precision', 'real'], true) => 'float',
            in_array($type, ['char', 'varchar', 'nchar', 'nvarchar', 'character', 'character varying'], true) => 'string',
            in_array($type, ['tinytext', 'text', 'mediumtext', 'longtext', 'clob'], true) => 'text',
            in_array($type, ['json', 'jsonb'], true) => 'json',
            in_array($type, ['datetime', 'timestamp'], true) => 'datetime',
            in_array($type, ['date', 'time', 'uuid', 'ulid', 'enum'], true) => $type,
            default => 'unsupported',
        };

        $values = [];
        if ($kind === 'enum') {
            $values = self::nativeEnumValues($native);
            if ($values === []) {
                $kind = 'unsupported';
            }
        } elseif ($kind !== 'unsupported' && $cast !== null && enum_exists($cast)) {
            $kind = 'enum';
            $values = array_map(
                static fn (UnitEnum $case): int|string => $case instanceof BackedEnum ? $case->value : $case->name,
                $cast::cases(),
            );
        } elseif ($kind === 'string' && $identifier !== null) {
            $kind = $identifier;
        } elseif ($kind === 'integer' && in_array($cast, ['bool', 'boolean'], true)) {
            $kind = 'boolean';
        } elseif (in_array($kind, ['string', 'text'], true) && in_array($cast, ['array', 'json', 'object', 'collection'], true)) {
            $kind = 'json';
        }

        preg_match('/\(\s*(\d+)\s*(?:,\s*(\d+)\s*)?\)/', $native, $size);
        $autoIncrement = (bool) $column['auto_increment'];

        return new self(
            name: $column['name'],
            kind: $kind,
            nativeType: $native,
            nullable: !$autoIncrement && $column['nullable'],
            default: self::databaseDefault($column['default'], $kind, $driver, $defaultIsExpression),
            autoIncrement: $autoIncrement,
            generation: $column['generation'] ?? null,
            length: in_array($kind, ['string', 'uuid', 'ulid'], true) && isset($size[1]) ? (int) $size[1] : null,
            precision: $kind === 'decimal' && isset($size[1]) ? (int) $size[1] : null,
            scale: $kind === 'decimal' && isset($size[1]) ? (int) ($size[2] ?? 0) : null,
            integerBits: $kind === 'integer' ? ($driver === 'sqlite' ? 64 : $bits) : null,
            unsigned: $unsigned,
            enumValues: $values,
        );
    }

    private static function databaseDefault(mixed $raw, string $kind, string $driver, bool $expression): ?array
    {
        if ($raw === null) {
            return null;
        }

        $value = (string) $raw;
        if ($driver === 'sqlite') {
            if (strcasecmp($value, 'null') === 0) {
                return null;
            }

            if (preg_match("/\A'((?:[^']|'')*)'\z/s", $value, $literal)) {
                $value = str_replace("''", "'", $literal[1]);
            } else {
                $expression = !is_numeric($value) && !in_array(strtolower($value), ['true', 'false'], true);
            }
        }

        if ($expression && preg_match('/\Acurrent_(timestamp|date|time)(?:\(([0-6]?)\))?\z/i', $value, $time)) {
            $value = 'CURRENT_'.strtoupper($time[1]).(isset($time[2]) && $time[2] !== '' ? '('.$time[2].')' : '');
        }

        if ($expression) {
            return ['kind' => 'expression', 'value' => $value];
        }

        if ($kind === 'boolean') {
            $value = match (strtolower($value)) {
                'true', '1' => true,
                'false', '0' => false,
                default => $value,
            };
        }

        return ['kind' => 'literal', 'value' => $value];
    }

    /** @return list<string> */
    private static function nativeEnumValues(string $type): array
    {
        $literal = "'(?:''|\\\\.|[^'\\\\])*'";
        if (!preg_match('~\Aenum\('.$literal.'(?:,\s*'.$literal.')*\)\z~is', $type)) {
            return [];
        }

        preg_match_all('~'.$literal.'~s', $type, $matches);

        return array_map(static fn (string $value): string => strtr(substr($value, 1, -1), [
            "''" => "'", "\\'" => "'", '\\\\' => '\\',
            '\\0' => "\0", '\\b' => "\x08", '\\n' => "\n", '\\r' => "\r", '\\t' => "\t", '\\Z' => "\x1a",
        ]), $matches[0]);
    }
}
