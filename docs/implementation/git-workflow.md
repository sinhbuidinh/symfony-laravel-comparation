# Git Workflow

## Branches

```text
main
feature/00-foundation
feature/01-customer-vehicle
feature/02-booking
feature/03-work-order
feature/04-pricing-invoice
feature/05-inventory
feature/06-notification-outbox
feature/07-security
feature/08-import-export
experiment/01-plugin-discovery
...
experiment/08-audit-component
```

## Commit convention

Keep Symfony and Laravel changes in separate commits inside the same feature branch.

```text
docs: define booking requirements and acceptance criteria
symfony: implement booking domain and use case
symfony: configure dependency injection and repository
symfony: expose booking API and validation
symfony: add booking tests
laravel: implement booking domain and use case
laravel: configure container and repository
laravel: expose booking API and validation
laravel: add booking tests
docs: compare booking implementations
```

## Merge gate

Do not merge until:
- Both implementations pass the same acceptance scenarios.
- API contract tests pass.
- Relevant integration tests pass.
- Comparison document has evidence.
- No secrets or local environment files are committed.

Tag the completed baseline before customization experiments, e.g. `baseline-v1`.
