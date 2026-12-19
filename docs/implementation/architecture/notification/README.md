# Notification migration

**Complete · Step 8 of 9.** See [verification and event mapping](../../../architecture/comparisons/06-notification.md#migration-evidence). Continue with [Shared and bootstrap](../shared/README.md).

[notifications.php](../../../../scripts/notifications.php) boots the selected framework and resolves RunNotifications. Each app owns its implementation. Test against isolated PostgreSQL fixtures with a controlled provider. Delivery is at least once and requires an idempotent provider.

## Execution order

- [x] **1. Trace each EventType from producer to handler.** Record payload shape, ordering, deduplication key and transaction owner. Review AuditAction with Identity and keep audit records distinct from delivery events.
- [x] **2. Move NotificationCommand to console presentation.** Preserve publish, consume, work, reminders, failed and retry UUID, including UTC handling, environment settings, output and exit codes.
- [x] **3. Separate outbox recording from publication.** Keep producer writes on the original business transaction. Preserve PostgreSQL SKIP LOCKED claims, 60-second leases and ownership checks on completion.
- [x] **4. Extract consumption and provider delivery.** Keep the same message identity through duplicate publication, redelivery and timeouts. Preserve five attempts and exponential backoff starting at five seconds.
- [x] **5. Extract reminder scheduling, failed-message inspection and replay.** Preserve the 24-hour window and cancellation handling. Exercise all commands against controlled fixtures in both containers.
- [x] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [x] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Shared and bootstrap](../shared/README.md).

## Code ownership

See [Laravel](../../../../apps/laravel/src/Notification/) and [Symfony](../../../../apps/symfony/src/Notification/).

| Location | Responsibility |
|---|---|
| Domain/Enum | EventType defines the producer contract. Identity owns AuditAction separately. |
| Application | PublishMessage renders email. ConsumeMessage checks reminders and sends stored messages. ProcessMessage coordinates claims, retries and completion through Outbox. |
| Infrastructure/Persistence | PostgresOutbox implements Outbox. Scheduling, inspection and replay each use one SQL statement. Producers record events on their existing transaction. |
| Infrastructure/Delivery | EmailProvider posts JSON with the event UUID as the idempotency key. |
| Presentation/Console | NotificationCommand and RunNotifications select operations, format results and run the polling loop. |

## Acceptance scenarios

Start with [Laravel NotificationTest](../../../../apps/laravel/tests/NotificationTest.php) and [Symfony NotificationTest](../../../../apps/symfony/tests/NotificationTest.php). These scenarios describe verification work. Record actual test names and outcomes in the comparison.

| ID | Exercise | Expected outcome |
|---|---|---|
| 06-01 | Roll back the business write, then commit with publication unavailable | Rollback leaves no event. The committed event remains available for publication. |
| 06-02 | Race two publishers and abandon one lease | Claims remain exclusive while valid. Expired claims can be recovered. |
| 06-03 | Crash after publication but before marking success | Replay is safe and retains the same delivery identity. |
| 06-04 | Simulate provider acceptance followed by timeout and redelivery | The idempotent provider records one logical delivery. |
| 06-05 | Exhaust retries on a poison event and replay it | Backoff is bounded, failure is inspectable and unrelated work continues. |
| 06-06 | Schedule reminders twice, cancel and process delayed events | Duplicates and obsolete reminders follow the existing suppression and ordering rules. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. Complete the [wiring checklist](../../architecture-apply.md#before-running-checks) before verification. Use focused checks during the migration and run the full scripts once at feature completion from the repository root in Bash.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.

In the [comparison](../../../architecture/comparisons/06-notification.md), record the phase, scenario ID, framework, revision, fixture, command or test name and result. Include the last verified phase, blockers and next action for whoever resumes the work.
