# Experiment 08 — Build a Reusable Audit Component

## Question
How much framework knowledge is required to build a reusable internal component?

## Requirement
Build `AuditTrail` that records actor, action, subject and timestamp; supports sync recording and optional async persistence; is environment-configurable; can be registered in another application/module with minimal setup.

## Symfony
- Package/bundle structure.
- Extension configuration.
- Service registration.
- Autoconfiguration tags.
- Compiler pass if useful.
- Bundle integration tests.

## Laravel
- Package structure.
- Service provider.
- Configuration publishing.
- Container bindings.
- Facade only if justified.
- Package discovery and integration tests.

## Tests
- Component can be installed/registered.
- Defaults work.
- Consumer can replace persistence adapter.
- Component is independent of workshop domain.
- Integration test runs in a minimal host application.

## Compare
Reusable package ergonomics, configuration, boot lifecycle, extension points and framework coupling.
