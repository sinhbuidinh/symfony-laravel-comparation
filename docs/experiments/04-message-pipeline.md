# Experiment 04 — Message Pipeline Customization

## Question
How can behavior be injected around messages without duplicating code in handlers?

## Requirement
Implement correlation ID, structured logging, metrics/timing, tenant context placeholder, idempotency check and retry classification.

## Symfony
- Implement Messenger middleware.
- Define middleware order.
- Add transport-specific behavior where needed.
- Test sync and async buses.

## Laravel
- Implement job middleware.
- Add dispatch/worker hooks where needed.
- Propagate correlation context.
- Test queue and synchronous execution.

## Tests
- Correlation ID survives dispatch/consume.
- Middleware order deterministic.
- Retryable/non-retryable exceptions distinguished.
- Idempotency prevents duplicate side effects.
- Context cleared between jobs in long-running worker.
- Middleware failure does not corrupt processing silently.

## Compare
Pipeline composition, global vs per-job configuration, worker lifecycle and observability integration.
