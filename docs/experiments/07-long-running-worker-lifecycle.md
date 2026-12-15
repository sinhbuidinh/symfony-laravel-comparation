# Experiment 07 — Framework Lifecycle & Long-Running Workers

## Question
What assumptions break when code runs in a long-lived worker instead of a fresh request?

## Requirement
Run workers for an extended period across multiple customers/tenants.

## Tests
- Mutable service state does not leak between jobs.
- User/tenant context is reset.
- Memory monitored over many jobs.
- DB connections recover after transient failure.
- Worker restarts gracefully.
- Configuration reload behavior is documented.

## Compare
- Symfony Messenger worker lifecycle and reset behavior.
- Laravel queue worker lifecycle and scoped services.
- Shared service defaults and reset mechanisms.
- Operational commands and restart strategy.

Do not assume a service is recreated for every HTTP request/job. Verify actual lifecycle in the selected runtime.
