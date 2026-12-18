# Inventory CSV

Use an admin or manager bearer token. The two services have separate databases. Rebuild existing Docker app images with `docker compose up -d --build symfony laravel` to apply the 64 MiB upload limit and run migrations.

Send a UTF-8 `.csv` file with one record per line (up to 8192 bytes including the newline). The optional fourth column accepts true, false, 1 or 0 and defaults to true. Quote commas and escape quotes by doubling them.

```csv
sku,name,unit,active
belt-001,"Belt, fan",piece,true
filter-002,Oil filter,piece,false
```

Use Bash with `TOKEN` set. For Laravel use port 8081 and service `laravel`.

```bash
api=http://localhost:8080/api
auth="Authorization: Bearer $TOKEN"
id=$(curl -fsS -H "$auth" -F file=@parts.csv "$api/import-batches" | jq -er .id)
docker compose exec -T symfony php /scripts/import.php "$id"
curl -fsS -H "$auth" "$api/import-batches/$id"
curl -fsS -H "$auth" "$api/inventory.csv" -o inventory.csv
```

Upload validates the header and stages rows in PostgreSQL. Run the worker explicitly. Restart it with the same ID after an interruption. It reports elapsed seconds, throughput, PHP peak memory, query count and transient retries for that run. HTTP clients can instead call `POST /api/import-batches/{id}/resume` repeatedly until status is `completed`. Each call commits up to 500 records. Progress includes total, processed, successful and failed counts.

The batch starts as `pending`. A worker changes it to `processing`. A normal HTTP pause between chunks keeps that status. A worker exception marks the batch `interrupted` after rollback. If the process dies abruptly, the next progress check detects the lost PostgreSQL session lock and records `interrupted`. This requires a dedicated database session for the duration of the worker.

`last_processed_row` is zero before the first commit. It tracks the last committed data row, including rows with validation errors. For example, if it is 500, rerunning the worker or calling resume on the same batch starts at row 501. No re-upload or client-supplied offset is needed. A `completed` batch can still have failed rows.

SKUs are trimmed and uppercased. The first valid occurrence wins. Existing parts are skipped and new parts start with zero stock. Inspect individual failures with a parameterized query against the appropriate database.

```sql
SELECT row_number, sku, error_payload FROM import_rows
WHERE batch_id = $1 AND status = 'failed' ORDER BY row_number;
```

Row numbers start at 1 after the header. Imported SKUs are limited to 512 bytes. The streamed report includes inactive parts and adds quantity, reserved and available stock. Text beginning with a spreadsheet formula marker is prefixed with an apostrophe.

Run the larger integration test with `docker compose exec -T -e CSV_LARGE=1 symfony vendor/bin/phpunit tests/InventoryCsvTest.php` or substitute `laravel`. It creates 100,000 parts temporarily. Use an isolated development database.
