# ADR-007 — Organize both applications by business module

- Status — Accepted. Both apps use business modules and [layered Shared classes](../comparisons/00-foundation.md#foundation-migration). Framework wiring and public health checks remain local. Dependency review remains manual.
- Date — 2026-12-18
- Implementation — [Migration plan and completion checklist](../../implementation/architecture-apply.md)

## Why the baseline drifted

The [architecture context](../context.md) describes conceptual layers and allows different layouts. The [CSV requirement](../../requirements/08-import-export.md) specifies functions, outcomes and measurements. A single class can deliver all of them. The original [roadmap](../../implementation/README.md) checked behavioral parity, tests and comparison evidence without asking where rules live or which dependencies cross a boundary. Several weekly plans, including Week 6, were empty.

This left an implementation choice open. In both apps the flat namespace made feature ownership hard to see. In the original Laravel InventoryCsv class, parsing, PDO access, retries and export had different reasons to change. Moving that class into a folder alone would leave those responsibilities coupled. Conversely, Booking already has a repository contract and Pricing already uses strategies. These observations explain what the process allowed. They cannot establish the original authors' intent.

## Decision and alternatives

Use a [feature-first modular monolith](../modules.md) within each independently deployed application. Use lightweight domain modeling, application use cases and selective persistence contracts. Keep business requirements framework-neutral and record design choices alongside acceptance scenarios.

A global Controllers/Services/Repositories layout still scatters one change across the tree. Mandatory four-layer scaffolding for every endpoint adds indirection to simple reads and health probes. Separate services would introduce deployment and distributed transaction concerns outside this comparison.

## Consequences and verification

Each app owns its PHP implementation. Both share module vocabulary, invariants, API behavior and test scenarios. More namespaces and explicit wiring make moves costlier. Migrate incrementally and record exceptions in the feature comparison.

- Symfony — wire ports through service configuration or autowiring, keep controllers, voters and console commands at the boundary.
- Laravel — bind ports in providers, keep controllers, middleware, policies and commands at the boundary.
- Verify dependency direction in review, exercise container resolution and run the [shared test scenarios](../../test-scenarios/README.md) in both apps. Record the baseline and post-change evidence separately.
