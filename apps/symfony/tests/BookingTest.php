<?php

use App\Booking\Domain\Booking;
use App\Booking\Domain\BookingInterval;
use App\Booking\Domain\Enum\BookingStatus;
use PHPUnit\Framework\TestCase;

final class BookingTest extends TestCase
{
    public function test_equal_instants_with_different_offsets_are_invalid(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BookingInterval(new DateTimeImmutable('2030-01-01T10:00:00+01:00'), new DateTimeImmutable('2030-01-01T09:00:00Z'));
    }

    public function test_cancellation_is_terminal_and_preserves_original_snapshot(): void
    {
        $start = new DateTimeImmutable('2030-01-01T09:00:00Z');
        $slot = new BookingInterval($start, $start->modify('+1 hour'));
        $original = Booking::create(1, 2, 3, null, $slot);
        $cancelled = $original->cancel();
        self::assertSame(BookingStatus::Active, $original->status);
        self::assertSame(BookingStatus::Cancelled, $cancelled->status);
        $this->expectException(DomainException::class);
        $cancelled->cancel();
    }
}
