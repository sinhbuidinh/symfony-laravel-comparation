<?php

namespace App\Booking\Application;

use App\Booking\Domain\Booking;
use App\Booking\Domain\BookingInterval;
use App\Booking\Domain\BookingReason;
use App\Booking\Domain\Enum\BookingStatus;
use InvalidArgumentException;
use UnexpectedValueException;

final readonly class BookingCommands
{
    public function __construct(private BookingRepositoryInterface $repository) {}

    public function create(int $customer, int $vehicle, int $service, ?int $mechanic, BookingInterval $interval, int $actor, BookingReason $reason): array
    {
        $booking = Booking::create($customer, $vehicle, $service, $mechanic, $interval);

        return $this->repository->transaction(fn () => $this->persist($booking, null, $actor, $reason));
    }

    public function cancel(int $id, int $actor, BookingReason $reason): array
    {
        return $this->change($id, $actor, $reason, fn (Booking $booking) => $booking->cancel());
    }

    /** @param callable(): BookingInterval $interval */
    public function reschedule(int $id, int $actor, BookingReason $reason, callable $interval): array
    {
        return $this->change($id, $actor, $reason, function (Booking $booking) use ($interval) {
            // Preserve conflict precedence over malformed replacement times.
            $booking->assertActive();

            return $booking->reschedule($interval());
        });
    }

    private function change(int $id, int $actor, BookingReason $reason, callable $transition): array
    {
        return $this->repository->transaction(function () use ($id, $actor, $reason, $transition) {
            $before = $this->repository->get((string) $id) ?? throw new UnexpectedValueException('Booking not found.');

            return $this->persist($transition(Booking::restore($before)), $before, $actor, $reason);
        });
    }

    private function persist(Booking $booking, ?array $before, int $actor, BookingReason $reason): array
    {
        if ($booking->status === BookingStatus::Active && $booking->mechanicId !== null) {
            $this->repository->requireMechanic((string) $booking->mechanicId);
        }
        if ($before === null && (! $this->repository->ownsVehicle($booking->customerId, $booking->vehicleId)
            || ! $this->repository->activeService($booking->serviceId))) {
            throw new InvalidArgumentException('Invalid vehicle ownership or inactive/unknown service.');
        }
        $after = $this->repository->save($booking);
        $this->repository->record($before, $after, $actor, $reason->value);

        return $after;
    }
}
