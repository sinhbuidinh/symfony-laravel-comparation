# Requirement 02 — Booking Management

## Mục tiêu

Customer đặt lịch dịch vụ cho một vehicle trong một khoảng thời gian; booking có thể được gán mechanic.

## Business rules

1. Vehicle phải thuộc customer gửi booking.
2. `starts_at` phải nhỏ hơn `ends_at`.
3. Mechanic không thể có hai active bookings overlap.
4. Cancelled booking không chiếm slot.
5. Reschedule phải kiểm tra availability lại.
6. Create/reschedule phải an toàn trước concurrent requests.
7. Mọi thay đổi trạng thái phải có history và actor/reason phù hợp.
8. Time interval boundary phải được định nghĩa nhất quán (khuyến nghị half-open interval `[start, end)`).

## API

| Method | Endpoint | Behavior |
|---|---|---|
| POST | `/api/bookings` | Create booking |
| GET | `/api/bookings/{id}` | Booking detail |
| GET | `/api/bookings` | Search bookings |
| POST | `/api/bookings/{id}/cancel` | Cancel booking |
| POST | `/api/bookings/{id}/reschedule` | Reschedule booking |
| GET | `/api/mechanics/{id}/availability` | Check availability |

## Functions / use cases

- `CreateBooking`: verify customer, vehicle, service; validate interval; check availability; persist transactionally; record history; emit `BookingCreated`.
- `GetBooking`: load booking details.
- `SearchBookings`: filter by status/date/customer/mechanic; paginate.
- `CancelBooking`: validate state; require reason; update state/history; emit `BookingCancelled`.
- `RescheduleBooking`: re-check availability; update atomically; record before/after values.
- `CheckMechanicAvailability`: find overlaps, excluding cancelled bookings.

## Interfaces for fair comparison

```php
interface BookingRepositoryInterface
{
    public function get(string $id): ?Booking;
    public function save(Booking $booking): void;
}

interface AvailabilityCheckerInterface
{
    public function isAvailable(
        string $mechanicId,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt
    ): bool;
}
```

## Concurrency tests

- Two requests create overlapping booking for the same mechanic.
- Two requests reschedule into the same slot.
- Cancellation races with rescheduling.
- Failure between booking persistence and history persistence rolls back.
- Cached availability is stale.

Application-level check-then-insert alone is insufficient. Evaluate a PostgreSQL exclusion constraint, locking, or serializable transaction strategy and document the chosen guarantee.
