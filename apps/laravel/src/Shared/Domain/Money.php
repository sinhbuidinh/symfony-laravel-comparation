<?php

namespace App\Shared\Domain;

use InvalidArgumentException;

final readonly class Money
{
    public const MAX_CENTS = 900_000_000_000_000;

    public const BASIS_POINTS = 10_000;

    public function __construct(public int $cents)
    {
        // Leave room for basis-point multiplication and rounding.
        if ($cents < 0 || $cents > self::MAX_CENTS) {
            throw new InvalidArgumentException('Amount outside supported range.');
        }
    }

    public function percentage(int $basisPoints): self
    {
        return new self(intdiv($this->cents * $basisPoints + intdiv(self::BASIS_POINTS, 2), self::BASIS_POINTS));
    }
}
