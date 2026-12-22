### 3.3.5. Function fn_user_has_role

**Mục đích**

Trả lời câu hỏi: tài khoản này có đang hoạt động và có một trong các vai trò cho trước không. Các procedure ghi dữ liệu quan trọng gọi hàm để kiểm tra người thực hiện, ví dụ `tx_import_approve`, `tx_export_approve`, `tx_stock_adjust`, `sp_user_save`, `tx_user_remove`, `sp_receipt_cancel`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@user_id` | `BIGINT` | Tài khoản cần kiểm tra |
| `@codes` | `NVARCHAR(100)` | Các mã vai trò cách nhau bằng dấu phẩy, ví dụ `admin,manager` |

Hàm trả về `BIT`: 1 là đạt, 0 là không đạt.

**Mã lệnh**

{{sql:tv5/fn_user_has_role}}

**Kết quả chạy**

Tài khoản 1 là quản trị viên, 2 là quản lý kho, 3 là nhân viên kho, 999 không tồn tại:

```sql
SELECT v.UserId, v.Codes, dbo.fn_user_has_role(v.UserId, v.Codes) AS KetQua
FROM (VALUES (1, N'admin'), (2, N'admin'), (2, N'admin,manager'),
    (3, N'admin,manager'), (2, N'admin, manager'), (999, N'admin')) AS v(UserId, Codes);
```

| UserId | Codes | KetQua |
|---|---|---|
| 1 | admin | 1 |
| 2 | admin | 0 |
| 2 | admin,manager | 1 |
| 3 | admin,manager | 0 |
| 2 | admin, manager | 0 |
| 999 | admin | 0 |

Khóa thử tài khoản quản lý trong một giao tác rồi hủy:

```sql
BEGIN TRAN;
UPDATE dbo.users SET IsActive = 0 WHERE id = 2;
SELECT dbo.fn_user_has_role(2, N'manager') AS SauKhiKhoa;
ROLLBACK;
```

Kết quả `SauKhiKhoa` là 0; gọi lại sau `ROLLBACK` thì được 1.

**Giải thích**

Đoạn quan trọng nhất là `CASE WHEN EXISTS (...) THEN 1 ELSE 0`, trong đó điều kiện gồm cả `u.IsActive = 1`. Hàm luôn trả 0 hoặc 1, không bao giờ trả `NULL`, kể cả khi tài khoản không tồn tại hoặc tham số là `NULL`. Điều này quan trọng vì các procedure viết `IF dbo.fn_user_has_role(...) = 0 THROW`: nếu hàm trả `NULL`, phép so sánh không đúng, lệnh `THROW` bị bỏ qua và người không có quyền được làm tiếp.

Nhờ xét `IsActive`, tài khoản bị khóa bị từ chối ở những procedure dừng ngay khi hàm trả 0: lập phiếu mới, duyệt, hủy, kiểm kê, quản lý người dùng. Riêng nhánh sửa của `sp_import_save`, `sp_export_save` và procedure `sp_receipt_delete_draft` chỉ từ chối khi hàm trả 0 và người gọi không phải người lập. Chạy thử bằng cách khóa tài khoản rồi gọi thẳng procedure (trong giao tác rồi hủy): tài khoản đó không lập được phiếu mới nhưng vẫn sửa và xóa được phiếu nháp của chính mình. Trên web, tài khoản bị khóa bị đăng xuất ở request kế tiếp nên không đi đến bước này (Chương 2).

Danh sách vai trò được tách bằng `STRING_SPLIT`. Hàm này không cắt khoảng trắng, nên chuỗi `admin, manager` cho giá trị thứ hai là khoảng trắng kèm `manager` và không khớp, như dòng thứ năm của kết quả. Vì vậy nơi gọi phải viết liền `admin,manager`.

Hàm chỉ kiểm tra mã tài khoản được truyền vào, không biết người đang gọi là ai; giới hạn này được nêu ở Chương 2.
