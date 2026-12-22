## 3.3. Xây dựng function

Function (hàm người dùng định nghĩa) là đối tượng nhận tham số, tính toán và trả về kết quả. Hàm vô hướng (scalar) trả về một giá trị; hàm bảng (table-valued) trả về một tập dòng. Cả năm hàm của nhóm đều là hàm vô hướng.

Cú pháp chung của hàm vô hướng (phần trong ngoặc vuông là tùy chọn):

```sql
CREATE [OR ALTER] FUNCTION ten_schema.ten_ham (@tham_so kieu_du_lieu)
RETURNS kieu_tra_ve
AS
BEGIN
    -- khai báo biến, truy vấn, tính toán
    RETURN gia_tri;
END;
GO

SELECT ten_schema.ten_ham(gia_tri_tham_so);
```

Dòng `GO` tách lệnh tạo hàm và lệnh gọi thành hai batch; nếu thiếu, SQL Server báo lỗi cú pháp ở `SELECT`.

Hàm khác procedure ở những điểm sau:

| Tiêu chí | Function | Procedure |
|---|---|---|
| Cách gọi | Dùng ngay trong biểu thức của `SELECT`, `WHERE`, view | Gọi riêng bằng `EXEC` |
| Kết quả | Bắt buộc trả về giá trị bằng `RETURN` | Trả qua tham số `OUTPUT`, tập kết quả; `RETURN` chỉ trả được một số nguyên, thường là mã trạng thái |
| Ghi dữ liệu | Không được thêm, sửa, xóa dữ liệu trong bảng | Được |
| Giao tác, báo lỗi | Không dùng `BEGIN TRAN`, `THROW`, `TRY...CATCH` | Dùng được |

Vì vậy nhóm dùng hàm cho những phép tính hoặc quy tắc chỉ đọc cần dùng lại ở nhiều nơi, còn việc ghi dữ liệu và báo lỗi để cho procedure.

| Function | Người làm | Mục đích |
|---|---|---|
| `fn_stock_status` | TV1 | Xếp loại tồn kho: hết hàng, sắp hết, đủ |
| `fn_next_receipt_code` | TV2 | Sinh mã phiếu kế tiếp |
| `fn_export_shortage_count` | TV3 | Đếm số dòng của phiếu xuất không đủ tồn |
| `fn_opening_stock` | TV4 | Tính tồn đầu của một ngày |
| `fn_user_has_role` | TV5 | Kiểm tra tài khoản còn hoạt động và có vai trò cần thiết |
