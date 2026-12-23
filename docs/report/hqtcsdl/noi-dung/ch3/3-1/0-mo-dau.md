# CHƯƠNG 3. THIẾT KẾ CÁC ĐỐI TƯỢNG DỮ LIỆU ỨNG DỤNG

## 3.1. Xây dựng view

View (khung nhìn) là một câu lệnh `SELECT` được đặt tên và lưu trong cơ sở dữ liệu. View không lưu dữ liệu riêng: mỗi lần được truy vấn, SQL Server chạy lại câu `SELECT` đó trên các bảng gốc, nên kết quả luôn là dữ liệu hiện tại.

Cú pháp chung trong T-SQL. `CREATE OR ALTER` tạo view mới nếu chưa có, sửa lại nếu đã có:

```sql
CREATE OR ALTER VIEW ten_schema.ten_view
AS
SELECT cot_1, cot_2, ...
FROM bang_1
JOIN bang_2 ON dieu_kien_noi
WHERE dieu_kien;
```

Nhóm dùng view khi nhiều màn hình cần cùng một phép nối bảng hoặc cùng một cột tính toán, và khi muốn cấp quyền đọc trên một tập cột đã chọn thay vì trên cả bảng. View không nhận tham số; việc tìm kiếm, lọc, sắp xếp và phân trang do câu truy vấn gọi view thực hiện.

| View | Người làm | Mục đích |
|---|---|---|
| `vw_product_list` | TV1 | Danh sách sản phẩm kèm danh mục, giá trị tồn và trạng thái tồn |
| `vw_import_receipts` | TV2 | Danh sách phiếu nhập kèm tên nhà cung cấp, người lập, người duyệt |
| `vw_export_receipts` | TV3 | Danh sách phiếu xuất kèm tên khách hàng, người lập, người duyệt |
| `vw_monthly_import_export` | TV4 | Tổng giá trị và số lượng nhập, xuất theo tháng |
| `vw_user_accounts` | TV5 | Danh sách tài khoản kèm vai trò và số phiếu đã lập, không có cột mật khẩu |

Mã lệnh của mỗi người nằm trong một thư mục riêng, từ `tv1` đến `tv5`, đánh số theo thứ tự thành viên ở trang bìa.

Các ví dụ ở mục 3.1 đến 3.3 được chạy lần lượt theo thứ tự trình bày trên cơ sở dữ liệu `QLKho2_bc2`, một bản nạp dữ liệu mẫu mới bằng `php artisan migrate --seed` ngày 22/12/2026. Dữ liệu mẫu được sinh ngẫu nhiên, nên nạp lại sẽ cho tên và số liệu khác.
