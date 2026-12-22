### 3.4.3. Trigger trg_export_receipts_update

**Mục đích**

Áp dụng cho phiếu xuất ba quy tắc giống phiếu nhập: phiếu đã duyệt hoặc đã hủy không được sửa, trạng thái chỉ nhận `draft`, `approved`, `cancelled`, và phiếu đã duyệt phải có người duyệt.

**Bảng và sự kiện**

- Bảng: `ExportReceipts`.
- Sự kiện: `AFTER UPDATE`. Trigger chạy khi `sp_export_save`, `tx_export_approve`, `sp_receipt_cancel` cập nhật phiếu, và khi có ai sửa bảng trực tiếp.
- Bảng ảo: `deleted` cho quy tắc thứ nhất, `inserted` cho hai quy tắc sau.

**Mã lệnh**

{{sql:tv3/trg_export_receipts_update}}

**Kết quả chạy**

Hai phiếu nháp trước khi thử:

```sql
SELECT Code, Status, FK_ApprovedBy, Note FROM dbo.ExportReceipts
WHERE Code IN (N'PX00246', N'PX00247');
```

| Code | Status | FK_ApprovedBy | Note |
|---|---|---|---|
| PX00246 | draft | NULL | Chờ quản lý kho duyệt |
| PX00247 | draft | NULL | Chờ quản lý kho duyệt |

Trường hợp bị từ chối thứ nhất: đổi cả hai sang đã duyệt mà không ghi người duyệt.

```sql
UPDATE dbo.ExportReceipts SET Status = N'approved'
WHERE Code IN (N'PX00246', N'PX00247');
```

`Msg 50000: Phiếu đã duyệt phải có người duyệt`

Trường hợp bị từ chối thứ hai: ghi một trạng thái không có trong quy định.

```sql
UPDATE dbo.ExportReceipts SET Status = N'giao 50%'
WHERE Code IN (N'PX00246', N'PX00247');
```

`Msg 50000: Trạng thái phiếu không hợp lệ: giao 50%`

Sau hai lệnh trên, chạy lại câu `SELECT`, hai phiếu không thay đổi:

| Code | Status | FK_ApprovedBy | Note |
|---|---|---|---|
| PX00246 | draft | NULL | Chờ quản lý kho duyệt |
| PX00247 | draft | NULL | Chờ quản lý kho duyệt |

Trường hợp được phép: hủy hai phiếu nháp bằng một câu lệnh.

```sql
BEGIN TRAN;

UPDATE dbo.ExportReceipts
SET Status = N'cancelled', Note = N'Khách đổi ý'
WHERE Code IN (N'PX00246', N'PX00247');

SELECT Code, Status, FK_ApprovedBy, Note FROM dbo.ExportReceipts
WHERE Code IN (N'PX00246', N'PX00247');

ROLLBACK;
```

| Code | Status | FK_ApprovedBy | Note |
|---|---|---|---|
| PX00246 | cancelled | NULL | Khách đổi ý |
| PX00247 | cancelled | NULL | Khách đổi ý |

**Giải thích**

Lý do dùng `AFTER`, phép kiểm tra trên `deleted` và lý do phải xét mọi dòng đã nêu ở mục 3.4.2. Phần này giải thích hai phép kiểm tra trên `inserted`, tức là trạng thái mới, và cách tạo thông báo lỗi.

Phép kiểm tra trạng thái lấy ra đúng giá trị sai để đưa vào thông báo. Giá trị này do người viết lệnh gõ vào nên có thể chứa ký tự bất kỳ, trong khi `THROW` coi `%` là ký tự đặc biệt. Vì vậy trước khi báo lỗi, trigger dùng `REPLACE` để đổi mỗi dấu `%` thành `%%`. Khi thử `THROW` với chuỗi kết thúc bằng `giao 50%` mà không nhân đôi dấu `%`, thông báo nhận được là chuỗi rỗng: lệnh vẫn bị chặn nhưng người dùng không biết vì sao. Nhân đôi dấu `%` thì thông báo hiện đầy đủ như kết quả ở trên. `tx_export_approve` cũng làm như vậy vì tên sản phẩm có thể chứa dấu `%`.

Phép kiểm tra cuối dùng `EXISTS` để tìm phiếu `approved` có `FK_ApprovedBy` là `NULL` trong mọi dòng bị sửa. Trigger kiểm tra được dữ liệu của phiếu, nhưng không biết tồn kho đã được trừ hay chưa. Khi thử với quyền chủ cơ sở dữ liệu, sửa thẳng một phiếu thành `approved` kèm người duyệt thì trigger cho qua, còn tồn kho và thẻ kho không đổi. Vì vậy trigger không thay được `tx_export_approve`, và cả bốn database role đều bị `DENY UPDATE` trên bảng này (mục 2.2) để ứng dụng chỉ duyệt phiếu qua procedure.
