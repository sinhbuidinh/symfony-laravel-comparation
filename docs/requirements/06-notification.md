# Requirement 06 — Notifications, Queue & Transactional Outbox

## Mục tiêu

Gửi thông báo bất đồng bộ; HTTP request không chờ email provider. Đảm bảo committed business changes không mất event khi broker tạm thời unavailable.

## Notification triggers

- Booking created/cancelled.
- Work order awaiting approval.
- Work order completed.
- Payment recorded.

## Functions

- `DispatchNotification`
- `SendBookingConfirmation`
- `SendBookingCancellation`
- `SendApprovalRequest`
- `SendInvoiceEmail`
- `SendAppointmentReminder`
- `ConsumeNotificationMessage`
- `RetryFailedMessage`
- `InspectFailedMessages`

## Outbox functions

- `RecordOutboxMessage`
- `FindUnpublishedOutboxMessages`
- `PublishOutboxMessage`
- `MarkOutboxMessagePublished`
- `RetryOutboxPublication`

## Delivery guarantees

- Assume at-least-once delivery.
- Consumers must be idempotent.
- Bounded retries with backoff.
- Failed messages must be observable and safely replayable.
- Define event ordering per aggregate where required.
- Outbox publisher must safely claim rows when multiple publishers run.
- Duplicate publish is possible if publisher crashes after broker publish but before marking row; consumer idempotency handles it.

## Failure tests

1. Worker fails before sending.
2. Provider times out after accepting request.
3. Duplicate message delivery.
4. Worker crashes mid-processing.
5. Retries exhausted.
6. Outbox committed while publisher is unavailable.
7. Publish succeeds but publisher crashes before marking published.
8. Business transaction rolls back.
9. Events arrive out of order.
10. Poison message does not block unrelated work indefinitely.
