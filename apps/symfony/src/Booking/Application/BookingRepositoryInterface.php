<?php

namespace App\Booking\Application;

use App\Booking\Domain\Booking;

interface BookingRepositoryInterface
{
    public function transaction(callable $work): array;

    public function get(string $id): ?array;

    public function save(Booking $booking): array;

    public function ownsVehicle(int $customer, int $vehicle): bool;

    public function activeService(int $service): bool;

    public function requireMechanic(string $id): void;

    public function record(?array $before, array $after, int $actor, string $reason): void;

    public function search(array $filters, int $page, int $size): array;
}
