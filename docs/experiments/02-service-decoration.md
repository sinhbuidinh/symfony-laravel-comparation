# Experiment 02 — Service Decoration & Cross-Cutting Behavior

## Question
Can logging, metrics, caching or fallback be added without modifying the original service?

## Requirement
Decorate `BookingRepositoryInterface` with metrics, logging and optional cache decorators. The use case continues depending only on the interface.

## Symfony
- Use service decoration.
- Test decoration priority/order.
- Inject the inner service.
- Test environment-specific decoration.

## Laravel
- Register decorator through service provider/container extension.
- Preserve access to the inner implementation.
- Test binding order/provider registration.

## Tests
- Metrics on success and failure.
- Exceptions are not swallowed.
- Decorator order is deterministic.
- Decorators can be disabled in tests.
- Consumers require no changes.

## Compare
Native support, registration clarity, ordering, test isolation and framework diagnostics.
