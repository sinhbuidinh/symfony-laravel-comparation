<?php

namespace App\WorkOrder\Application;

use App\WorkOrder\Domain\Enum\WorkOrderStatus;

interface WorkOrderStore
{
    public function transaction(callable $action): array;

    public function get(int $id, bool $lock = false): array;

    public function history(int $id): array;

    public function search(?int $mechanic, ?int $vehicle, ?WorkOrderStatus $status, int $page, int $size): array;

    public function create(int $vehicle, ?int $booking, int $actor): array;

    public function activeMechanic(?int $id): void;

    public function assign(int $id, int $mechanic, int $actor): array;

    public function requirePayment(int $id): void;

    public function save(int $id, array $next): array;

    public function record(array $order, ?string $old, int $actor, ?string $reason): void;
}
