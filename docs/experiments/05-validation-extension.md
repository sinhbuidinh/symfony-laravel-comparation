# Experiment 05 — Validation Extension & Tenant-Specific Rules

## Question
How can tenant-specific validation be added without spreading tenant conditionals through controllers?

## Requirement
Tenant can configure required vehicle fields, allowed vehicle year range, required customer fields and custom SKU format.

## Symfony
- Custom constraints and validators.
- Constraint composition.
- Validator services and dependency injection.
- Validation groups or custom validation strategy.
- Tenant-aware rule resolution.

## Laravel
- Custom validation rules.
- Rule objects and Form Requests.
- Validator extensions.
- Tenant-aware rule resolution.
- Conditional validation.

## Tests
- Different tenants apply different rules.
- Missing tenant context fails safely.
- Error response shape is equivalent.
- Rules are unit-testable.
- Config changes require no controller edits.
- Tenant A rules never leak to Tenant B.

## Compare
Declarative constraints, composition, service injection, request coupling and tenant context.
