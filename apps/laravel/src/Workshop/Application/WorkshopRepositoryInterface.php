<?php

namespace App\Workshop\Application;

interface WorkshopRepositoryInterface
{
    public function customer(int $id): ?array;

    public function vehicle(int $id): ?array;

    public function search(string $q, int $page, int $size): array;

    public function vehicles(int $owner, int $page, int $size): array;

    public function createCustomer(array $values): array;

    public function updateCustomer(int $id, array $values): ?array;

    public function addVehicle(int $owner, array $values): ?array;

    public function updateVehicle(int $id, array $values): ?array;
}
