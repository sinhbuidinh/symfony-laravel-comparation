# Week 6 — Security and Inventory CSV migration plan

Target design for both apps. Preserve [security rules](../requirements/07-security.md), [batch behavior](../requirements/08-import-export.md) and the [CSV API](../api/inventory-csv.md). Follow the [module guide](../architecture/modules.md).

## Implementation mapping

| Entry point | Application use case | Domain rule and owner | Port and infrastructure adapter | Acceptance IDs |
|---|---|---|---|---|
| Staff HTTP endpoints | Authenticate staff and revoke sessions | Identity owns session validity | Account and session persistence | 07-01 |
| Work order HTTP requests | List visible orders | WorkOrder limits mechanic access to assigned orders | Scoped work order query | 07-02 |
| CSV upload | UploadInventory | Inventory owns batch state | CsvReader and batch staging in an upload transaction | 08-01 |
| Import CLI and HTTP resume | ProcessInventoryChunk | Inventory owns SKU normalization, duplicates and row outcomes | ImportBatchRepository with PostgreSQL locking and bulk writes | 08-02, 08-03 |
| Progress endpoint | GetImportProgress | Inventory owns batch counts | Batch projection with recovery of abandoned worker state | 08-03 |
| CSV download | ExportInventory | Inventory defines report fields | Streaming query and CsvWriter | 08-04 |

Keep HTTP authentication and authorization in Symfony security adapters and voters or Laravel middleware and policies. Allow admin and manager CSV access. Keep CLI invocation separate from HTTP authentication. Wire the same Inventory use cases through Symfony services and Laravel providers.

## Migration checks

1. Capture behavior before moving classes. Keep the existing controller and CLI contracts. Separate CSV syntax checks from SKU rules.
2. Keep a single batch owner across chunk commits. Commit parts, row outcomes and checkpoint together per chunk. Release the advisory lock on every exit. Preserve retry limits and differences between single-chunk and continuous processing.
3. Compare both implementations before and after extraction using the same fixtures and real PostgreSQL. Record commands, results and requirement measurements in the [security](../architecture/comparisons/07-security.md) and [CSV](../architecture/comparisons/08-import-export.md) comparisons.

## Selected acceptance scenarios

| ID | Given | When | Then | Test layer |
|---|---|---|---|---|
| 07-01 | A valid session | Staff logs out and reuses the token | Protected access fails | API |
| 07-02 | Orders assigned to two mechanics | One mechanic lists orders | Only their assigned orders appear | API |
| 08-01 | An authorized user and invalid headers | Upload runs | File is rejected without a staged batch | API and database |
| 08-02 | Duplicate normalized SKUs across chunks | Both chunks run | The duplicate fails and the part exists once | Domain and PostgreSQL |
| 08-03 | A worker stops after a commit | Another worker resumes | Committed rows stay unchanged and totals match persisted outcomes | Recovery and PostgreSQL |
| 08-04 | A large inventory | An authorized user downloads CSV | Rows stream with bounded memory | Operational |

Retain the full requirement scenarios, including the 100,000-row import. These IDs illustrate the [requirement template](../requirements/TEMPLATE.md).
