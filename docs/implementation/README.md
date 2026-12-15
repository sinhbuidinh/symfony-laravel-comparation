# Weekly Implementation Roadmap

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

## Definition of done for each week

- Both applications implement the same business behavior.
- Acceptance tests pass in both applications.
- Database and API behavior remain equivalent.
- Framework-native choices are documented.
- Comparison file is completed with evidence.
- Feature branch is merged only after review.
