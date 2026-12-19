<?php

namespace App\Booking\Domain;

use App\Booking\Domain\Enum\BookingStatus;
use DateTimeImmutable;
use DomainException;

final readonly class Booking
{
    private function __construct(
        public ?int $id,
        public int $customerId,
        public int $vehicleId,
        public int $serviceId,
        public ?int $mechanicId,
        public BookingInterval $interval,
        public BookingStatus $status,
    ) {}

    public static function create(int $customer, int $vehicle, int $service, ?int $mechanic, BookingInterval $interval): self
    {
        return new self(null, $customer, $vehicle, $service, $mechanic, $interval, BookingStatus::Active);
    }

    public static function restore(array $row): self
    {
        return new self($row['id'], $row['customer_id'], $row['vehicle_id'], $row['service_id'], $row['mechanic_id'],
            new BookingInterval(new DateTimeImmutable($row['starts_at']), new DateTimeImmutable($row['ends_at'])),
            BookingStatus::from($row['status']));
    }

    public function assertActive(): void
    {
        if ($this->status !== BookingStatus::Active) {
            throw new DomainException('Booking already cancelled.');
        }
    }

    public function cancel(): self
    {
        $this->assertActive();

        return new self($this->id, $this->customerId, $this->vehicleId, $this->serviceId, $this->mechanicId, $this->interval, BookingStatus::Cancelled);
    }

    public function reschedule(BookingInterval $interval): self
    {
        $this->assertActive();

        return new self($this->id, $this->customerId, $this->vehicleId, $this->serviceId, $this->mechanicId, $interval, $this->status);
    }
}
