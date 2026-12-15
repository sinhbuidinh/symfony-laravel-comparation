# Database Baseline

## Core tables

| Table | Purpose | Key fields / constraints |
|---|---|---|
| customers | Customer profile | id, name, email, phone, created_at |
| vehicles | Customer vehicles | customer_id FK, plate_number normalized/unique |
| services | Service catalogue | code unique, name, active, base_price |
| mechanics | Mechanic profile | name, active |
| bookings | Appointment | customer_id, vehicle_id, service_id, mechanic_id, starts_at, ends_at, status |
| booking_histories | Booking changes | booking_id, old_status, new_status, actor_id, reason |
| work_orders | Repair job | booking_id nullable, vehicle_id, status, version |
| work_order_items | Labor/service lines | work_order_id, service_id, quantity, unit_price |
| spare_parts | Inventory catalogue | sku unique, name, unit, active |
| inventory_balances | Current stock | spare_part_id unique, quantity, version |
| inventory_transactions | Stock ledger | spare_part_id, work_order_id, type, quantity_delta, idempotency_key unique |
| invoices | Invoice header | work_order_id unique where applicable, subtotal, discount, tax, total, status |
| invoice_items | Invoice lines | invoice_id, description, quantity, unit_price, line_total |
| outbox_messages | Transactional outbox | event_id unique, event_type, payload, occurred_at, published_at, attempts |
| import_batches | Import job | file_name, status, total_rows, processed_rows, failed_rows |
| import_rows | Row result | batch_id, row_number, status, error_payload, source_hash |

## Rules

- Use foreign keys for relational integrity.
- Use NOT NULL, UNIQUE and CHECK constraints for stable invariants.
- Store timestamps in UTC.
- Use numeric/decimal for money.
- Normalize plate and SKU before uniqueness checks.
- Add indexes from query patterns, not by guesswork.
- Keep two app databases isolated during comparison but schema semantics equivalent.
- Use framework-specific migration syntax; do not force a shared migration abstraction.
