# Requirement 05 — Inventory & Spare Parts

## Mục tiêu

Quản lý spare parts, stock balance, reservation, consumption, returns và inventory ledger.

## Business rules

1. Stock balance không bao giờ âm.
2. Stock change và ledger insert phải atomic.
3. Mỗi stock command có idempotency key.
4. Replay cùng idempotency key không tạo side effect lần hai.
5. Reservation và consumption là hai khái niệm riêng.
6. Release reservation chỉ được thực hiện một lần.
7. Ledger là lịch sử; không sửa/xóa giao dịch đã ghi nhận tùy tiện.

## Functions

- `CreateSparePart`
- `UpdateSparePart`
- `ReceiveStock`
- `ReserveStock`
- `ConsumeReservedStock`
- `ReleaseReservation`
- `ReturnStock`
- `GetStockBalance`
- `GetInventoryLedger`

## Concurrency scenarios

- Two work orders compete for the last unit.
- Duplicate command is replayed.
- Transaction fails after balance update but before ledger insert.
- Release reservation is requested twice.
- Return and consume race for the same reservation.

## Acceptance tests

- No overselling under concurrent requests.
- Idempotent replay does not double-decrement.
- Rollback leaves balance and ledger unchanged.
- Ledger and balance reconcile.
- Reservation release restores availability exactly once.
