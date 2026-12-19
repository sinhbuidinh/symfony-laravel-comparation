<?php

namespace App\Workshop\Infrastructure\Persistence;

use PDO;

// Use the consumer's connection so FOR SHARE lasts until its transaction ends.
final class ProfileLookup
{
    public static function ownsVehicle(PDO $db, int $customer, int $vehicle): bool
    {
        $statement = $db->prepare('SELECT 1 FROM vehicles WHERE id=? AND customer_id=?');
        $statement->execute([$vehicle, $customer]);

        return (bool) $statement->fetchColumn();
    }

    public static function activeMechanic(PDO $db, int|string $id): bool
    {
        $statement = $db->prepare('SELECT 1 FROM mechanics WHERE id=? AND active FOR SHARE');
        $statement->execute([$id]);

        return (bool) $statement->fetchColumn();
    }
}
