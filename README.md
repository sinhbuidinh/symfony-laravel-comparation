# Symfony vs Laravel — Auto Workshop Management System

Pet project để triển khai cùng business requirements trên Symfony và Laravel, sau đó so sánh cách tổ chức kiến trúc, các extension points, mức độ tùy biến và trade-offs.

## Bắt đầu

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
- Batch Import & Export
- 8 customization experiments

## Technology baseline

- Symfony 7.4 LTS
- Laravel stable release tương thích với PHP đã chọn
- PHP 8.4+ (chọn phiên bản được cả hai framework hỗ trợ)
- PostgreSQL, Redis, RabbitMQ
- REST + OpenAPI
- PHPUnit, Docker Compose, GitHub Actions

> Khi khởi tạo repo, xác minh compatibility matrix và pin version cụ thể trong `composer.lock`. Không nâng cấp riêng một app trong lúc đang so sánh.
