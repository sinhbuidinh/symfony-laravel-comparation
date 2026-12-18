# Requirement 08 — Batch Import & Export

Inventory owns CSV batches, row outcomes and inventory reports. See the [Week 6 mapping and acceptance examples](../implementation/week-06-security-import-export.md).

## Mục tiêu

Import spare parts từ CSV theo chunk, lưu kết quả từng dòng, hỗ trợ resume; export inventory report theo streaming.

## Import behavior

- Validate file and headers.
- Parse bounded chunks.
- Normalize SKU.
- Detect duplicates within file and database.
- Persist row-level results.
- Resume safely after worker interruption.
- Do not re-import successful rows.
- Report total/success/failed counts.

## Functions

- `UploadImportFile`
- `ValidateImportHeaders`
- `ParseCsvChunk`
- `ValidateSparePartRow`
- `DetectDuplicateSku`
- `ImportSparePartChunk`
- `RecordImportRowResult`
- `ResumeImportBatch`
- `GetImportProgress`
- `ExportInventoryCsv`

## Test scenarios

- Invalid header.
- Empty file.
- Malformed row.
- Duplicate SKU within file.
- SKU already exists in database.
- 100,000-row file.
- Worker crashes after a chunk.
- Resume does not re-import successful rows.
- Partial failures are accurately reported.
- Export streams without unbounded memory.

## Measurements

- Total processing time.
- Rows per second.
- Peak memory.
- Query count.
- Failed rows.
- Retry count.
