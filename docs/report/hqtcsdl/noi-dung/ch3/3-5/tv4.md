### 3.5.4. Giao tác tx_stock_adjust

**Mục đích**

Sửa số tồn theo số đếm thực tế. Mỗi lần kiểm kê phải để lại đủ ba thứ: phiếu kiểm kê có mã `KK`, số tồn mới và một dòng thẻ kho loại `adjust` ghi phần chênh lệch. Ứng dụng gọi từ `StockController@adjust`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@product_id` | `BIGINT` | Sản phẩm được kiểm kê |
| `@new_quantity` | `INT` | Số lượng thực tế đếm được |
| `@reason` | `NVARCHAR(255)` | Lý do chênh lệch |
| `@user_id` | `BIGINT` | Người kiểm kê, phải là quản lý kho hoặc quản trị viên |
| `@adjustment_id` | `BIGINT OUTPUT` | Trả về khóa của phiếu kiểm kê |

**Mã lệnh**

{{sql:tv4/tx_stock_adjust}}

**Kết quả chạy**

Dữ liệu của `SP0015` (khóa 15) trước khi kiểm kê:

```sql
SELECT p.Code, p.Quantity,
    (SELECT COUNT(*) FROM dbo.StockAdjustments WHERE FK_Product = p.Id) AS SoPhieuKK,
    (SELECT COUNT(*) FROM dbo.StockMovements WHERE FK_Product = p.Id) AS SoDongTheKho
FROM dbo.Products p WHERE p.Code = N'SP0015';
```

| Code | Quantity | SoPhieuKK | SoDongTheKho |
|---|---|---|---|
| SP0015 | 24 | 0 | 15 |

Trường hợp bị hủy: nhập nhầm số âm.

```sql
DECLARE @id BIGINT;
EXEC dbo.tx_stock_adjust @product_id = 15, @new_quantity = -1,
    @reason = N'Gõ nhầm số đếm', @user_id = 2, @adjustment_id = @id OUTPUT;
```

`Msg 50000: Tồn kho không được âm`

Chạy lại câu `SELECT` ở trên, tồn, số phiếu kiểm kê và số dòng thẻ kho đều không đổi:

| Code | Quantity | SoPhieuKK | SoDongTheKho |
|---|---|---|---|
| SP0015 | 24 | 0 | 15 |

Trường hợp thành công:

```sql
DECLARE @id BIGINT;
EXEC dbo.tx_stock_adjust @product_id = 15, @new_quantity = 22,
    @reason = N'Hỏng 2 chiếc khi vận chuyển', @user_id = 2, @adjustment_id = @id OUTPUT;
```

Sau khi kiểm kê, cùng câu `SELECT` cho kết quả:

| Code | Quantity | SoPhieuKK | SoDongTheKho |
|---|---|---|---|
| SP0015 | 22 | 1 | 16 |

Phiếu kiểm kê và dòng thẻ kho đi kèm:

```sql
SELECT a.Id, a.Code, a.OldQuantity, a.NewQuantity, m.Type, m.Quantity, m.BalanceAfter
FROM dbo.StockAdjustments a JOIN dbo.StockMovements m ON m.RefCode = a.Code;
```

| Id | Code | OldQuantity | NewQuantity | Type | Quantity | BalanceAfter |
|---|---|---|---|---|---|---|
| 2 | KK00001 | 24 | 22 | adjust | -2 | 22 |

**Giải thích**

Trường hợp nhập số âm cho thấy rõ tác dụng của giao tác, vì lỗi xảy ra khi đã làm được một nửa. Procedure đã `INSERT` phiếu kiểm kê xong, đến lệnh `UPDATE Products` thì `trg_products_update` mới báo lỗi. Khi thử một bản sao bỏ `BEGIN TRAN` và `COMMIT` (đồng thời đổi `@LockOwner` của `sp_getapplock` sang `'Session'`, vì khóa kiểu `'Transaction'` cần có giao tác), phiếu kiểm kê ghi tồn mới là -1 nằm lại trong bảng, còn số tồn của sản phẩm không đổi.

Dấu vết của lần bị hủy còn thấy ở cột `Id`: phiếu đầu tiên có `Id` bằng 2, vì số tự tăng (`IDENTITY`) đã cấp số 1 cho phiếu bị hủy và không lấy lại. Mã `KK00001` thì không bị nhảy số, vì `fn_next_receipt_code` tính theo mã lớn nhất đang có trong bảng.

Lỗi phát sinh trong trigger khác lỗi thông thường. `XACT_ABORT` mặc định bật trong trigger nên giao tác bị đánh dấu là không thể lưu: khi thử, `XACT_STATE()` trong khối `CATCH` trả về -1, và cố `COMMIT` thì nhận lỗi 3930. Lúc này chỉ còn cách `ROLLBACK`, đúng như khối `CATCH` đang làm. Sau đó `THROW` không tham số chuyển nguyên thông báo của trigger ra ngoài.

Hai chỗ khóa trong procedure có mục đích khác nhau. `UPDLOCK, HOLDLOCK` trên sản phẩm giữ cho tồn không bị phiếu khác thay đổi giữa lúc đọc `@old` và lúc ghi. Khi thử một bản sao bỏ khóa này, thêm lệnh chờ 2 giây sau khi đọc `@old` và cho một phiếu xuất 1 chiếc được duyệt trong lúc chờ, tồn là 600 nhưng tổng các dòng thẻ kho chỉ là 599.

`sp_getapplock` khóa một cái tên (`receipt_code_KK`), không khóa dòng nào, để việc cấp mã phiếu diễn ra lần lượt. Khi thử bỏ lệnh này và thêm lệnh chờ sau bước cấp mã, hai người kiểm kê hai sản phẩm khác nhau cùng nhận mã `KK00001`; một người bị lỗi trùng khóa 2601. Có `sp_getapplock`, hai phiên nhận hai mã liên tiếp.
