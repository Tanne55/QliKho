### 3.3.2. Function fn_next_receipt_code

**Mục đích**

Sinh mã chứng từ kế tiếp cho ba loại phiếu: `PN` (nhập), `PX` (xuất), `KK` (kiểm kê). Ba nơi gọi hàm là `sp_import_save`, `sp_export_save` và `tx_stock_adjust`, nên cách đánh số được viết một lần.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@prefix` | `NCHAR(2)` | Loại phiếu: `PN`, `PX` hoặc `KK` |

Hàm trả về `NVARCHAR(30)` là mã gồm tiền tố và số thứ tự ít nhất 5 chữ số; loại phiếu khác thì trả về `NULL`.

**Mã lệnh**

{{sql:tv2/fn_next_receipt_code}}

**Kết quả chạy**

Gọi sau các ví dụ ở mục 3.2 (đã tạo thêm phiếu `PN00045`):

```sql
SELECT dbo.fn_next_receipt_code(N'PN') AS PN,
    dbo.fn_next_receipt_code(N'PX') AS PX,
    dbo.fn_next_receipt_code(N'KK') AS KK,
    dbo.fn_next_receipt_code(N'XX') AS XX;
```

| PN | PX | KK | XX |
|---|---|---|---|
| PN00046 | PX00300 | KK00001 | NULL |

Chưa có phiếu kiểm kê nào nên mã đầu tiên là `KK00001`.

**Giải thích**

Đoạn quan trọng nhất là lấy `MAX` phần số trong cột `Code` rồi cộng 1. Hàm bỏ hai ký tự tiền tố bằng `SUBSTRING(Code, 3, 10)` và đổi sang số bằng `TRY_CAST`, nên một mã nhập tay không đúng dạng chỉ cho `NULL` và bị `MAX` bỏ qua thay vì gây lỗi.

Không dùng `COUNT` cộng 1 vì sau khi xóa một phiếu nháp, số phiếu giảm đi và hàm sẽ sinh lại một mã đã có. Không dùng khóa `Id` vì cột tự tăng không lùi lại khi xóa hoặc khi giao tác bị hủy, dãy mã sẽ nhảy số. Từ số 100000 trở đi hàm giữ nguyên số, vì `RIGHT(..., 5)` sẽ cắt mất chữ số đầu.

Cách lấy số lớn nhất cộng 1 vẫn có giới hạn: nếu phiếu mới nhất là phiếu nháp và bị xóa, mã của nó được cấp lại cho phiếu lập sau. Chạy thử trong một giao tác rồi hủy, sau khi xóa phiếu xuất mới nhất thì hàm trả lại đúng mã của phiếu vừa xóa.

Hàm chỉ đọc, tự nó không chống được trường hợp hai người lưu phiếu cùng lúc cùng đọc ra một số lớn nhất. Nơi gọi phải lo việc này: cả ba procedure xin khóa ứng dụng bằng `sys.sp_getapplock` (ví dụ tài nguyên `receipt_code_PN`) ngay trước khi sinh mã và giữ đến `COMMIT`, nên người thứ hai phải chờ rồi mới đọc.
