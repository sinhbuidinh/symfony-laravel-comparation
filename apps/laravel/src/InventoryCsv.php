<?php

namespace App;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDO;
use Throwable;

final class InventoryCsv
{
    private const CHUNK = 500;

    private const PROGRESS = 'id, file_name, status, total_rows, processed_rows, last_processed_row, failed_rows, processed_rows - failed_rows AS success_rows';

    private PDO $db;

    public private(set) int $queries = 0;

    public private(set) int $retries = 0;

    public function __construct()
    {
        $this->db = DB::connection()->getPdo();
    }

    private function query(string $sql, array $params): \PDOStatement
    {
        $this->queries++;
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement;
    }

    private function transaction(callable $work): ?array
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function upload(string $path, string $name): array
    {
        $file = fopen($path, 'rb');
        $header = preg_replace('/^\xEF\xBB\xBF/', '', fgets($file, 8194) ?: '');
        $columns = str_getcsv(rtrim($header, "\r\n"), ',', '"', '');
        if ($columns !== ['sku', 'name', 'unit'] && $columns !== ['sku', 'name', 'unit', 'active']) {
            throw new InvalidArgumentException('Expected sku,name,unit with optional active.');
        }

        return $this->transaction(function () use ($file, $columns, $name) {
            $id = $this->query('INSERT INTO import_batches(file_name,status) VALUES (?,?) RETURNING id',
                [$name, ImportBatchStatus::Pending->value])->fetchColumn();
            $total = 0;
            $rows = [];
            while (($line = fgets($file, 8194)) !== false) {
                if (strlen($line) > 8192) {
                    throw new InvalidArgumentException('CSV record exceeds 8192 bytes.');
                }
                $rows[] = $this->parse($line, ++$total, count($columns));
                if (count($rows) === self::CHUNK) {
                    $this->stage($id, $rows);
                    $rows = [];
                }
            }
            if (! $total) {
                throw new InvalidArgumentException('No data rows.');
            }
            if ($rows) {
                $this->stage($id, $rows);
            }

            return $this->query('UPDATE import_batches SET total_rows=? WHERE id=? RETURNING '.self::PROGRESS, [$total, $id])->fetch(PDO::FETCH_ASSOC);
        });
    }

    private function parse(string $line, int $number, int $width): array
    {
        $row = ['row_number' => $number, 'source_hash' => hash('sha256', $line)];
        $line = rtrim($line, "\r\n");
        if (! preg_match('/^(?:"(?:[^"]++|"")*"|[^",]*)(?:,(?:"(?:[^"]++|"")*"|[^",]*))*$/uD', $line) || str_contains($line, "\0")) {
            return $row + ['error' => 'malformed_csv'];
        }
        $fields = $line === '' ? [] : array_map('trim', str_getcsv($line, ',', '"', ''));
        if (count($fields) !== $width || in_array('', $fields, true) || strlen($fields[0]) > 512) {
            return $row + ['error' => 'invalid_fields'];
        }
        $active = strtolower($fields[3] ?? 'true');
        if (! in_array($active, ['true', 'false', '1', '0'], true)) {
            return $row + ['error' => 'invalid_active'];
        }

        return $row + ['sku' => $fields[0], 'name' => $fields[1], 'unit' => $fields[2], 'active' => in_array($active, ['true', '1'], true)];
    }

    private function stage(int $id, array $rows): void
    {
        $this->query('INSERT INTO import_rows(batch_id,row_number,source_hash,sku,name,unit,active,error_payload,status)
            SELECT ?,row_number,source_hash,upper(sku),name,unit,active,error,?
            FROM jsonb_to_recordset(CAST(? AS jsonb)) AS r(row_number int,source_hash text,sku text,name text,unit text,active boolean,error text)',
            [$id, ImportRowStatus::Pending->value, json_encode($rows, JSON_THROW_ON_ERROR)]);
    }

    public function progress(int $id): ?array
    {
        // A disconnected worker loses its session lock even when PHP cannot run cleanup.
        $this->query('UPDATE import_batches SET status=?, worker_active=false
            WHERE id=? AND worker_active AND status=? AND pg_try_advisory_xact_lock(-id)',
            [ImportBatchStatus::Interrupted->value, $id, ImportBatchStatus::Processing->value]);

        return $this->query('SELECT '.self::PROGRESS.' FROM import_batches WHERE id=?', [$id])->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function processChunk(int $id, bool $untilComplete = false): ?array
    {
        if ($id < 1) {
            return null;
        }
        // Keep ownership across chunk commits. Negative keys are reserved for imports.
        $this->query('SELECT pg_advisory_lock(?)', [-$id]);
        try {
            $this->query('UPDATE import_batches SET worker_active=true, status=? WHERE id=? AND status <> ?',
                [ImportBatchStatus::Processing->value, $id, ImportBatchStatus::Completed->value]);
            do {
                try {
                    $batch = $this->commitChunk($id, $untilComplete);
                } catch (\PDOException $e) {
                    if (! $untilComplete || ! in_array($e->getCode(), ['40001', '40P01'], true) || $this->retries >= 3) {
                        throw $e;
                    }
                    usleep(100000 * ++$this->retries);

                    continue;
                }
                if (! $untilComplete || ! $batch || $batch['status'] === ImportBatchStatus::Completed->value) {
                    return $batch;
                }
            } while (true);
        } catch (Throwable $e) {
            $this->query('UPDATE import_batches SET status=?, worker_active=false WHERE id=? AND worker_active AND status=?',
                [ImportBatchStatus::Interrupted->value, $id, ImportBatchStatus::Processing->value]);
            throw $e;
        } finally {
            $this->query('SELECT pg_advisory_unlock(?)', [-$id]);
        }
    }

    private function commitChunk(int $id, bool $untilComplete): ?array
    {
        return $this->transaction(function () use ($id, $untilComplete) {
            $batch = $this->query('SELECT '.self::PROGRESS.' FROM import_batches WHERE id=? FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC);
            if (! $batch || $batch['status'] === ImportBatchStatus::Completed->value) {
                return $batch ?: null;
            }

            // The batch lock serializes workers. Commit parts, balances, results and cursor together.
            $end = min($batch['total_rows'], $batch['last_processed_row'] + self::CHUNK);
            $failed = $this->query(<<<'SQL'
                WITH chunk AS MATERIALIZED (
                    SELECT r.*, CASE
                        WHEN error_payload IS NOT NULL THEN error_payload
                        WHEN EXISTS (SELECT 1 FROM import_rows prev WHERE prev.batch_id=r.batch_id
                            AND prev.sku=r.sku AND prev.row_number<r.row_number) THEN 'duplicate_file'
                        WHEN (SELECT true FROM spare_parts p WHERE upper(btrim(p.sku))=r.sku LIMIT 1) THEN 'duplicate_database'
                    END AS error
                    FROM import_rows r WHERE batch_id=? AND row_number>? AND row_number<=?
                ), parts AS (
                    INSERT INTO spare_parts(sku,name,unit,active)
                    SELECT sku,name,unit,active FROM chunk WHERE error IS NULL ORDER BY sku
                    ON CONFLICT DO NOTHING RETURNING id,sku
                ), balances AS (
                    INSERT INTO inventory_balances(spare_part_id) SELECT id FROM parts
                ), results AS (
                    UPDATE import_rows r SET
                        status=CASE WHEN p.id IS NULL THEN ? ELSE ? END,
                        error_payload=CASE WHEN p.id IS NULL THEN coalesce(c.error,'duplicate_database') END
                    FROM chunk c LEFT JOIN parts p ON p.sku=c.sku AND c.error IS NULL
                    WHERE r.batch_id=c.batch_id AND r.row_number=c.row_number
                    RETURNING r.status
                )
                SELECT count(*) FROM results WHERE status=?
                SQL, [
                $id, $batch['last_processed_row'], $end,
                ImportRowStatus::Failed->value, ImportRowStatus::Success->value, ImportRowStatus::Failed->value,
            ])->fetchColumn();

            $complete = $end === $batch['total_rows'];
            $status = $complete ? ImportBatchStatus::Completed : ImportBatchStatus::Processing;

            return $this->query('UPDATE import_batches SET processed_rows=?, failed_rows=failed_rows+?, status=?, worker_active=? WHERE id=? RETURNING '.self::PROGRESS,
                [$end, $failed, $status->value, $untilComplete && ! $complete ? 'true' : 'false', $id])->fetch(PDO::FETCH_ASSOC);
        });
    }

    public function export($output): void
    {
        fputcsv($output, ['sku', 'name', 'unit', 'active', 'quantity', 'reserved', 'available'], ',', '"', '');
        $last = 0;
        do {
            $rows = $this->query('SELECT p.id,p.sku,p.name,p.unit,p.active,b.quantity,b.reserved,b.quantity-b.reserved AS available
                FROM spare_parts p JOIN inventory_balances b ON b.spare_part_id=p.id
                WHERE p.id>? ORDER BY p.id LIMIT '.self::CHUNK, [$last])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $last = array_shift($row);
                $row['active'] = $row['active'] ? 'true' : 'false';
                foreach (['sku', 'name', 'unit'] as $field) {
                    if (preg_match('/^\s*[=+@-]/', $row[$field])) {
                        $row[$field] = "'".$row[$field];
                    }
                }
                fputcsv($output, $row, ',', '"', '');
            }
        } while (count($rows) === self::CHUNK);
    }
}
