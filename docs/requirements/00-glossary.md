# Glossary & Domain Language

| Term | Definition |
|---|---|
| Customer | Người sở hữu/đưa xe đến garage |
| Vehicle | Xe thuộc về một customer |
| Service | Dịch vụ sửa chữa/bảo dưỡng trong catalogue |
| Mechanic | Nhân viên kỹ thuật thực hiện công việc |
| Booking | Lịch hẹn giữa customer, vehicle, service và garage |
| Work Order | Hồ sơ công việc sửa chữa phát sinh từ booking hoặc tiếp nhận trực tiếp |
| Work Order Item | Hạng mục công việc/phụ tùng trong work order |
| Spare Part | Phụ tùng được quản lý tồn kho |
| Inventory Balance | Số lượng tồn hiện tại của một spare part |
| Inventory Ledger | Lịch sử tăng/giảm tồn kho bất biến |
| Reservation | Số lượng hàng được giữ trước khi tiêu thụ |
| Invoice | Hóa đơn chốt giá trị phải thanh toán |
| Pricing Strategy | Quy tắc tính giá/giảm giá có thể thay thế hoặc kết hợp |
| Domain Event | Sự kiện biểu thị điều đã xảy ra trong domain |
| Outbox | Bản ghi sự kiện được lưu cùng transaction nghiệp vụ |
| Idempotency Key | Khóa giúp một command/message không tạo side effect lặp |
| Tenant | Một garage/đơn vị sử dụng hệ thống (chỉ dùng trong experiment tenant-aware) |

## Quy tắc chung

- Tiền tệ dùng decimal/numeric hoặc Money value object, không dùng floating point.
- Timestamp lưu UTC; timezone hiển thị được cấu hình ở application boundary.
- License plate và SKU phải normalize trước khi kiểm tra uniqueness.
- Các trạng thái và transition phải được định nghĩa rõ trong requirements.
- Các business invariant quan trọng phải được bảo vệ ở domain và/hoặc database, không chỉ ở frontend.
