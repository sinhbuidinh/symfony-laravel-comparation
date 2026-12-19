<?php

namespace App\WorkOrder\Application;

use App\Shared\Domain\Input;

final readonly class CreateWorkOrder
{
    public function __construct(private WorkOrderStore $store) {}

    public function execute(object $input, int $actor, ?string $reason): array
    {
        $vehicle = Input::number($input->vehicle_id ?? null);
        $booking = isset($input->booking_id) ? Input::number($input->booking_id) : null;

        return $this->store->transaction(function () use ($vehicle, $booking, $actor, $reason) {
            $order = $this->store->create($vehicle, $booking, $actor);
            $this->store->record($order, null, $actor, $reason);

            return $order;
        });
    }
}
