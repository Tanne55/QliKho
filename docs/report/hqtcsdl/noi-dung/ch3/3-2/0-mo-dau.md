## 3.2. Xây dựng procedure

Stored procedure (thủ tục lưu trữ) là một nhóm lệnh T-SQL được đặt tên, lưu trong cơ sở dữ liệu và chạy bằng lệnh `EXEC`. Procedure nhận tham số vào, trả giá trị qua tham số `OUTPUT` hoặc tập kết quả, được phép thêm, sửa, xóa dữ liệu, quản lý giao tác và báo lỗi bằng `THROW`.

Cú pháp chung:

```sql
CREATE OR ALTER PROCEDURE ten_schema.ten_procedure
    @tham_so_1 kieu_du_lieu,
    @tham_so_2 kieu_du_lieu = gia_tri_mac_dinh,
    @ket_qua kieu_du_lieu OUTPUT
AS
BEGIN
    SET NOCOUNT ON;
    -- kiểm tra dữ liệu, THROW nếu sai
    -- các lệnh đọc, ghi dữ liệu
END;
GO

DECLARE @bien kieu_du_lieu;
EXEC ten_schema.ten_procedure @tham_so_1 = 1, @ket_qua = @bien OUTPUT;
```

Dòng `GO` kết thúc phần định nghĩa. Thân procedure kéo dài đến hết batch, nên nếu thiếu `GO`, lệnh `EXEC` trở thành một phần của procedure: lệnh tạo vẫn chạy được, nhưng khi gọi, procedure tự gọi lại chính nó cho đến khi SQL Server báo lỗi vượt quá 32 cấp lồng nhau.

Nhóm dùng procedure cho các thao tác gồm nhiều bước hoặc phải kiểm tra quy tắc trước khi ghi. Quy tắc nằm trong cơ sở dữ liệu nên đúng với mọi nơi gọi, và role chỉ cần quyền `EXECUTE` trên procedure mà không cần quyền ghi trực tiếp vào bảng. Lỗi nghiệp vụ được báo bằng `THROW 50000` kèm thông báo tiếng Việt, ứng dụng hiển thị lại nguyên thông báo đó.

| Procedure | Người làm | Mục đích |
|---|---|---|
| `sp_product_save` | TV1 | Thêm, sửa sản phẩm |
| `sp_import_save` | TV2 | Lưu phiếu nhập nháp cùng các dòng chi tiết |
| `sp_export_save` | TV3 | Lưu phiếu xuất nháp cùng các dòng chi tiết |
| `sp_report_import_export` | TV4 | Báo cáo Nhập – Xuất – Tồn theo kỳ |
| `sp_user_save` | TV5 | Thêm, sửa tài khoản người dùng |

Ngoài 25 đối tượng chia theo thành viên, nhóm viết chung 3 procedure: `sp_receipt_cancel` (hủy phiếu nháp), `sp_receipt_delete_draft` (xóa phiếu nháp) và `sp_user_register` (đăng ký tài khoản). Tổng cộng cơ sở dữ liệu có 28 đối tượng.
