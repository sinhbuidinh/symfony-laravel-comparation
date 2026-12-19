<?php

namespace App\Workshop\Infrastructure\Persistence;

use App\Shared\Infrastructure\SqlState;
use App\Workshop\Application\ProfileConflict;
use App\Workshop\Application\WorkshopRepositoryInterface;
use PDO;
use PDOException;

final class WorkshopRepository implements WorkshopRepositoryInterface
{
    private const CUSTOMER = 'id, name, email, phone';

    private const VEHICLE = 'id, customer_id, plate_number, make, model, year';

    private PDO $db;

    public function __construct()
    {
        $this->db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
    }

    private function rows(string $sql, array $bindings): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($bindings);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function customer(int $id): ?array
    {
        return $this->rows('SELECT '.self::CUSTOMER.' FROM customers WHERE id = ?', [$id])[0] ?? null;
    }

    public function vehicle(int $id): ?array
    {
        return $this->rows('SELECT '.self::VEHICLE.' FROM vehicles WHERE id = ?', [$id])[0] ?? null;
    }

    public function search(string $q, int $page, int $size): array
    {
        return $this->page(self::CUSTOMER, 'customers WHERE strpos(lower(name),lower(?)) > 0 OR strpos(lower(email),lower(?)) > 0', [$q, $q], $page, $size);
    }

    public function vehicles(int $owner, int $page, int $size): array
    {
        return $this->page(self::VEHICLE, 'vehicles WHERE customer_id = ?', [$owner], $page, $size);
    }

    public function createCustomer(array $values): array
    {
        return $this->write('customers', self::CUSTOMER, null, $values);
    }

    public function updateCustomer(int $id, array $values): ?array
    {
        return $this->write('customers', self::CUSTOMER, $id, $values);
    }

    public function addVehicle(int $owner, array $values): ?array
    {
        return $this->write('vehicles', self::VEHICLE, null, ['customer_id' => $owner] + $values);
    }

    public function updateVehicle(int $id, array $values): ?array
    {
        return $this->write('vehicles', self::VEHICLE, $id, $values);
    }

    private function page(string $columns, string $source, array $params, int $page, int $size): array
    {
        $total = $this->rows("SELECT count(*) AS total FROM $source", $params)[0]['total'];
        $data = $this->rows("SELECT $columns FROM $source ORDER BY id LIMIT ? OFFSET ?", [...$params, $size, ($page - 1) * $size]);

        return ['data' => $data, 'meta' => ['page' => $page, 'per_page' => $size, 'total' => $total]];
    }

    private function write(string $table, string $columns, ?int $id, array $values): ?array
    {
        // Restrict identifiers even for callers outside HTTP.
        $allowed = explode(', ', $columns);
        $values = array_intersect_key($values, array_flip($allowed));
        unset($values['id']);
        if ($id !== null) {
            unset($values['customer_id']);
        }
        $keys = array_keys($values);
        if ($id === null) {
            $names = implode(', ', $keys);
            $slots = implode(', ', array_fill(0, count($keys), '?'));
            $sql = "INSERT INTO $table ($names) VALUES ($slots)";
        } else {
            $assignments = implode(', ', array_map(fn ($key) => "$key = ?", $keys));
            $sql = "UPDATE $table SET $assignments WHERE id = ?";
            $values['id'] = $id;
        }

        try {
            return $this->rows($sql.' RETURNING '.$columns, array_values($values))[0] ?? null;
        } catch (PDOException $e) {
            return match ($e->getCode()) {
                SqlState::UniqueViolation->value => throw new ProfileConflict($table === 'vehicles' ? 'Plate already registered.' : 'Email already registered.', previous: $e),
                SqlState::ForeignKeyViolation->value => null,
                default => throw $e,
            };
        }
    }
}
