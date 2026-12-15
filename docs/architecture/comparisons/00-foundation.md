# Week 0 foundation

Both apps use a hand-written minimal HTTP bootstrap, PHP 8.4.28 and Composer lockfiles. The first local Docker Desktop run on 2026-12-15 produced these observations.

| Observation | Symfony 7.4.26 | Laravel 13.46.0 |
| --- | --- | --- |
| Composer install start to PHP server start | 8.4 s | 13.6 s |
| Generated files | Composer vendor volume and compiled container in var/cache/prod | Composer vendor volume and package manifests in bootstrap/cache |
| Environment | Controller reads Compose variables with getenv | config/database.php reads env values for the database and Redis managers |
| Dependency injection | Kernel compiles the registered controller service with controller argument support | Router resolves the controller through the application container. Facades resolve the database and Redis services |
| Local changes | Rebuild compiled cache after editing routes or services | Routes in bootstrap/app.php load on each request |

Timings come from the “Installing dependencies” and “Development Server” entries in `docker compose logs -t symfony laravel`. They include package downloads, exclude image builds and first requests, and come from one run with empty vendor volumes. Network conditions affect both results.

Both test scripts use PHPUnit against the running HTTP server and a separate PDO query for the expected PostgreSQL database and user. Each suite passed three tests. PHPStan level 5 and Pint passed for both. The shared contract script verified HTTP 200 on both endpoints, then 200 for live and 503 for ready with Redis stopped and again with both databases stopped after Redis recovered.

The local PHP server runs one request at a time. These checks cover dependency failures and recovery. Throughput and concurrent probes require a separate setup.
