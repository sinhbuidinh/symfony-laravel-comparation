<?php

namespace App\Inventory\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

final class InventoryConnection
{
    private PDO $db;

    public function __construct()
    {
        $this->db = DB::connection()->getPdo();
    }

    public function rows(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    public function transaction(callable $action): array
    {
        $this->db->beginTransaction();
        try {
            $result = $action();
            $this->db->commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
