<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

use HoangPhamDev\LaravelQuickAdmin\Crud\FieldValue;

final readonly class ResourceDefinition
{
    /** @param array<string, FieldDefinition> $fields */
    public function __construct(
        public CrudSource $source,
        public string $primaryKey,
        public string $uri,
        public string $routeName,
        public string $pagePath,
        public string $title,
        public array $fields,
        public array $abilities,
    ) {
    }

    /** Serialize selected raw database values. Naive datetimes use the storage timezone. */
    public function serialize(array $attributes, string $storageTimezone = 'UTC'): array
    {
        $result = [];
        foreach ($this->fields as $name => $field) {
            if (!$field->visible || !array_key_exists($name, $attributes)) {
                continue;
            }
            $value = $attributes[$name];
            if ($value === null) {
                $result[$name] = null;
                continue;
            }

            $result[$name] = FieldValue::serialize($name, $field->transport, $value, $field->validation['choices'] ?? [], $storageTimezone);
        }

        return $result;
    }
}
