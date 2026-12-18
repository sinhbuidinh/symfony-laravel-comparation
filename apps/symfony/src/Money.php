<?php

namespace App;

use InvalidArgumentException;

final readonly class Money
{
    public function __construct(public int $cents)
    {
        // Leave room for basis-point multiplication and rounding.
        if ($cents < 0 || $cents > 900_000_000_000_000) {
            throw new InvalidArgumentException('Amount outside supported range.');
        }
    }

    public function percentage(int $basisPoints): self
    {
        return new self(intdiv($this->cents * $basisPoints + 5000, 10000));
    }
}
