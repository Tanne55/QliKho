### 3.2.3. Procedure sp_export_save

**Mục đích**

Tạo hoặc sửa một phiếu xuất nháp cùng các dòng chi tiết và tổng tiền. Ứng dụng gọi qua `StockService::saveExport` từ `ExportReceiptController@store` và `ExportReceiptController@update`. Lưu nháp chưa trừ tồn kho; tồn chỉ được kiểm tra và trừ khi duyệt phiếu (mục 3.5).

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@id` | `BIGINT` | `NULL` là tạo phiếu mới, có giá trị là sửa phiếu đó |
| `@customer_id` | `BIGINT` | Khách hàng |
| `@receipt_date` | `DATE` | Ngày của phiếu |
| `@note` | `NVARCHAR(255)` | Ghi chú |
| `@user_id` | `BIGINT` | Người thao tác: người lập khi tạo mới, người sửa khi sửa |
| `@details` | `NVARCHAR(MAX)` | Các dòng hàng ở dạng JSON gồm `FK_Product`, `Quantity`, `Price` |
| `@receipt_id` | `BIGINT OUTPUT` | Trả về khóa của phiếu |

**Mã lệnh**

{{sql:tv3/sp_export_save}}

**Kết quả chạy**

Phiếu nháp `PX00298` (khóa 298) do nhân viên mã 7 lập, đang có một dòng:

```sql
SELECT r.Status, r.FK_CreatedBy, r.TotalAmount, d.FK_Product, d.Quantity, d.Amount
FROM dbo.ExportReceipts r
JOIN dbo.ExportReceiptDetails d ON d.FK_ExportReceipt = r.Id
WHERE r.Id = 298;
```

| Status | FK_CreatedBy | TotalAmount | FK_Product | Quantity | Amount |
|---|---|---|---|---|---|
| draft | 7 | 33240000.00 | 2 | 1 | 33240000.00 |

Chính người lập sửa số lượng từ 1 thành 5:

```sql
DECLARE @receipt_id BIGINT;
EXEC dbo.sp_export_save
    @id = 298, @customer_id = 28, @receipt_date = '2026-12-22',
    @note = N'Khách lấy thêm', @user_id = 7,
    @details = N'[{"FK_Product":2,"Quantity":5,"Price":33240000}]',
    @receipt_id = @receipt_id OUTPUT;
SELECT @receipt_id AS receipt_id;
```

Đọc lại bằng câu truy vấn trên:

| Status | FK_CreatedBy | TotalAmount | FK_Product | Quantity | Amount |
|---|---|---|---|---|---|
| draft | 7 | 166200000.00 | 2 | 5 | 166200000.00 |

Một nhân viên khác (mã 8) sửa phiếu này thì bị từ chối:

```sql
DECLARE @receipt_id BIGINT;
EXEC dbo.sp_export_save
    @id = 298, @customer_id = 28, @receipt_date = '2026-12-22', @note = NULL, @user_id = 8,
    @details = N'[{"FK_Product":2,"Quantity":1,"Price":33240000}]',
    @receipt_id = @receipt_id OUTPUT;
```

`Msg 50000: Bạn chỉ được sửa phiếu nháp do mình tạo`

**Giải thích**

Procedure này có cùng khung với `sp_import_save` (mục 3.2.2: giao tác, đọc JSON, tính tổng tiền). Đoạn đáng chú ý nhất ở đây là nhánh sửa phiếu, với ba bước theo thứ tự.

Thứ nhất, đọc phiếu với `WITH (UPDLOCK, ROWLOCK)`. Dòng đầu phiếu bị khóa đến khi `COMMIT`, nên người khác không thể duyệt phiếu đúng lúc các dòng chi tiết đang được thay. Nếu chỉ đọc bình thường, phiếu có thể được duyệt xen vào giữa lúc kiểm tra trạng thái và lúc ghi: kết quả kiểm tra đã cũ, chỉ còn trigger `trg_export_receipts_update` chặn lại ở lệnh `UPDATE`. Giữ khóa từ lúc đọc làm người duyệt phải chờ, nên điều đã kiểm tra vẫn đúng đến khi lưu xong.

Thứ hai, kiểm tra trạng thái nháp rồi kiểm tra chủ phiếu: ai không phải quản trị viên hay quản lý thì chỉ sửa được phiếu mình lập. Điều kiện có thêm `@user_id IS NULL` vì `NULL <> @creator` không cho kết quả đúng, người không xác định sẽ lọt qua. Nhánh này không xét người lập còn hoạt động hay không (mục 3.3.5).

Thứ ba, `DELETE` toàn bộ dòng cũ rồi chèn lại theo danh sách mới. Cách này xử lý cả thêm dòng, bớt dòng và đổi số lượng bằng cùng một đoạn lệnh, và vẫn an toàn vì nằm trong giao tác: nếu danh sách mới sai thì các dòng cũ được khôi phục.
