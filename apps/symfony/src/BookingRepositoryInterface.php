<?php

namespace App;

interface BookingRepositoryInterface
{
    public function get(string $id): ?Booking;

    public function save(Booking $booking): void;
}
