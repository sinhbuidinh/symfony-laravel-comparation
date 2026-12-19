# Work order workflow

Only the following transitions are allowed. Send the target as `status` with the current `version` and positive `actor_id`. Creation records DRAFT at version 1. Stale writes and invalid edges return 409.

| From | To | Additional input or guard |
|---|---|---|
| DRAFT | INSPECTING | findings |
| INSPECTING | WAITING_FOR_APPROVAL | stored findings and a nonempty estimate of unique repair names with positive integer amount_cents |
| WAITING_FOR_APPROVAL | APPROVED | complete estimate and bearer token registered for actor (403 otherwise) |
| WAITING_FOR_APPROVAL | REJECTED | reason |
| APPROVED | IN_PROGRESS | assigned active mechanic |
| IN_PROGRESS | ON_HOLD | reason |
| ON_HOLD | IN_PROGRESS | resume with active mechanic |
| IN_PROGRESS | WAITING_FOR_PAYMENT | completed_items lists every estimated repair exactly once |
| WAITING_FOR_PAYMENT | COMPLETED | paid invoice reference recorded by billing |
| DRAFT, INSPECTING, WAITING_FOR_APPROVAL, APPROVED | CANCELLED | reason |

One active mechanic can be assigned before starting. Assignment increments version and records the actor separately from transition history. Booking links require an active booking for the same vehicle. Search by vehicle_id and status with page and per_page (default 20, maximum 100).

Until the security and billing modules land, ordinary actor IDs follow the booking API trust model. Approval additionally verifies a SHA-256 digest of a high-entropy token in work_order_approvers. Billing writes work_order_paid_invoices after settlement. Only use the demo credential and manual settlement fixture locally. WorkOrderStarted fires on initial start and WorkOrderCompleted on final payment. History includes creation and is ordered by version.
