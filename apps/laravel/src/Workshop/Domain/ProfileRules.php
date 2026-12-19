<?php

namespace App\Workshop\Domain;

use InvalidArgumentException;

final class ProfileRules
{
    public static function customer(array $input, bool $partial): array
    {
        return self::validate($input, ['name' => 150, 'email' => 254, 'phone' => 30], $partial);
    }

    public static function vehicle(array $input, bool $partial): array
    {
        return self::validate($input, ['plate_number' => 20, 'make' => 100, 'model' => 100, 'year' => 4], $partial);
    }

    private static function validate(array $input, array $limits, bool $partial): array
    {
        if (! $input || array_diff_key($input, $limits)) {
            throw new InvalidArgumentException('Supply only editable fields.');
        }
        $values = [];
        foreach ($limits as $key => $max) {
            if ($partial && ! array_key_exists($key, $input)) {
                continue;
            }
            $value = $input[$key] ?? null;
            if ($key === 'year') {
                if (! is_int($value) || $value < 1886 || $value > (int) gmdate('Y') + 1) {
                    throw new InvalidArgumentException('Invalid year.');
                }
                $values[$key] = $value;

                continue;
            }
            if (! is_string($value) || str_contains($value, "\0")) {
                throw new InvalidArgumentException("Invalid $key.");
            }
            $value = trim($value);
            $value = match ($key) {
                'email' => strtolower($value),
                'plate_number' => strtoupper(preg_replace('/[\s.-]+/u', '', $value)),
                default => $value,
            };
            if (mb_strlen($value) < ($key === 'phone' ? 5 : 1) || mb_strlen($value) > $max
                || ($key === 'email' && ! filter_var($value, FILTER_VALIDATE_EMAIL))
                || ($key === 'plate_number' && ! preg_match('/^[A-Z0-9]+$/D', $value))) {
                throw new InvalidArgumentException("Invalid $key.");
            }
            $values[$key] = $value;
        }

        return $values;
    }
}
