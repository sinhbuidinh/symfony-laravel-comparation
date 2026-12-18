<?php

namespace App\Booking\Application;

use App\Booking\Domain\BookingInterval;
use UnexpectedValueException;

final readonly class BookingQuery
{
    public function __construct(private BookingRepositoryInterface $repository, private AvailabilityCheckerInterface $availability) {}

    public function find(int $id): array
    {
        return $this->repository->get((string) $id) ?? throw new UnexpectedValueException('Booking not found.');
    }

    public function search(array $filters, int $page, int $size): array
    {
        return $this->repository->search($filters, $page, $size);
    }

    public function available(int $mechanic, BookingInterval $interval): bool
    {
        return $this->availability->isAvailable((string) $mechanic, $interval->start, $interval->end);
    }
}
