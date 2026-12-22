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

Trước khi gọi, mã phiếu nhập lớn nhất là `PN00044`, sản phẩm `SP0009` còn 3 cái và `SP0017` còn 4 cái:

```sql
SELECT (SELECT MAX(Code) FROM dbo.ImportReceipts) AS MaPhieuLonNhat,
    (SELECT Quantity FROM dbo.Products WHERE Id = 9) AS TonSP0009,
    (SELECT Quantity FROM dbo.Products WHERE Id = 17) AS TonSP0017;
```

| MaPhieuLonNhat | TonSP0009 | TonSP0017 |
|---|---|---|
| PN00044 | 3 | 4 |

Nhân viên kho (mã 3) lập phiếu nhập hai mặt hàng sắp hết:

```sql
DECLARE @receipt_id BIGINT;
EXEC dbo.sp_import_save
    @id = NULL, @supplier_id = 1, @receipt_date = '2026-12-22',
    @note = N'Nhập bổ sung hàng sắp hết', @user_id = 3,
    @details = N'[{"FK_Product":9,"Quantity":20,"Price":10200000},
                  {"FK_Product":17,"Quantity":10,"Price":15300000}]',
    @receipt_id = @receipt_id OUTPUT;
SELECT @receipt_id AS receipt_id;
```

Procedure trả về `receipt_id` bằng 45. Đầu phiếu và chi tiết sau khi lưu:

```sql
SELECT r.Code, r.TotalAmount, d.FK_Product, d.Quantity, d.Amount
FROM dbo.ImportReceipts r
JOIN dbo.ImportReceiptDetails d ON d.FK_ImportReceipt = r.Id
WHERE r.Id = 45
ORDER BY d.Id;
```

| Code | TotalAmount | FK_Product | Quantity | Amount |
|---|---|---|---|---|
| PN00045 | 357000000.00 | 9 | 20 | 204000000.00 |
| PN00045 | 357000000.00 | 17 | 10 | 153000000.00 |

Chạy lại câu truy vấn đầu tiên: mã lớn nhất đã tăng, còn tồn của hai sản phẩm giữ nguyên, tức là lưu nháp chưa làm thay đổi tồn kho:

| MaPhieuLonNhat | TonSP0009 | TonSP0017 |
|---|---|---|
| PN00045 | 3 | 4 |

Tiếp theo thử một lần gọi sai. Đếm số phiếu và số dòng chi tiết trước khi gọi:

```sql
SELECT (SELECT COUNT(*) FROM dbo.ImportReceipts) AS SoPhieuNhap,
    (SELECT COUNT(*) FROM dbo.ImportReceiptDetails) AS SoDongChiTiet;
```

| SoPhieuNhap | SoDongChiTiet |
|---|---|
| 45 | 187 |

Gọi lại với dòng thứ hai có số lượng 0:

```sql
DECLARE @receipt_id BIGINT;
EXEC dbo.sp_import_save
    @id = NULL, @supplier_id = 1, @receipt_date = '2026-12-22', @note = NULL, @user_id = 3,
    @details = N'[{"FK_Product":9,"Quantity":20,"Price":10200000},
                  {"FK_Product":17,"Quantity":0,"Price":15300000}]',
    @receipt_id = @receipt_id OUTPUT;
```

`Msg 50000: Số lượng phải lớn hơn 0 và đơn giá không được âm`

Đếm lại sau lần gọi lỗi, hai con số không đổi:

```sql
SELECT (SELECT COUNT(*) FROM dbo.ImportReceipts) AS SoPhieuNhap,
    (SELECT COUNT(*) FROM dbo.ImportReceiptDetails) AS SoDongChiTiet;
```

| SoPhieuNhap | SoDongChiTiet |
|---|---|
| 45 | 187 |

**Giải thích**

Phần giữ cho dữ liệu đúng là khối `BEGIN TRY` … `BEGIN TRAN` bao toàn bộ việc ghi, cùng khối `CATCH` gọi `ROLLBACK` rồi `THROW`. Trong lần gọi lỗi, procedure đã chèn đầu phiếu và cả hai dòng chi tiết rồi mới phát hiện số lượng bằng 0. Nhờ giao tác, tất cả bị hủy: vẫn là 45 phiếu và 187 dòng chi tiết, không có phiếu rỗng hay dòng thừa. Nếu không có giao tác, mỗi lệnh được ghi ngay khi chạy xong và phiếu lỗi sẽ nằm lại trong danh sách.

Các dòng hàng được gửi trong một tham số JSON và đọc bằng `OPENJSON`, nên phiếu có bao nhiêu dòng cũng chỉ cần một lần gọi và một lệnh `INSERT`. Cột `Amount` và `TotalAmount` do procedure tự tính từ số lượng và đơn giá, không nhận từ ứng dụng, nên tổng tiền luôn khớp chi tiết.

Lệnh `INSERT` chi tiết có gợi ý `OPTION (LOOP JOIN)`. Theo chú thích trong mã, SQL Server luôn ước lượng `OPENJSON` trả về 50 dòng, nên khi kiểm tra khóa ngoại có thể chọn cách quét cả bảng `ImportReceipts`, phải chờ phiếu người khác đang lưu hoặc duyệt và dễ sinh deadlock; gợi ý này buộc kiểm tra theo từng dòng chèn, chỉ tìm đúng phiếu cần thiết.

Sau khi chèn, `@@ROWCOUNT = 0` bắt trường hợp phiếu không có dòng nào. Cách cấp mã phiếu khi nhiều người lưu cùng lúc được giải thích ở hàm `fn_next_receipt_code` (mục 3.3.2); nhánh sửa phiếu được giải thích ở `sp_export_save` (mục 3.2.3).
