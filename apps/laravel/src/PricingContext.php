<?php

namespace App;

final readonly class PricingContext
{
    public function __construct(
        public Money $balance,
        public bool $member,
        public bool $insured,
        public ?string $promotion,
    ) {}
}
