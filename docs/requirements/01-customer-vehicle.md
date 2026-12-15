# Requirement 01 — Customer & Vehicle Management

## Mục tiêu

Quản lý hồ sơ khách hàng và các phương tiện thuộc khách hàng.

## Actors

- Receptionist
- Manager
- Admin

## Business rules

1. Một customer có thể sở hữu nhiều vehicles.
2. Một vehicle thuộc đúng một customer.
3. Email được normalize trước khi lưu; uniqueness theo chính sách email đã thống nhất.
4. License plate được normalize trước khi lưu và phải unique.
5. Không được tạo vehicle cho customer không tồn tại.
6. Partial update chỉ thay đổi field được gửi lên.
7. Không trả về internal fields hoặc thông tin nhạy cảm không cần thiết.

## API

| Method | Endpoint | Behavior |
|---|---|---|
| POST | `/api/customers` | Create customer |
| GET | `/api/customers/{id}` | Customer detail |
| GET | `/api/customers` | Search/paginate customers |
| PATCH | `/api/customers/{id}` | Update customer |
| POST | `/api/customers/{id}/vehicles` | Add vehicle |
| GET | `/api/customers/{id}/vehicles` | List customer vehicles |
| GET | `/api/vehicles/{id}` | Vehicle detail |
| PATCH | `/api/vehicles/{id}` | Update vehicle |

## Functions / use cases

### Customer
- `CreateCustomer`: validate, normalize email, reject duplicate, persist, return resource.
- `GetCustomer`: find by ID; return not-found when absent.
- `SearchCustomers`: filter by name/email; paginate; stable sort.
- `UpdateCustomer`: validate supplied fields only; prevent email collision.

### Vehicle
- `AddVehicleToCustomer`: verify customer; normalize plate; validate make/model/year; enforce unique plate.
- `ListCustomerVehicles`: verify customer; paginate.
- `GetVehicle`: load vehicle details.
- `UpdateVehicle`: validate supplied fields and ownership.

## Acceptance tests

- Create customer successfully.
- Reject malformed email and missing required fields.
- Reject duplicate email.
- Reject duplicate normalized plate.
- Reject vehicle creation for unknown customer.
- Partial update preserves omitted fields.
- Pagination has deterministic ordering.
- Foreign key behavior is correct when deleting customer with vehicles.
