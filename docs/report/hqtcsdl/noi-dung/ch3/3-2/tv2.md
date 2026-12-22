### 3.2.2. Procedure sp_import_save

**Mục đích**

Lưu một phiếu nhập nháp: đầu phiếu, các dòng chi tiết và tổng tiền được ghi trong cùng một giao tác. Ứng dụng gọi qua `StockService::saveImport` từ `ImportReceiptController@store` và `ImportReceiptController@update`. Lưu nháp chưa làm thay đổi tồn kho.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@id` | `BIGINT` | `NULL` là tạo phiếu mới, có giá trị là sửa phiếu đó |
| `@supplier_id` | `BIGINT` | Nhà cung cấp |
| `@receipt_date` | `DATE` | Ngày của phiếu |
| `@note` | `NVARCHAR(255)` | Ghi chú |
| `@user_id` | `BIGINT` | Người thao tác: người lập khi tạo mới, người sửa khi sửa |
| `@details` | `NVARCHAR(MAX)` | Các dòng hàng ở dạng JSON gồm `FK_Product`, `Quantity`, `Price` |
| `@receipt_id` | `BIGINT OUTPUT` | Trả về khóa của phiếu |

**Mã lệnh**

{{sql:tv2/sp_import_save}}

**Kết quả chạy**

Trước khi gọi, mã phiếu nhập lớn nhất là `PN00045`:

```sql
SELECT (SELECT MAX(Code) FROM dbo.ImportReceipts) AS MaPhieuLonNhat,
    (SELECT Quantity FROM dbo.Products WHERE Id = 5) AS TonSP0005,
    (SELECT Quantity FROM dbo.Products WHERE Id = 12) AS TonSP0012;
```

| MaPhieuLonNhat | TonSP0005 | TonSP0012 |
|---|---|---|
| PN00045 | 4 | 9 |

Nhân viên kho (mã 3) lập phiếu nhập hai mặt hàng sắp hết:

```sql
DECLARE @receipt_id BIGINT;
EXEC dbo.sp_import_save
    @id = NULL, @supplier_id = 1, @receipt_date = '2026-12-22',
    @note = N'Nhập bổ sung hàng sắp hết', @user_id = 3,
    @details = N'[{"FK_Product":5,"Quantity":20,"Price":8700000},
                  {"FK_Product":12,"Quantity":10,"Price":14800000}]',
    @receipt_id = @receipt_id OUTPUT;
SELECT @receipt_id AS receipt_id;
```

Procedure trả về `receipt_id` bằng 46. Đầu phiếu và chi tiết sau khi lưu:

```sql
SELECT r.Code, r.Status, r.TotalAmount, d.FK_Product, d.Quantity, d.Price, d.Amount
FROM dbo.ImportReceipts r
JOIN dbo.ImportReceiptDetails d ON d.FK_ImportReceipt = r.Id
WHERE r.Id = 46
ORDER BY d.Id;
```

| Code | TotalAmount | FK_Product | Quantity | Amount |
|---|---|---|---|---|
| PN00046 | 322000000.00 | 5 | 20 | 174000000.00 |
| PN00046 | 322000000.00 | 12 | 10 | 148000000.00 |

Gọi lại với dòng thứ hai có số lượng 0:

```sql
DECLARE @receipt_id BIGINT;
EXEC dbo.sp_import_save
    @id = NULL, @supplier_id = 1, @receipt_date = '2026-12-22', @note = NULL, @user_id = 3,
    @details = N'[{"FK_Product":5,"Quantity":20,"Price":8700000},
                  {"FK_Product":12,"Quantity":0,"Price":14800000}]',
    @receipt_id = @receipt_id OUTPUT;
```

`Msg 50000: Số lượng phải lớn hơn 0 và đơn giá không được âm`

Kiểm tra xem lần gọi lỗi có để lại dữ liệu dở dang không:

```sql
SELECT (SELECT MAX(Code) FROM dbo.ImportReceipts) AS MaPhieuLonNhat, COUNT(*) AS SoDongChiTietMoCoi
FROM dbo.ImportReceiptDetails d
WHERE NOT EXISTS (SELECT 1 FROM dbo.ImportReceipts r WHERE r.Id = d.FK_ImportReceipt);
```

| MaPhieuLonNhat | SoDongChiTietMoCoi |
|---|---|
| PN00046 | 0 |

**Giải thích**

Đoạn quan trọng nhất là khối `BEGIN TRY` … `BEGIN TRAN` bao toàn bộ việc ghi, cùng khối `CATCH` gọi `ROLLBACK` rồi `THROW`. Trong lần gọi lỗi, procedure đã chèn đầu phiếu và cả hai dòng chi tiết rồi mới phát hiện số lượng bằng 0. Nhờ giao tác, tất cả bị hủy: mã lớn nhất vẫn là `PN00046`, không có phiếu rỗng hay dòng chi tiết thừa. Nếu không có giao tác, mỗi lệnh được ghi ngay khi chạy xong và phiếu lỗi sẽ nằm lại trong danh sách.

Các dòng hàng được gửi trong một tham số JSON và đọc bằng `OPENJSON`, nên phiếu có bao nhiêu dòng cũng chỉ cần một lần gọi và một lệnh `INSERT`. Cột `Amount` và `TotalAmount` do procedure tự tính từ số lượng và đơn giá, không nhận từ ứng dụng, nên tổng tiền luôn khớp chi tiết.

Sau khi chèn, `@@ROWCOUNT = 0` bắt trường hợp phiếu không có dòng nào. Cách cấp mã phiếu khi nhiều người lưu cùng lúc được giải thích ở hàm `fn_next_receipt_code` (mục 3.3.2); nhánh sửa phiếu được giải thích ở `sp_export_save` (mục 3.2.3).
