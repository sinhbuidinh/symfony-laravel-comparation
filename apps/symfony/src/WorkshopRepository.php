<?php

namespace App;

use PDO;

final class WorkshopRepository
{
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

    private function columns(bool $vehicle): string
    {
        return $vehicle ? 'id, customer_id, plate_number, make, model, year' : 'id, name, email, phone';
    }

    public function find(bool $vehicle, int $id): ?array
    {
        $table = $vehicle ? 'vehicles' : 'customers';

        return $this->rows('SELECT '.$this->columns($vehicle)." FROM $table WHERE id = ?", [$id])[0] ?? null;
    }

    public function page(?int $owner, string $q, int $page, int $size): array
    {
        $source = $owner === null
            ? 'customers WHERE strpos(lower(name),lower(?)) > 0 OR strpos(lower(email),lower(?)) > 0'
            : 'vehicles WHERE customer_id = ?';
        $params = $owner === null ? [$q, $q] : [$owner];
        $total = $this->rows("SELECT count(*) AS total FROM $source", $params)[0]['total'];
        $columns = $this->columns($owner !== null);
        $data = $this->rows("SELECT $columns FROM $source ORDER BY id LIMIT ? OFFSET ?", [...$params, $size, ($page - 1) * $size]);

        return ['data' => $data, 'meta' => ['page' => $page, 'per_page' => $size, 'total' => $total]];
    }

    public function save(bool $vehicle, ?int $id, ?int $owner, array $input): ?array
    {
        // Only validated, canonical column names may enter the SQL.
        $values = ProfileInput::validate($input, $vehicle, $id !== null);
        $table = $vehicle ? 'vehicles' : 'customers';
        if ($owner !== null) {
            $values['customer_id'] = $owner;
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

        return $this->rows($sql.' RETURNING '.$this->columns($vehicle), array_values($values))[0] ?? null;
    }
}
