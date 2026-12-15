# Week 0 — Foundation

## Objective
Both applications boot and run tests in the same local infrastructure.

## Tasks
1. Create monorepo and branch conventions.
2. Add Docker Compose: PHP runtimes, PostgreSQL, Redis, RabbitMQ and optional Mailpit.
3. Create separate database credentials/databases for each app.
4. Create Symfony and Laravel applications; pin dependencies.
5. Add `.env.example`; never commit secrets.
6. Add `GET /health/live` and `GET /health/ready`.
7. Configure formatter/static analysis baseline.
8. Add separate test scripts and CI jobs.

## Functions
- `GET /health/live`: process is running; no dependency checks.
- `GET /health/ready`: verifies required dependencies such as database and Redis.
- `scripts/test-symfony.sh`
- `scripts/test-laravel.sh`
- `scripts/contract-tests.sh`

## Acceptance criteria
- Clean checkout can boot both apps.
- Each app connects to its own database.
- CI runs both suites independently.
- Health endpoints have predictable status codes.
- No secrets are committed.
- Docker services have health checks and persistent volumes where appropriate.

## Comparison notes
Record setup time, generated files, environment handling, dependency injection defaults, test bootstrap and local developer experience.
