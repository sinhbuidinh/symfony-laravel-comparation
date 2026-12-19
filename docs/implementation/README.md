# Weekly Implementation Roadmap

For existing features, follow the [architecture migration checklist](architecture-apply.md) across both applications. Both apps have migrated the business modules, including [stock and ledger](../architecture/comparisons/05-inventory.md), and [Shared and bootstrap](../architecture/comparisons/00-foundation.md#foundation-migration). Keep framework-native experiments separate from the baseline and retain the [CSV performance follow-up](../architecture/comparisons/08-import-export.md).

Thực hiện theo thứ tự. Mỗi tuần phải hoàn thành Symfony và Laravel, chạy cùng acceptance scenarios, rồi ghi comparison trước khi chuyển tuần tiếp theo.

| Week | Focus | Main comparison |
|---|---|---|
| 0 | Repository, Docker, CI, health checks | Bootstrapping, configuration, testing |
| 1 | Customer & Vehicle | Routing, validation, DTO, serialization, ORM |
| 2 | Booking | DI container, repository, lifecycle, transaction, concurrency |
| 3 | Work Order | Domain modeling, Workflow, Events, authorization |
| 4 | Pricing & Inventory | Tagged services, compiler pass, ORM, locking |
| 5 | Notification & Outbox | Messenger vs Queue, middleware, retry, worker lifecycle |
| 6 | Security & Import/Export | Firewall/Voter vs middleware/Policy, Console, streaming |

## Adding a requirement

1. Copy the [requirement template](../requirements/TEMPLATE.md) to the next numbered file. Update the glossary and API contract when they change.
2. Identify the [owning module](../architecture/modules.md). Map entry points, use cases, invariants, dependencies and acceptance IDs before coding. See the [Week 6 example](week-06-security-import-export.md).
3. Add or update the roadmap entry, implementation plan and comparison. Record material trade-offs in an [ADR](../architecture/decisions/README.md).
4. Implement the same scenarios in both apps. Run `sh scripts/test-symfony.sh`, `sh scripts/test-laravel.sh` and `sh scripts/contract-tests.sh` from the repository root with the stack running.

## Definition of done for each week

- Review changed namespaces, module ownership and dependency direction against the plan. Document exceptions.
- Verify framework wiring and trace acceptance IDs to tests and results in both apps. Include real PostgreSQL checks for transaction or concurrency changes.

- Both applications implement the same business behavior.
- Acceptance tests pass in both applications.
- Database and API behavior remain equivalent.
- Framework-native choices are documented.
- Comparison file is completed with evidence.
- Feature branch is merged only after review.
