<?php

namespace App\Inventory\Domain\Service;

use InvalidArgumentException;

final class InventoryFields
{
    public static function number(mixed $value, int $max = PHP_INT_MAX): int
    {
        if ((! is_int($value) && ! is_string($value)) || ! filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]])) {
            throw new InvalidArgumentException('Expected a positive integer within range.');
        }

        return (int) $value;
    }

    public static function required(mixed $value, string $field): string
    {
        if (! is_string($value) || trim($value) === '' || str_contains($value, "\0")) {
            throw new InvalidArgumentException("Invalid or missing $field.");
        }

        return trim($value);
    }
}
