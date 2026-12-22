### 3.3.4. Function fn_opening_stock

**Mục đích**

Tính số tồn của một sản phẩm tại đầu một ngày, tức là trước mọi phát sinh của ngày đó. Hàm được dùng cho dòng “tồn đầu kỳ” của thẻ kho (`ReportController@stockCard`) và cột `Opening` của `sp_report_import_export`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@product_id` | `BIGINT` | Sản phẩm |
| `@date` | `DATE` | Ngày cần tính tồn đầu |

Hàm trả về `INT` là số lượng tồn đầu ngày `@date`.

**Mã lệnh**

{{sql:tv4/fn_opening_stock}}

**Kết quả chạy**

Tính cho sản phẩm `SP0013` (khóa 13) và đối chiếu với tồn hiện tại:

```sql
SELECT dbo.fn_opening_stock(13, '2026-12-01') AS TonDauThang12,
    dbo.fn_opening_stock(13, '2026-12-23') AS TonDauNgay23_12,
    (SELECT Quantity FROM dbo.Products WHERE Id = 13) AS TonHienTai,
    dbo.fn_opening_stock(13, '2020-01-01') AS TruocKhiCoHang;
```

| TonDauThang12 | TonDauNgay23_12 | TonHienTai | TruocKhiCoHang |
|---|---|---|---|
| 16 | 8 | 8 | 0 |

Thẻ kho của sản phẩm trong tháng 12:

```sql
SELECT MovementDate, Type, RefCode, Quantity, BalanceAfter FROM dbo.StockMovements
WHERE FK_Product = 13 AND MovementDate >= '2026-12-01' ORDER BY MovementDate, Id;
```

| MovementDate | Type | RefCode | Quantity | BalanceAfter |
|---|---|---|---|---|
| 2026-12-07 | export | PX00282 | -7 | 9 |
| 2026-12-18 | export | PX00293 | -1 | 8 |

Tồn đầu kỳ là 16 cái, trừ 7 rồi trừ 1 còn đúng 8 cái.

**Giải thích**

Đoạn quan trọng nhất là `SUM(Quantity)` trên thẻ kho với điều kiện `MovementDate < @date`. Thẻ kho ghi số dương khi nhập, số âm khi xuất và phần chênh lệch khi kiểm kê, nên chỉ cần cộng lại là ra số tồn, không phải phân biệt loại chứng từ.

Phải là dấu `<`: dùng `<=` thì phát sinh của chính ngày đầu kỳ được tính vào tồn đầu, rồi lại được cộng lần nữa ở cột nhập, xuất trong kỳ. `ISNULL(..., 0)` xử lý trường hợp chưa có phát sinh nào trước ngày đó: `SUM` trên tập rỗng cho `NULL`. Nếu không có `ISNULL`, ô tồn đầu của sản phẩm mới phát sinh trong kỳ sẽ trống thay vì bằng 0, và câu SQL nào cộng tiếp với giá trị này cũng nhận `NULL`.

Nhóm không lấy `Products.Quantity` vì đó chỉ là tồn hiện tại. Cũng không đọc `BalanceAfter` của dòng thẻ kho cuối cùng trước ngày cần tính, vì cột đó là số dư theo thứ tự ghi sổ; phiếu duyệt muộn có thể mang ngày sớm hơn, khi đó số dư theo thứ tự ngày không còn khớp. Cộng số phát sinh thì không phụ thuộc thứ tự ghi.
