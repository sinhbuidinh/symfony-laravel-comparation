<?php

namespace App\Workshop\Application;

use App\Workshop\Domain\ProfileRules;

final class ProfileCommands
{
    public function __construct(private WorkshopRepositoryInterface $repository) {}

    public function createCustomer(array $input): array
    {
        return $this->repository->createCustomer(ProfileRules::customer($input, false));
    }

    public function updateCustomer(int $id, array $input): ?array
    {
        return $this->repository->updateCustomer($id, ProfileRules::customer($input, true));
    }

    public function addVehicle(int $owner, array $input): ?array
    {
        return $this->repository->addVehicle($owner, ProfileRules::vehicle($input, false));
    }

    public function updateVehicle(int $id, array $input): ?array
    {
        return $this->repository->updateVehicle($id, ProfileRules::vehicle($input, true));
    }
}
