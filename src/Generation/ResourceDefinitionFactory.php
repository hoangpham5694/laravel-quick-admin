<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

use InvalidArgumentException;

final class ResourceDefinitionFactory
{
    public function make(SchemaMetadata $schema, string $uri, string $indexRoute, string $pagePath, string $title, array $overrides = []): ResourceDefinition
    {
        if (count($schema->primaryKey) !== 1) {
            throw new InvalidArgumentException('CRUD requires a single database primary key.');
        }
        $key = $schema->primaryKey[0];
        if (!isset($schema->columns[$key]) || ($schema->model['primaryKey'] ?? $key) !== $key) {
            throw new InvalidArgumentException('The model and database primary key must agree.');
        }

        $fields = [];
        foreach ($schema->columns as $column) {
            $fields[$column->name] = $this->field($schema, $column, $key);
        }
        foreach ($overrides as $name => $override) {
            if (!isset($fields[$name])) {
                throw new InvalidArgumentException('Unknown schema field ['.$name.'].');
            }
            $fields[$name] = SchemaOverrides::apply($fields[$name], $override);
        }
        if (!$fields[$key]->visible || !in_array($fields[$key]->transport, ['string', 'integer', 'integer-string'], true)) {
            throw new InvalidArgumentException('The primary key must have a supported, visible scalar type.');
        }

        $resource = substr($indexRoute, 0, -strlen('.index'));
        $abilities = [];
        foreach (['index' => 'viewAny', 'show' => 'view', 'create' => 'create', 'store' => 'create',
            'edit' => 'update', 'update' => 'update', 'destroy' => 'delete'] as $action => $policy) {
            $abilities[$action] = ['gate' => $resource.'.'.$policy, 'policy' => $policy,
                'subject' => in_array($policy, ['viewAny', 'create'], true) ? 'model' : 'record'];
        }

        return new ResourceDefinition($schema->source, $key, $uri, $resource, $pagePath, $title, $fields, $abilities);
    }

    private function field(SchemaMetadata $schema, SchemaColumn $column, string $key): FieldDefinition
    {
        $name = $column->name;
        $model = $schema->model ?? [];
        $cast = $model['casts'][$name] ?? '';
        $cast = is_string($cast) ? $cast : '';
        $safe = preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $name) && $column->kind !== 'unsupported'
            && !preg_match('/(?:password|passwd|secret|token|credential|private_?key|api_?key|tenant|organization_id|account_id)/i', $name)
            && !in_array(strtolower($name), ['created_at', 'updated_at', 'deleted_at', 'email_verified_at'], true)
            && !in_array($name, [$model['deletedAt'] ?? null, ...($model['hidden'] ?? []), ...($model['timestamps'] ?? [])], true)
            && !preg_match('/\A(?:hashed|encrypted)(?::|$)/i', $cast)
            && !str_starts_with($name, '_')
            && (($model['visible'] ?? []) === [] || in_array($name, $model['visible'], true))
            && $column->generation === null;
        $fillable = $model['fillable'] ?? [];
        $guarded = $model['guarded'] ?? [];
        $massAssignable = $fillable !== [] ? in_array($name, $fillable, true)
            : !in_array('*', $guarded, true) && !in_array($name, $guarded, true);
        $editable = $safe && $massAssignable && $name !== $key && !$column->autoIncrement;
        $relation = null;
        $foreign = array_values(array_filter($schema->foreignKeys, static fn (array $fk): bool => in_array($name, $fk['columns'], true)));
        if ($safe && count($foreign) === 1 && $foreign[0]['columns'] === [$name]
            && count($foreign[0]['foreign_columns']) === 1 && $foreign[0]['foreign_schema'] === null) {
            $relation = ['table' => $foreign[0]['foreign_table'], 'column' => $foreign[0]['foreign_columns'][0],
                'requiresAuthorization' => true];
        }
        if ($foreign !== [] && $relation === null) {
            $editable = false;
        }

        [$transport, $input, $ts] = match ($column->kind) {
            'integer' => ($column->integerBits ?? 64) >= 53
                ? ['integer-string', 'integer', 'string'] : ['integer', 'integer', 'number'],
            'decimal' => ['decimal-string', 'decimal', 'string'],
            'float' => ['float', 'number', 'number'],
            'boolean' => ['boolean', 'switch', 'boolean'],
            'json' => ['json', 'json', 'unknown'],
            'date', 'time', 'datetime' => [$column->kind, $column->kind, 'string'],
            'enum' => ['enum', 'select', implode(' | ', array_map(
                static fn (int|string $value): string => json_encode($value, JSON_THROW_ON_ERROR), $column->enumValues,
            )) ?: 'never'],
            'text' => ['string', 'textarea', 'string'],
            default => ['string', 'text', 'string'],
        };

        return new FieldDefinition(
            $name, $transport, $editable ? ($relation === null ? $input : 'relation-select') : 'readonly',
            $column->nullable && $ts !== 'unknown' ? $ts.' | null' : $ts,
            $column->nullable, (bool) $safe, (bool) $editable,
            $safe && $relation === null && in_array($column->kind, ['string', 'text'], true),
            $safe && !in_array($column->kind, ['json', 'text'], true),
            $safe ? $column->default : null,
            $editable ? [
                'kind' => $column->kind,
                'requiredOnCreate' => !$column->nullable && $column->default === null,
                'optionalOnUpdate' => true,
                'nullable' => $column->nullable,
                'length' => $column->length,
                'precision' => $column->precision,
                'scale' => $column->scale,
                'integerBits' => $column->integerBits,
                'unsigned' => $column->unsigned,
                'choices' => $column->enumValues,
                'format' => match ($column->kind) {
                    'date' => 'Y-m-d', 'time' => 'H:i:s', 'datetime' => 'ISO 8601 with offset', default => null,
                },
                'unique' => $this->unique($schema, $name),
            ] : ($safe && $column->kind === 'enum' ? ['choices' => $column->enumValues] : []),
            $relation,
        );
    }

    private function unique(SchemaMetadata $schema, string $name): bool
    {
        foreach ($schema->indexes as $index) {
            if ($index['columns'] === [$name] && $index['unique'] && !$index['partial'] && !$index['prefix'] && !$index['expression']) {
                return true;
            }
        }

        return false;
    }
}
