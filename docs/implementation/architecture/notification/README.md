# Notification migration plan

**Planned · Step 8 of 9.** Follow [Identity](../identity/README.md) in the [migration order](../../architecture-apply.md#4-migrate-the-remaining-business-capabilities). Begin with phase 1 when this step is reached.

NotificationWorker combines reminder scheduling, claiming, publication, consumption and recovery. [notifications.php](../../../../scripts/notifications.php) parses commands and contacts the email provider. Use an isolated database and a controlled provider double for tests. Preserve at-least-once delivery and stable idempotency keys.

## Instructions for contributors and AI agents

1. Read the [requirements](../../../requirements/06-notification.md), [module rules](../../../architecture/modules.md) and [comparison](../../../architecture/comparisons/06-notification.md). Check the working tree and existing evidence before editing.
2. Resume at the first unchecked phase. Finish both frameworks before advancing. If one is complete, verify its evidence and work on the other. Keep PHP implementations separate.
3. **Before lint, tests or framework commands**, complete the [wiring checklist](../../architecture-apply.md#before-running-checks) in both apps. Update namespaces, controllers, imports, tests, fixtures, providers, routes, service registrations and CLI callers together. Refresh affected Symfony caches after the move. Preserve public contracts, permissions, database guarantees and framework versions. Record discrepancies with requirements separately.
4. Record focused checks for each changed behavior in both apps. Run the full scripts once at feature completion. On failure, isolate the change and leave the phase open with a reproducible next action.

## Execution order

- [ ] **1. Trace each EventType from producer to handler.** Record payload shape, ordering, deduplication key and transaction owner. Review AuditAction with Identity and keep audit records distinct from delivery events.
- [ ] **2. Move NotificationCommand to console presentation.** Preserve publish, consume, work, reminders, failed and retry UUID, including UTC handling, environment settings, output and exit codes.
- [ ] **3. Separate outbox recording from publication.** Keep producer writes on the original business transaction. Preserve PostgreSQL SKIP LOCKED claims, 60-second leases and ownership checks on completion.
- [ ] **4. Extract consumption and provider delivery.** Keep the same message identity through duplicate publication, redelivery and timeouts. Preserve five attempts and exponential backoff starting at five seconds.
- [ ] **5. Extract reminder scheduling, failed-message inspection and replay.** Preserve the 24-hour window and cancellation handling. Exercise all commands against controlled fixtures in both containers.
- [ ] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [ ] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Shared and bootstrap](../shared/README.md).

## Proposed code ownership

Review the current [Laravel](../../../../apps/laravel/src/) and [Symfony](../../../../apps/symfony/src/) sources. Use `src/Notification/` in each application. The names below are proposals. Keep simple operations small and introduce contracts only where callers need isolation.

| Location | Responsibility |
|---|---|
| Application | RecordOutboxMessage, PublishOutboxMessage, ConsumeNotificationMessage, ScheduleReminders and retry operations coordinate delivery. |
| Infrastructure/Persistence | Outbox storage manages claims, lease recovery, retry timestamps and failed-message records. |
| Infrastructure/Delivery | Publication and email adapters handle transport errors and preserve idempotency keys. |
| Presentation/Console | NotificationCommand and the shared CLI select operations and format results. |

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
