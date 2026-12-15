# Shared Test Scenarios

Run equivalent scenarios against both applications. Use PostgreSQL for transaction/concurrency tests; SQLite is not an adequate substitute for those behaviors.

## Test layers

- Domain unit tests: business invariants without framework/database.
- Application tests: use case orchestration with controlled ports/adapters.
- Infrastructure integration tests: ORM, database, Redis, RabbitMQ.
- API contract tests: same request/response expectations.
- Concurrency tests: multiple real database connections/processes.
- Operational tests: worker retries, restart, memory, import resume.

## Required cross-cutting scenarios

- Validation errors have equivalent response shape.
- Not-found and conflict semantics are consistent.
- Transaction rollback leaves no partial state.
- Idempotency prevents duplicate side effects.
- Concurrent requests preserve invariants.
- Long-running workers do not leak request/job state.
- Logs include correlation IDs without leaking secrets.
