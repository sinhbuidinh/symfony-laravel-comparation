<?php

namespace App\WorkOrder\Domain\Workflow;

use App\Pricing\Domain\Enum\LineKind;
use App\Shared\Domain\Input;
use App\Shared\Domain\Money;
use DomainException;
use InvalidArgumentException;

final class RepairItems
{
    public static function estimate(mixed $lines): array
    {
        if (! is_array($lines) || ! $lines) {
            throw new InvalidArgumentException('Estimate required.');
        }
        $result = [];
        foreach ($lines as $line) {
            $name = Input::required($line->name ?? null, 'repair name');
            if (in_array($name, array_column($result, 'name'), true)) {
                throw new InvalidArgumentException('Duplicate repair.');
            }
            $kind = $line->kind ?? LineKind::Labor->value;
            if (! is_string($kind) || ! LineKind::tryFrom($kind)) {
                throw new InvalidArgumentException('Expected labor or part.');
            }
            $quantity = Input::number($line->quantity ?? 1);
            $result[] = ['name' => $name, 'amount_cents' => Input::number($line->amount_cents ?? null, intdiv(Money::MAX_CENTS, $quantity)), 'kind' => $kind, 'quantity' => $quantity];
        }

        return $result;
    }

    public static function completed(mixed $items, array $estimate): array
    {
        $expected = array_column($estimate, 'name');
        if (! is_array($items) || ! $expected || count($items) !== count($expected)) {
            throw new DomainException('Complete all estimated repairs.');
        }
        foreach ($items as $item) {
            $index = array_search($item, $expected, true);
            if ($index === false) {
                throw new DomainException('Unexpected or duplicate repair.');
            }
            unset($expected[$index]);
        }

        return $items;
    }
}
