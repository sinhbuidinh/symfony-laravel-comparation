# Requirement 03 — Work Order Workflow

## Mục tiêu

Theo dõi vòng đời sửa chữa của một vehicle. Chỉ transition hợp lệ mới được thực hiện; mỗi transition phải lưu history.

## State model baseline

```text
DRAFT
  -> INSPECTING
  -> WAITING_FOR_APPROVAL
  -> APPROVED
  -> IN_PROGRESS
  -> WAITING_FOR_PAYMENT
  -> COMPLETED

Exception states: REJECTED, CANCELLED, ON_HOLD
```

Đây là luồng baseline; phải định nghĩa chính xác transition matrix trước khi code. Không tự suy diễn transition ngược.

## API

| Method | Endpoint | Behavior |
|---|---|---|
| POST | `/api/work-orders` | Create work order |
| GET | `/api/work-orders/{id}` | Work order detail |
| GET | `/api/work-orders` | Search work orders |
| POST | `/api/work-orders/{id}/transitions` | Execute transition |
| GET | `/api/work-orders/{id}/history` | Transition history |
| POST | `/api/work-orders/{id}/assignments` | Assign mechanic |

## Functions / use cases

- `CreateWorkOrder`: link vehicle/optional booking; start DRAFT; record creator.
- `InspectWorkOrder`: save inspection findings.
- `RequestApproval`: require inspection completion; transition to WAITING_FOR_APPROVAL.
- `ApproveWorkOrder`: check actor permission and estimate completeness.
- `StartWorkOrder`: require approved state and mechanic assignment.
- `PutWorkOrderOnHold`: require reason; record actor/time.
- `CompleteWorkOrder`: verify repair items; transition to WAITING_FOR_PAYMENT.
- `MarkWorkOrderPaid`: verify invoice paid; transition to COMPLETED.
- `GetWorkOrderHistory`: return ordered transitions with actor metadata.
- `AssignMechanic`: validate mechanic is active and assignment rules.

## Events

- `WorkOrderCreated`
- `WorkOrderSubmittedForApproval`
- `WorkOrderApproved`
- `WorkOrderStarted`
- `WorkOrderCompleted`

External email/notification side effects are deferred to the notification requirement.

## Acceptance tests

- Every allowed transition succeeds.
- Every forbidden transition is rejected.
- Unauthorized actor cannot approve.
- Completed work order cannot be cancelled.
- Every successful transition creates history.
- Failed transition leaves state/history unchanged.
- Concurrent transitions cannot silently overwrite each other.
- Event publication occurs only after commit (or is recorded in outbox).
