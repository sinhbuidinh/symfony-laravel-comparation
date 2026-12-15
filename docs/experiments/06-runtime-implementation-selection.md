# Experiment 06 — Runtime Implementation Selection

## Question
How easily can an implementation be selected by tenant/configuration/runtime context?

## Requirement
- Tenant A uses database availability checker.
- Tenant B uses cached availability checker.
- Feature flag can switch implementation.
- `CreateBooking` contains no implementation-specific branching.

## Symfony
- Named aliases and service locators.
- Tagged services with indexed lookup.
- Compiler-pass-generated registries.
- Safe tenant context propagation.

## Laravel
- Contextual binding where appropriate.
- Tagged services and strategy registry.
- Scoped bindings and tenant-aware resolution.
- Safe tenant context propagation.

## Tests
- Correct implementation per tenant.
- No tenant context leaks across requests/jobs.
- Unknown tenant config fails safely.
- Configuration change does not require use-case edits.
- Long-running worker isolates/resets context.

## Compare
Compile-time configuration vs runtime selection, container scope, testability and operational safety.
