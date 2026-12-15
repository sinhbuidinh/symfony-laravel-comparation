# Architecture Context

## System purpose

Auto Workshop Management System quản lý customer, vehicle, booking, work order, pricing, inventory, notification, security và batch import/export.

## System boundary

Two independent backend applications implement the same business contract:

- Symfony application.
- Laravel application.

Both connect to equivalent infrastructure but use isolated databases during comparison.

## External dependencies

- PostgreSQL: transactional persistence.
- Redis: cache and optional distributed coordination.
- RabbitMQ: asynchronous message broker.
- Mailpit/local SMTP: development email sink.
- OpenAPI: API contract.
- GitHub Actions: CI.

## Architectural layers

Use a comparable separation for the fair pass:

```text
HTTP / Console / Queue entrypoints
             |
             v
      Application Use Cases
             |
             v
        Domain Model
             ^
             |
     Infrastructure Adapters
             |
     PostgreSQL / Redis / RabbitMQ
```

The diagram is conceptual. Symfony and Laravel may arrange files differently and use native framework abstractions where useful.

## Comparison principles

1. Same behavior, not necessarily identical code.
2. Keep framework-specific code at delivery/infrastructure boundaries where practical.
3. Keep domain invariants independent of HTTP.
4. Use real PostgreSQL for transaction/concurrency tests.
5. Treat queues as at-least-once delivery.
6. Use evidence-based comparison.
