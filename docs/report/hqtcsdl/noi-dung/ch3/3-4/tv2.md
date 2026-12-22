### 3.4.2. Trigger trg_import_receipts_update

**Mục đích**

Giữ nguyên phiếu nhập đã duyệt hoặc đã hủy, vì phiếu đã duyệt là căn cứ của số tồn và thẻ kho. Trigger còn chặn trạng thái lạ và chặn phiếu chuyển sang đã duyệt mà không ghi người duyệt.

**Bảng và sự kiện**

- Bảng: `ImportReceipts`.
- Sự kiện: `AFTER UPDATE`. Trigger chạy khi `sp_import_save`, `tx_import_approve`, `sp_receipt_cancel` cập nhật phiếu, và khi có ai sửa bảng trực tiếp.
- Bảng ảo: `deleted` cho biết trạng thái cũ, `inserted` cho biết trạng thái mới.

**Mã lệnh**

{{sql:tv2/trg_import_receipts_update}}

**Kết quả chạy**

Ba phiếu trước khi thử, trong đó `PN00042` đã hủy:

```sql
SELECT Code, Status, Note FROM dbo.ImportReceipts
WHERE Code IN (N'PN00040', N'PN00041', N'PN00042');
```

| Code | Status | Note |
|---|---|---|
| PN00040 | draft | Chờ quản lý kho duyệt |
| PN00041 | draft | Chờ quản lý kho duyệt |
| PN00042 | cancelled | Chờ quản lý kho duyệt |

Trường hợp bị từ chối: sửa ghi chú của cả ba phiếu bằng một câu lệnh.

```sql
UPDATE dbo.ImportReceipts
SET Note = N'Giao hàng buổi sáng'
WHERE Code IN (N'PN00040', N'PN00041', N'PN00042');
```

`Msg 50000: Phiếu PN00042 không còn ở trạng thái nháp`

Chạy lại câu `SELECT` trên, hai phiếu nháp cũng không bị sửa:

| Code | Status | Note |
|---|---|---|
| PN00040 | draft | Chờ quản lý kho duyệt |
| PN00041 | draft | Chờ quản lý kho duyệt |
| PN00042 | cancelled | Chờ quản lý kho duyệt |

Trường hợp được phép: chỉ sửa hai phiếu nháp.

```sql
BEGIN TRAN;

UPDATE dbo.ImportReceipts
SET Note = N'Giao hàng buổi sáng'
WHERE Code IN (N'PN00040', N'PN00041');

SELECT Code, Status, Note FROM dbo.ImportReceipts
WHERE Code IN (N'PN00040', N'PN00041', N'PN00042');

ROLLBACK;
```

| Code | Status | Note |
|---|---|---|
| PN00040 | draft | Giao hàng buổi sáng |
| PN00041 | draft | Giao hàng buổi sáng |
| PN00042 | cancelled | Chờ quản lý kho duyệt |

**Giải thích**

Phép kiểm tra đầu tiên tìm trong `deleted` một phiếu có trạng thái khác `draft`. Phải đọc `deleted` vì quy tắc nói về trạng thái trước khi sửa. Khi thử đổi sang đọc `inserted`, việc duyệt một phiếu nháp bị chặn vì trạng thái mới đã là `approved`. Ngược lại, đổi một phiếu đã duyệt về `draft` lại lọt qua, vì trạng thái mới là nháp.

Điều kiện `Status <> N'draft'` nằm trong `WHERE` để tìm dòng vi phạm trong tất cả các dòng bị sửa. Cách viết hay sai là `SELECT @status = Status FROM deleted` rồi kiểm tra `@status`: biến chỉ giữ được giá trị của một dòng. Khi thử thay trigger bằng cách viết đó và chạy lại đúng lệnh sửa ba phiếu ở trên, SQL Server không báo lỗi và ghi chú của phiếu đã hủy `PN00042` bị sửa mất.

Trigger dùng `AFTER` vì nó chỉ cần xem kết quả rồi cho qua hoặc hủy. Nếu dùng `INSTEAD OF`, trigger phải tự viết lại lệnh `UPDATE` cho mọi cột của phiếu.

Các procedure đã tự kiểm tra trạng thái trước khi ghi nên bình thường trigger không phải báo lỗi. Trigger giữ quy tắc cho những lệnh `UPDATE` không đi qua procedure. Trigger của phiếu xuất ở mục 3.4.3 có cùng cấu trúc; mục đó giải thích hai phép kiểm tra còn lại.
