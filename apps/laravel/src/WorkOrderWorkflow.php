<?php

namespace App;

use DomainException;
use InvalidArgumentException;

final class WorkOrderWorkflow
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

    private static function estimate(mixed $lines): array
    {
        if (! is_array($lines) || ! $lines) {
            throw new InvalidArgumentException('Estimate required.');
        }
        $result = [];
        foreach ($lines as $line) {
            $name = self::required($line->name ?? null, 'repair name');
            if (in_array($name, array_column($result, 'name'), true)) {
                throw new InvalidArgumentException('Duplicate repair.');
            }
            $kind = $line->kind ?? LineKind::Labor->value;
            if (! is_string($kind) || ! LineKind::tryFrom($kind)) {
                throw new InvalidArgumentException('Expected labor or part.');
            }
            $quantity = self::number($line->quantity ?? 1);
            $result[] = ['name' => $name, 'amount_cents' => self::number($line->amount_cents ?? null, intdiv(Money::MAX_CENTS, $quantity)), 'kind' => $kind, 'quantity' => $quantity];
        }

        return $result;
    }

    public static function advance(array $order, object $input): array
    {
        $target = WorkOrderStatus::tryFrom(self::required($input->status ?? null, 'status'));
        if (! $target || ! WorkOrderStatus::from($order['status'])->allows($target)) {
            throw new DomainException('Transition forbidden from current status.');
        }
        switch ($target) {
            case WorkOrderStatus::Inspecting:
                $order['findings'] = self::required($input->findings ?? null, 'findings');
                break;
            case WorkOrderStatus::WaitingForApproval:
                self::required($order['findings'], 'findings');
                $order['estimate'] = self::estimate($input->estimate ?? null);
                break;
            case WorkOrderStatus::Approved:
                self::estimate($order['estimate']);
                break;
            case WorkOrderStatus::WaitingForPayment:
                $items = $input->completed_items ?? null;
                $expected = array_column($order['estimate'], 'name');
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
                $order['completed_items'] = $items;
                break;
            case WorkOrderStatus::OnHold:
            case WorkOrderStatus::Cancelled:
            case WorkOrderStatus::Rejected:
                self::required($input->reason ?? null, 'reason');
                break;
        }
        $order['status'] = $target->value;

        return $order;
    }
}
