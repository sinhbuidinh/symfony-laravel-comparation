# Pricing and invoices

Both apps use the approved estimate as the price snapshot. Each repair name must be unique. Existing estimates default to one labor unit. For parts, include a line like `{"name":"Belt","kind":"part","quantity":2,"amount_cents":50}`. The amount is the unit price in integer cents. Complete each named line once, regardless of quantity.

1. When the order reaches `WAITING_FOR_PAYMENT`, POST `/api/work-orders/{id}/invoice` with `{"actor_id":7,"promotion":"SAVE5"}`. Omit the promotion for regular pricing.
2. GET `/api/invoices/{invoiceId}` reads only the stored header and item snapshots.
3. POST `/api/invoices/{invoiceId}/void` with `{"actor_id":7,"reason":"Incorrect estimate"}` records who voided the invoice, when and why. Only unpaid issued invoices can be voided. A void is terminal and blocks completion. Each order can have only one invoice, including voids. The existing external payment table remains the payment source.

## Pricing policy

Membership and insurance are maintained in the database through `customers.is_member` and `work_orders.insured`. Both default to false. Standard pricing has no discount. Insurance gives 20%, supersedes membership and rejects promotions. Otherwise members receive 10% first. The optional SAVE5 code takes 5% off the remaining balance for members and nonmembers. Other codes are rejected.

Each discount and the final tax round independently to the nearest cent, with half cents rounded up. Tax applies once to the discounted subtotal. Set the PHP process environment variable `INVOICE_TAX_BPS` to 0 through 10000 basis points. The default is 1000 (10%). For example, on 200 cents a member using SAVE5 saves 20 then 9 cents, pays 17 cents tax and owes 188 cents.
