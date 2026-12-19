<?php

namespace App\WorkOrder\Application;

use App\Shared\Application\Pagination;
use App\Shared\Domain\Input;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use DomainException;
use InvalidArgumentException;

final readonly class WorkOrderQuery
{
    public function __construct(private WorkOrderStore $store) {}

    public function detail(int $id, ?int $mechanic): array
    {
        $order = $this->store->get($id);
        if ($mechanic !== null && $order['mechanic_id'] !== $mechanic) {
            throw new DomainException('Forbidden.', 403);
        }

        return $order;
    }

    public function history(int $id, ?int $mechanic): array
    {
        $this->detail($id, $mechanic);

        return $this->store->history($id);
    }

    public function search(array $filters, ?int $mechanic): array
    {
        $page = Input::number($filters['page'] ?? 1, Pagination::MAX_PAGE);
        $size = Input::number($filters['per_page'] ?? Pagination::DEFAULT_SIZE, Pagination::MAX_SIZE);
        $vehicle = isset($filters['vehicle_id']) ? Input::number($filters['vehicle_id']) : null;
        $status = null;
        if (isset($filters['status'])) {
            $status = is_string($filters['status']) ? WorkOrderStatus::tryFrom($filters['status']) : null;
            if (! $status) {
                throw new InvalidArgumentException('Unknown status.');
            }
        }

        return [
            'data' => $this->store->search($mechanic, $vehicle, $status, $page, $size),
            'page' => $page, 'per_page' => $size,
        ];
    }
}
