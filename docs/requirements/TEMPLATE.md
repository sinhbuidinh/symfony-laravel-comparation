# Requirement NN — <business capability>

Copy to `docs/requirements/NN-feature.md`. Replace prompts and remove irrelevant sections. Use the [module guide](../architecture/modules.md) and [Week 6 example](../implementation/week-06-security-import-export.md). Link a separate feature plan for detailed design.

## Goal and ownership

- Actor, desired outcome, scope and exclusions
- Owning module, collaborating modules and glossary terms
- Related requirements, API contract and implementation plan

## Behavior and invariants

| Use case | Preconditions and permissions | Success and state changes | Failure and unchanged state |
|---|---|---|---|
| <verb + object> | <role, resource scope, current state> | <observable result> | <error, rollback> |

Describe validation, transitions, calculations and edge cases. Distinguish transport errors from business rule violations.

## Contracts and operational constraints

- HTTP, CLI or message inputs, outputs, error codes and compatibility
- Atomic writes, concurrency, duplicate requests, retries and recovery
- Data access scope, sensitive fields, audit and performance targets where relevant

## Implementation mapping

Keep observable behavior above independent of implementation choices. Use one row per use case or link the equivalent table in the plan.

| Entry point | Application use case | Domain rule and owner | Port and infrastructure adapter | Acceptance IDs |
|---|---|---|---|---|
| <HTTP, CLI, queue> | <operation and transaction scope> | <module and invariant> | <query, repository or external I/O> | NN-01 |

Describe cross-module calls, Symfony and Laravel wiring, intentional differences and any [ADR](../architecture/decisions/README.md). Explain simpler layouts where layers are unnecessary.

## Acceptance and evidence

| ID | Given | When | Then | Test layer |
|---|---|---|---|---|
| NN-01 | <starting data and actor> | <action> | <observable result and persisted state> | <shared scenario or focused test> |

Cover success, rejected actions and relevant failure recovery. Link the [test plan](../test-scenarios/README.md) and feature comparison. Specify how to measure performance where applicable. Record actual results after implementation.
