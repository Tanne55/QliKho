## 3.4. Xây dựng trigger

Trigger là một đoạn lệnh gắn với một bảng, SQL Server tự chạy khi có lệnh `INSERT`, `UPDATE` hoặc `DELETE` trên bảng đó. Không ai gọi trigger bằng `EXEC`. Lệnh sửa dữ liệu đến từ procedure, từ ứng dụng web hay gõ trong SSMS đều làm trigger chạy, nên nhóm dùng trigger cho những quy tắc phải đúng trong mọi trường hợp.

Cú pháp chung (trong ngoặc nhọn, dấu gạch đứng ngăn cách các lựa chọn):

```sql
CREATE OR ALTER TRIGGER ten_schema.ten_trigger
ON ten_schema.ten_bang
{ AFTER | INSTEAD OF } { INSERT | UPDATE | DELETE }
AS
BEGIN
    SET NOCOUNT ON;
    -- đọc bảng ảo inserted, deleted
    -- THROW nếu dữ liệu vi phạm quy tắc
END;
```

Một trigger có thể ghi nhiều sự kiện, cách nhau bằng dấu phẩy, ví dụ `AFTER INSERT, UPDATE`. Năm trigger trong bài đều chỉ có một sự kiện.

Có hai kiểu trigger:

| Kiểu | Thời điểm chạy | Trong bài |
|---|---|---|
| `AFTER` | Sau khi câu lệnh đã ghi dữ liệu và đã qua kiểm tra ràng buộc | 4 trigger `UPDATE` |
| `INSTEAD OF` | Chạy thay cho câu lệnh; muốn ghi dữ liệu thì trigger phải tự ghi | `trg_products_delete` |

Trong trigger có hai bảng ảo. `deleted` chứa các dòng trước khi thay đổi, `inserted` chứa các dòng sau khi thay đổi. Lệnh `UPDATE` có cả hai bảng, lệnh `DELETE` chỉ có dữ liệu trong `deleted`.

Trigger chạy một lần cho mỗi câu lệnh, không phải mỗi dòng một lần. Một lệnh `UPDATE` sửa 5 dòng thì `inserted` có 5 dòng. Vì vậy cả năm trigger đều xét mọi dòng bị tác động. Hai trigger của phiếu có đọc một dòng vào biến, nhưng điều kiện vi phạm nằm trong `WHERE` nên dòng đọc được luôn là dòng vi phạm; biến cho biết có dòng vi phạm hay không và dùng để ghi thông báo.

Khi trigger báo lỗi bằng `THROW`, SQL Server hủy cả câu lệnh đã làm trigger chạy, kể cả những dòng hợp lệ. Trong trigger, `XACT_ABORT` mặc định là `ON`, nên giao tác đang mở cũng bị hủy theo.

| Trigger | Người làm | Bảng, sự kiện | Mục đích |
|---|---|---|---|
| `trg_products_delete` | TV1 | `Products`, `DELETE` | Không xóa sản phẩm đã có phiếu hoặc thẻ kho |
| `trg_import_receipts_update` | TV2 | `ImportReceipts`, `UPDATE` | Không sửa phiếu nhập đã duyệt, đã hủy |
| `trg_export_receipts_update` | TV3 | `ExportReceipts`, `UPDATE` | Không sửa phiếu xuất đã duyệt, đã hủy |
| `trg_products_update` | TV4 | `Products`, `UPDATE` | Không cho tồn kho âm |
| `trg_users_audit` | TV5 | `users`, `UPDATE` | Ghi nhật ký thay đổi tài khoản |

Các ví dụ ở mục 3.4 và 3.5 chạy trên một cơ sở dữ liệu riêng, tạo bằng cùng migration và seeder với `QLKho2`, không phải bản sao của `QLKho2`. Seeder sinh số tồn, mã phiếu và họ tên ngẫu nhiên. Dữ liệu được nạp lại giữa một số ví dụ, nên cùng một sản phẩm có thể có số tồn khác nhau ở hai mục. Trong mỗi ví dụ, dữ liệu trước và sau được đọc liền nhau trên cùng một bộ dữ liệu.

Ở mục 3.4, phần lớn trường hợp được phép chạy trong `BEGIN TRAN ... ROLLBACK` để xem kết quả mà không làm thay đổi dữ liệu mẫu.
