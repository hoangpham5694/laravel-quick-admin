<?php

namespace HoangPhamDev\LaravelQuickAdmin\Crud;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class FieldValue
{
    public static function serialize(string $name, string $transport, mixed $value, array $choices = [], string $storageTimezone = 'UTC'): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($transport) {
            'boolean' => match ($value) {
                true, 1, '1' => true,
                false, 0, '0' => false,
                default => throw new InvalidArgumentException('Invalid boolean column ['.$name.'].'),
            },
            'integer' => (int) $value,
            'float' => (float) $value,
            'integer-string', 'decimal-string' => is_int($value) || is_string($value)
                ? (string) $value
                : throw new InvalidArgumentException('Expected exact numeric value for ['.$name.'].'),
            'json' => is_string($value) ? json_decode($value, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING) : $value,
            'datetime' => ($value instanceof DateTimeInterface
                ? DateTimeImmutable::createFromInterface($value)
                : new DateTimeImmutable($value, new DateTimeZone($storageTimezone)))
                ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
            'enum' => self::enumValue($value, $choices, $name),
            default => $value instanceof DateTimeInterface
                ? $value->format($transport === 'date' ? 'Y-m-d' : 'H:i:s')
                : (string) $value,
        };
    }

    private static function enumValue(mixed $value, array $choices, string $name): int|string
    {
        $value = $value instanceof \BackedEnum ? $value->value : $value;
        foreach ($choices as $choice) {
            if ($value === $choice || (is_int($choice) && is_string($value) && (string) $choice === $value)) {
                return $choice;
            }
        }

        throw new InvalidArgumentException('Invalid enum column ['.$name.'].');
    }
}
