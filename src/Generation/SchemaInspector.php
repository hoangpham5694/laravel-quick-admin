<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Expression;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class SchemaInspector
{
    public function __construct(private readonly DatabaseManager $database)
    {
    }

    public function inspect(CrudSource $source, ?Model $model = null): SchemaMetadata
    {
        if (!preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $source->table)) {
            throw new InvalidArgumentException('Table must be an unqualified SQL identifier (letters, digits or underscores).');
        }

        $connection = $this->database->connection($source->connection);
        $driver = $connection->getDriverName();
        if (!in_array($driver, ['sqlite', 'mysql'], true)) {
            throw new InvalidArgumentException('Schema inspection supports SQLite and MySQL connections. Received ['.$driver.'].');
        }

        $builder = $connection->getSchemaBuilder();
        $table = $source->table;
        try {
            if (!$builder->hasTable($table)) {
                throw new InvalidArgumentException('Table ['.$table.'] does not exist on connection ['.$source->connection.'].');
            }

            $rawColumns = $builder->getColumns($table);
            $indexes = $this->indexes($connection, $table, $builder->getIndexes($table));
            $foreignKeys = $this->foreignKeys($connection, $builder->getForeignKeys($table));
            $expressions = $driver === 'mysql' ? $this->mysqlDefaultExpressions($connection, $table) : [];
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new RuntimeException('Unable to inspect tables on connection ['.$source->connection.'].', previous: $exception);
        }

        $primary = array_values(array_filter($indexes, static fn (array $index): bool => $index['primary']));
        $primaryKey = $primary[0]['columns'] ?? [];
        [$modelInfo, $identifier] = $model === null ? [null, null] : $this->modelMetadata($model);
        $warnings = match (true) {
            $primaryKey === [] => ['No database primary key found.'],
            count($primaryKey) > 1 => ['Composite primary key ['.implode(', ', $primaryKey).'] requires explicit handling before CRUD generation.'],
            $modelInfo !== null && $modelInfo['primaryKey'] !== $primaryKey[0] =>
                ['Model key ['.$modelInfo['primaryKey'].'] differs from database primary key ['.$primaryKey[0].'].'],
            default => [],
        };

        $columns = [];
        foreach ($rawColumns as $raw) {
            $name = $raw['name'];
            $cast = $modelInfo['casts'][$name] ?? null;
            $column = SchemaColumn::inspect(
                $raw,
                $driver,
                is_string($cast) ? $cast : null,
                $modelInfo !== null && $modelInfo['primaryKey'] === $name ? $identifier : null,
                isset($expressions[$name]),
            );

            if ($column->kind === 'unsupported') {
                $warnings[] = 'Column ['.$name.'] uses unsupported type ['.$column->nativeType.'].';
            }

            $columns[$name] = $column;
        }

        return new SchemaMetadata($source, $driver, $columns, $primaryKey, $indexes, $foreignKeys, $modelInfo, $warnings);
    }

    private function modelMetadata(Model $model): array
    {
        $traits = class_uses_recursive($model);
        $softDeletes = isset($traits[SoftDeletes::class]);
        $identifier = match (true) {
            isset($traits[HasUuids::class]) => 'uuid',
            isset($traits[HasUlids::class]) => 'ulid',
            default => null,
        };

        return [[
            'primaryKey' => $model->getKeyName(),
            'keyType' => $model->getKeyType(),
            'incrementing' => $model->getIncrementing(),
            'casts' => $model->getCasts(),
            'fillable' => $model->getFillable(),
            'guarded' => $model->getGuarded(),
            'hidden' => $model->getHidden(),
            'visible' => $model->getVisible(),
            'timestamps' => [$model->getCreatedAtColumn(), $model->getUpdatedAtColumn()],
            'softDeletes' => $softDeletes,
            'deletedAt' => $softDeletes ? $model->getDeletedAtColumn() : null,
        ], $identifier];
    }

    private function mysqlDefaultExpressions(Connection $connection, string $table): array
    {
        return $connection->table(new Expression('information_schema.COLUMNS'))
            ->useWritePdo()
            ->where('TABLE_SCHEMA', $connection->getDatabaseName())
            ->where('TABLE_NAME', $connection->getTablePrefix().$table)
            ->where('EXTRA', 'like', '%DEFAULT_GENERATED%')
            ->pluck('EXTRA', 'COLUMN_NAME')
            ->all();
    }

    private function indexes(Connection $connection, string $table, array $indexes): array
    {
        $physicalTable = $connection->getTablePrefix().$table;
        // Laravel's index list flattens compound indexes and omits partial/prefix/expression flags.
        $details = $connection->getDriverName() === 'sqlite'
            ? $connection->selectFromWriteConnection(
                'select il.name as index_name, ii.name as column_name, il.partial, null as sub_part '
                .'from pragma_index_list(?) il join pragma_index_info(il.name) ii order by il.name, ii.seqno',
                [$physicalTable],
            )
            : $connection->selectFromWriteConnection(
                'select INDEX_NAME as index_name, COLUMN_NAME as column_name, 0 as partial, SUB_PART as sub_part '
                .'from information_schema.STATISTICS where TABLE_SCHEMA = ? and TABLE_NAME = ? order by INDEX_NAME, SEQ_IN_INDEX',
                [$connection->getDatabaseName(), $physicalTable],
            );
        $parts = [];
        foreach ($details as $detail) {
            $parts[strtolower($detail->index_name)][] = $detail;
        }

        $normalized = [];
        foreach ($indexes as $index) {
            $rows = $parts[strtolower($index['name'])] ?? [];
            $columns = $rows === [] ? $index['columns'] : array_values(array_filter(array_column($rows, 'column_name'), 'is_string'));
            $normalized[] = [
                'name' => $index['primary'] ? 'primary' : $index['name'],
                'columns' => $columns,
                'type' => $index['type'],
                'primary' => $index['primary'],
                'unique' => $index['unique'],
                'partial' => (bool) ($rows[0]->partial ?? false),
                'prefix' => array_filter(array_column($rows, 'sub_part'), static fn ($length): bool => $length !== null) !== [],
                'expression' => $rows !== [] && count($columns) !== count($rows),
            ];
        }
        usort($normalized, static fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return $normalized;
    }

    private function foreignKeys(Connection $connection, array $keys): array
    {
        $local = $connection->getDriverName() === 'sqlite' ? 'main' : $connection->getDatabaseName();
        $prefix = $connection->getTablePrefix();
        foreach ($keys as &$key) {
            if ($key['foreign_schema'] === $local) {
                $key['foreign_schema'] = null;
            }
            if ($key['foreign_schema'] === null && str_starts_with($key['foreign_table'], $prefix)) {
                $key['foreign_table'] = substr($key['foreign_table'], strlen($prefix));
            }

            $key['foreign_columns'] = array_values(array_filter($key['foreign_columns'], static fn (string $name): bool => $name !== ''));
        }
        unset($key);
        usort($keys, static fn (array $a, array $b): int => [$a['columns'], $a['foreign_table']] <=> [$b['columns'], $b['foreign_table']]);

        return $keys;
    }
}
