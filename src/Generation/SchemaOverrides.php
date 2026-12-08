<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

use InvalidArgumentException;
use JsonException;
use stdClass;

final class SchemaOverrides
{
    public static function read(string $path): array
    {
        if (!is_file($path) || !is_readable($path) || filesize($path) > 1024 * 1024) {
            throw new InvalidArgumentException('Schema must be a readable JSON file of at most 1 MiB.');
        }

        try {
            $document = json_decode(file_get_contents($path) ?: '', false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Invalid schema JSON: '.$exception->getMessage(), previous: $exception);
        }
        self::object($document, ['version', 'fields'], 'schema');
        if (($document->version ?? null) !== 1 || !is_array($document->fields ?? null)) {
            throw new InvalidArgumentException('Schema requires version 1 and a fields list.');
        }

        $fields = [];
        foreach ($document->fields as $entry) {
            self::object($entry, ['name', 'label', 'input', 'visible', 'editable', 'searchable', 'sortable', 'validation', 'relation', 'upload', 'choices'], 'field');
            $name = $entry->name ?? null;
            if (!is_string($name) || isset($fields[$name])) {
                throw new InvalidArgumentException('Schema fields require unique names.');
            }
            $fields[$name] = $entry;
        }

        return $fields;
    }

    public static function apply(FieldDefinition $field, stdClass $entry): FieldDefinition
    {
        $name = $field->name;
        $values = (array) $entry;
        foreach (['visible', 'editable', 'searchable', 'sortable'] as $flag) {
            if (array_key_exists($flag, $values) && !is_bool($values[$flag])) {
                throw new InvalidArgumentException($name.'.'.$flag.' must be a boolean.');
            }
        }
        $visible = $entry->visible ?? $field->visible;
        $editable = $entry->editable ?? ($visible && $field->editable);
        $searchable = $entry->searchable ?? ($visible && $field->searchable);
        $sortable = $entry->sortable ?? ($visible && $field->sortable);
        if ((!$field->visible && $visible) || (!$field->editable && $editable)
            || (!$visible && ($editable || $searchable || $sortable))
            || ($searchable && ($field->transport !== 'string' || $field->relation !== null))
            || ($sortable && $field->transport === 'json')) {
            throw new InvalidArgumentException('Schema mapping is incompatible with field ['.$name.'].');
        }

        $label = $values['label'] ?? $field->label;
        if (array_key_exists('label', $values) && (!is_string($label) || trim($label) === '' || mb_strlen($label) > 255)) {
            throw new InvalidArgumentException($name.'.label must be a non-empty string of at most 255 characters.');
        }
        $input = array_key_exists('input', $values) ? $entry->input : $field->input;
        $textInputs = ['text', 'textarea', 'rich-text'];
        if (array_key_exists('input', $values) && (!$editable || !is_string($input)
            || ($input !== $field->input
                && !(in_array($input, $textInputs, true) && in_array($field->input, $textInputs, true))
                && !($input === 'multi-select' && in_array($field->input, ['json', 'textarea'], true))))) {
            throw new InvalidArgumentException('Unsupported input override for ['.$name.'].');
        }

        $validation = $field->validation;
        $transport = $field->transport;
        $typescript = $field->typescript;
        if ($input === 'multi-select') {
            if ($validation['unique'] || $field->relation !== null) {
                throw new InvalidArgumentException('Multi-select requires a non-unique field without a foreign key ['.$name.'].');
            }
            $transport = 'json';
            $typescript = 'unknown';
            $searchable = false;
            $sortable = false;
            $validation['kind'] = 'json';
            $choices = $entry->choices ?? null;
            if (!is_array($choices) || $choices === [] || count($choices) > 100
                || array_filter($choices, static fn ($choice) => !is_string($choice) || trim($choice) !== $choice || $choice === '' || mb_strlen($choice) > 255)
                || count(array_unique($choices)) !== count($choices)) {
                throw new InvalidArgumentException('Multi-select requires 1 to 100 unique string choices for ['.$name.'].');
            }
            $validation['choices'] = $choices;
            $validation['multiSelect'] = true;
        } elseif (array_key_exists('choices', $values)) {
            throw new InvalidArgumentException('Choices require a multi-select field ['.$name.'].');
        }

        if (array_key_exists('validation', $values)) {
            self::object($entry->validation, ['length', 'requiredOnCreate'], $name.'.validation');
            if (!$editable) {
                throw new InvalidArgumentException('Validation override requires an editable field.');
            }
            foreach ((array) $entry->validation as $key => $value) {
                if ($key === 'length' && (!in_array($field->input, ['text', 'textarea'], true)
                    || !is_int($value) || $value < 1 || ($validation['length'] !== null && $value > $validation['length']))) {
                    throw new InvalidArgumentException('Invalid validation length for ['.$name.'].');
                }
                if ($key === 'requiredOnCreate' && (!is_bool($value) || (!$value && $validation[$key]))) {
                    throw new InvalidArgumentException('Invalid creation requirement for ['.$name.'].');
                }
                $validation[$key] = $value;
            }
        }

        $relation = $field->relation;
        if (array_key_exists('relation', $values)) {
            self::object($entry->relation, ['enabled', 'async'], $name.'.relation');
            $options = (array) $entry->relation;
            if ($relation === null || array_filter($options, static fn ($value) => !is_bool($value))
                || (($options['async'] ?? false) && (!$editable || !($options['enabled'] ?? true)))) {
                throw new InvalidArgumentException('Relation override requires an inferred foreign key and a boolean enabled value.');
            }
            if (($entry->relation->async ?? false) && ($entry->relation->enabled ?? true)) {
                $relation['async'] = true;
                $input = 'async-relation-select';
            }
            if (!($entry->relation->enabled ?? true)) {
                $editable = false;
                $relation = null;
            }
        }

        if (array_key_exists('upload', $values)) {
            self::object($entry->upload, ['kind', 'maxKiB'], $name.'.upload');
            $kind = $entry->upload->kind ?? null;
            $max = $entry->upload->maxKiB ?? null;
            if (!$editable || $relation !== null || $validation['unique'] || in_array($input, ['rich-text', 'multi-select'], true)
                || !in_array($field->input, ['text', 'textarea'], true)
                || ($validation['length'] !== null && $validation['length'] < 64)
                || !in_array($kind, ['file', 'image'], true) || !is_int($max) || $max < 1 || $max > 10240) {
                throw new InvalidArgumentException('Invalid upload configuration for ['.$name.'].');
            }
            $input = $kind;
            $searchable = false;
            $validation['upload'] = ['kind' => $kind, 'maxKiB' => $max];
        }

        return new FieldDefinition(
            $field->name, $transport, $editable ? $input : 'readonly', $typescript,
            $field->nullable, $visible, $editable, $searchable, $sortable, $field->default, $validation, $relation, $label,
        );
    }

    private static function object(mixed $value, array $keys, string $name): void
    {
        if (!$value instanceof stdClass || array_diff(array_keys((array) $value), $keys) !== []) {
            throw new InvalidArgumentException('Invalid object or unknown key in '.$name.'.');
        }
    }
}

