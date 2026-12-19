# Symfony vs Laravel — Auto Workshop Management System

Pet project để triển khai cùng business requirements trên Symfony và Laravel, sau đó so sánh cách tổ chức kiến trúc, các extension points, mức độ tùy biến và trade-offs.

## Bắt đầu

Khi thêm requirement, dùng [mẫu yêu cầu](docs/requirements/TEMPLATE.md), xác định [module và trách nhiệm từng lớp](docs/architecture/modules.md), rồi cập nhật [kế hoạch triển khai](docs/implementation/README.md). [ADR-007](docs/architecture/decisions/ADR-007-modular-monolith.md) giải thích vì sao cần bổ sung bước này và phạm vi refactor sau này.

1. Đọc [Implementation roadmap](docs/implementation/README.md).
2. Đọc [Glossary](docs/requirements/00-glossary.md) và [Architecture context](docs/architecture/context.md).
3. Hoàn thành Week 0 trước khi implement feature.
4. Implement từng feature ở cả hai framework, chạy cùng acceptance tests, rồi ghi kết quả vào `docs/architecture/comparisons/`.
5. Chỉ chạy các customization experiments sau khi baseline của cả hai ứng dụng đã hoàn thành.

## Nguyên tắc so sánh

- Cùng business rules, API contract, schema semantics và acceptance tests.
- Cho phép Symfony và Laravel sử dụng native approach riêng.
- Tách **fair architecture comparison** khỏi **framework-native comparison**.
- Không kết luận framework tốt hơn chỉ dựa vào LOC hoặc benchmark đơn lẻ.
- Mọi nhận xét trong comparison phải có evidence: code, test, command hoặc số đo.

## Week 0 quick start

Use Docker Compose v2+ with Linux containers, curl and a POSIX shell (Git Bash on Windows). Run from the repository root.

```sh
sh scripts/init.sh  # once per checkout, generates .env
docker compose up --build --wait
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

## Staff authentication

After migration, create the first administrator separately in each empty staff
database. Run these commands in Bash and substitute your own email address.
The password is read from standard input. Use 12–72 bytes.

```bash
read -rs -p 'Admin password: ' password
printf '%s\n' "$password" | docker compose exec -T symfony php /scripts/create-admin.php admin@example.org
printf '%s\n' "$password" | docker compose exec -T laravel php /scripts/create-admin.php admin@example.org
unset password
```

Health probes and login are public. Send JSON and use the returned token in
`Authorization: Bearer <token>` for all other API requests. Use HTTPS outside
local development. Each app has independent accounts and sessions.

| Method and path | Contract |
|---|---|
| POST /api/auth/login | Send `email` and `password` to receive `token` and `expires_at`. |
| GET /api/auth/me | Returns `id`, `email`, `role` and `mechanic_id`. |
| POST /api/auth/register | Admin only. Send `email`, `password` and `role`. Only MECHANIC accounts require and accept a numeric, active, unique `mechanic_id`. |
| POST /api/auth/logout | Immediately revokes the presented token. Other sessions remain valid. |

Tokens expire after eight hours. Log in again to obtain a new token. Only
SHA-256 token digests are stored. Missing, invalid, expired and revoked tokens
return 401. Insufficient permissions return 403. Registration, login attempts
with valid credential format, and logout are recorded in `security_audit`.
The authenticated staff ID overrides any supplied `actor_id` for bookings,
work orders and invoices. Legacy work order approval tokens no longer grant access.

The [role matrix](docs/requirements/07-security.md) applies to both apps.
Admins and managers can perform all workshop operations. Only admins can
register users. Receptionists can manage customers, vehicles and bookings,
create, view, assign and cancel orders, read inventory, and issue and view
invoices. Mechanics can view assigned orders and their history, inspect them,
submit estimates, start or pause repairs, submit completed items and close
paid orders. Existing workflow and payment checks still apply.

## Notification workers

After migrating, run one worker per app. Review existing unpublished events before
connecting a real provider. The worker processes the backlog including old bookings.
Export `EMAIL_PROVIDER_URL` and optionally `EMAIL_PROVIDER_TOKEN` in the host shell.

```sh
docker compose exec -T -e EMAIL_PROVIDER_URL -e EMAIL_PROVIDER_TOKEN symfony php /scripts/notifications.php work
docker compose exec -T -e EMAIL_PROVIDER_URL -e EMAIL_PROVIDER_TOKEN laravel php /scripts/notifications.php work
```

Run the commands in separate terminals or supervise them for automatic restart.
The endpoint must accept JSON POST with `event_id`, `email`, `subject` and `body`,
return 2xx on acceptance and deduplicate the `Idempotency-Key` header (event UUID)
across retries and manual replays. Use HTTPS for real recipients. The token goes
in the Authorization header as a bearer token.

The worker scans active appointments within 24 hours once a minute. It skips
cancelled, expired and rescheduled reminders at consumption. For one-off runs,
use `reminders`, `publish` or `consume` in place of `work`. Only delivery needs
provider settings. Inspect failures and replay after fixing their cause with
the following commands, substituting the app name and event UUID as needed.

```sh
docker compose exec -T symfony php /scripts/notifications.php failed
docker compose exec -T symfony php /scripts/notifications.php retry EVENT_UUID
```

See [ordering, retries and queue storage](docs/architecture/comparisons/06-notification.md).

## Try the API with Postman or cURL

Follow the [Laravel guide](docs/laravel/README.md) or [Symfony guide](docs/symfony/README.md).
Each includes a Postman collection, demo catalogue setup and a cURL walkthrough
from customer registration to booking cancellation.

## Database migrations

The app containers apply pending migrations at startup. Rebuild with
`docker compose up -d --build --wait` when upgrading from the old SQL runner.
If an existing Symfony cache predates Console, rename the generated
`apps/symfony/var/cache/prod` and `test` directories before rebuilding.

Run these commands from the repository root to apply changes and check history.

```sh
docker compose exec symfony php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec symfony php bin/console doctrine:migrations:status
docker compose exec laravel php artisan migrate --force
docker compose exec laravel php artisan migrate:status
```

Generate new migrations with `docker compose exec symfony php bin/console doctrine:migrations:generate`
or `docker compose exec laravel php artisan make:migration add_example_to_customers_table`.
Edit the generated files in `apps/symfony/migrations` and `apps/laravel/database/migrations`.

The baseline assumes any existing customer and vehicle tables match the original
SQL schema. It adopts them without rewriting rows. **Rolling back the baseline
drops both tables and their data**, including adopted tables. Use a disposable
database for rollback tests.

Symfony listens on [8080](http://127.0.0.1:8080/health/ready) and Laravel on [8081](http://127.0.0.1:8081/health/ready). Both expose `GET /health/live` (200) and `GET /health/ready` (200 when PostgreSQL and Redis respond, otherwise 503). RabbitMQ is provisioned for later messaging work.

Use `docker compose logs symfony laravel` to inspect startup. Run `docker compose exec symfony composer format` or substitute `laravel` to apply Pint. After Symfony configuration changes, clear the compiled container with `docker compose exec symfony php -r 'require "vendor/autoload.php"; (new Symfony\Component\Filesystem\Filesystem())->remove("var/cache/prod");'`.

Stop with `docker compose down`. Keep the ignored `.env` with the persistent volumes. PostgreSQL and RabbitMQ initialize credentials on first boot. The blank `.env.example` lists required variables for manual setup.

See the [foundation comparison](docs/architecture/comparisons/00-foundation.md) and [branch conventions](docs/implementation/git-workflow.md).

See [one operation in Laravel and Symfony](docs/comparisons/README.md) for side-by-side implementation examples across all eight business domains.

## Local code coverage

Run these commands from the repository root. The first command picks up the shared scripts mount for existing containers.

```sh
docker compose up -d --wait laravel symfony
docker compose exec laravel composer coverage
docker compose exec symfony composer coverage
```

Each command runs PHPUnit, prints line coverage and fails below 80%. The Clover report is stored at `/tmp/coverage.xml` inside each app container.

## GitHub merge checks

[Foundation](.github/workflows/foundation.yml) runs on pushes, pull requests and merge queue events. Separate Symfony and Laravel jobs validate Composer, lint PHP syntax, check Pint formatting, run PHPStan level 5 and run PHPUnit. Empty suites, risky tests and PHPUnit warnings fail the check. The HTTP contract job also checks behavior during Redis and PostgreSQL outages.

Each app needs at least **80% line coverage** across its own `src/` directory, including untested files. PCOV measures code executed in the PHPUnit processes. Requests to a separate HTTP server do not contribute. See the job logs for percentages and the workflow artifacts for Clover XML reports. Change the threshold in [scripts/check-coverage.php](scripts/check-coverage.php).

To reproduce the app checks locally, rebuild with `docker compose up -d --build --wait` and run `sh scripts/test-symfony.sh` and `sh scripts/test-laravel.sh`. Run `sh scripts/contract-tests.sh` for the healthy HTTP checks. The workflow runs outage checks on its own isolated stack.

### Require checks before merging

After the first successful GitHub Actions run, create an active branch ruleset under **Settings → Rules → Rulesets** targeting the default branch (`master` in this checkout). Enable **Require a pull request before merging** and **Require status checks to pass**. Add **PHP merge gate** from GitHub Actions, require the branch to be up to date, and save. The gate requires both application jobs and the contract job to succeed. Without a [required status check](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-protected-branches/about-protected-branches), a failed workflow alone may still allow merging.

## Editor setup

Docker keeps dependencies in Linux volumes for fast PHP file access on Windows. After startup, run `sh scripts/sync-vendor.sh` in Git Bash to copy both dependency trees into the ignored local vendor folders for indexing. Repeat after Composer changes, optionally specifying one app with `sh scripts/sync-vendor.sh laravel`. The copy overwrites matching files and leaves removed packages behind. For a clean refresh, rename the local vendor folder first. Edits to these copies have no effect in Docker.

For dependency changes, run Composer in the appropriate container, for example `docker compose exec symfony composer install`.

### Review both apps in the current VS Code window

If the repository root is already open, VS Code reads [.vscode/settings.json](.vscode/settings.json) automatically. After syncing dependencies, use **Developer: Reload Window** if the PHP index is stale. To switch an existing window to the repository root, run this command from the root directory.

```powershell
code --reuse-window .
```

### How the VS Code settings help navigation

Both apps define `App\Bootstrap\Http\HealthController` and install their own copy of `PHPUnit\Framework\TestCase`. Each Docker container uses its own Composer autoloader. VS Code looks up definitions in the PHP extension's local index, which can contain both copies.

| Setting | Purpose |
| --- | --- |
| `php.workspace.includePath` | Points DEVSENSE PHP Tools to both local PHPUnit source directories. Run `sh scripts/sync-vendor.sh` after dependency changes to refresh those files. |
| `editor.gotoLocation.multipleDefinitions` | Opens the Peek panel when the extension returns multiple definitions so you can choose the relevant app. |
| `workbench.editor.labelFormat` | Uses `medium` to show repository-relative paths in tabs so you can distinguish the two `HealthTest.php` files. |

To check navigation, open `apps/symfony/tests/HealthTest.php` and press **F12** or **Ctrl+Click** on `TestCase` in `extends TestCase`. If Peek shows both copies, choose `apps/symfony/vendor/phpunit/phpunit/src/Framework/TestCase.php`. If no definition appears, verify that file exists locally and reload the window.

## Repository structure

```text
symfony-vs-laravel/
├── README.md
├── docs/
│   ├── requirements/
│   ├── api/
│   ├── architecture/
│   ├── implementation/
│   ├── experiments/
│   └── test-scenarios/
├── apps/
│   ├── symfony/
│   └── laravel/
├── infrastructure/
└── scripts/
```

## Project scope

- Customer & Vehicle
- Booking
- Work Order Workflow
- Pricing & Invoice
- Inventory
- Notification & Transactional Outbox
- Authentication & Authorization
- [Batch Import & Export](docs/api/inventory-csv.md)
- 8 customization experiments

## Technology baseline

- Symfony 7.4 LTS
- Laravel stable release tương thích với PHP đã chọn
- PHP 8.4+ (chọn phiên bản được cả hai framework hỗ trợ)
- PostgreSQL, Redis, RabbitMQ
- REST + OpenAPI
- PHPUnit, Docker Compose, GitHub Actions

> Khi khởi tạo repo, xác minh compatibility matrix và pin version cụ thể trong `composer.lock`. Không nâng cấp riêng một app trong lúc đang so sánh.
