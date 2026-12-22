### 3.5.3. Giao tác tx_export_approve

**Mục đích**

Duyệt một phiếu xuất nháp: kiểm tra đủ hàng, trừ tồn, ghi thẻ kho và chuyển phiếu sang đã duyệt. Chỉ một sản phẩm thiếu là cả phiếu không được duyệt. Ứng dụng gọi từ `ExportReceiptController@approve` qua `StockService::approveExport`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@receipt_id` | `BIGINT` | Phiếu xuất cần duyệt |
| `@approver_id` | `BIGINT` | Người duyệt, phải là quản lý kho hoặc quản trị viên |
| `@approved_at` | `DATETIME2` | Thời điểm duyệt, `NULL` là lấy giờ hiện tại |

**Mã lệnh**

{{sql:tv3/tx_export_approve}}

**Kết quả chạy**

Phiếu nháp `PX00248` (khóa 248) xuất hai sản phẩm. Dữ liệu trước khi duyệt:

```sql
SELECT p.Code, p.Name, p.Quantity AS Ton, d.Quantity AS CanXuat, r.Status,
    (SELECT COUNT(*) FROM dbo.StockMovements WHERE RefCode = r.Code) AS SoDongTheKho
FROM dbo.ExportReceipts r
JOIN dbo.ExportReceiptDetails d ON d.FK_ExportReceipt = r.Id
JOIN dbo.Products p ON p.Id = d.FK_Product
WHERE r.Code = N'PX00248';
```

| Code | Name | Ton | CanXuat | Status | SoDongTheKho |
|---|---|---|---|---|---|
| SP0010 | MacBook Air M2 13 inch | 43 | 5 | draft | 0 |
| SP0033 | Chuột Logitech G102 | 15 | 20 | draft | 0 |

Trường hợp bị hủy: `SP0033` thiếu hàng.

```sql
EXEC dbo.tx_export_approve @receipt_id = 248, @approver_id = 2, @approved_at = NULL;
```

`Msg 50000: Sản phẩm SP0033 - Chuột Logitech G102 không đủ tồn (còn 15, cần 20)`

Chạy lại câu `SELECT` trên, mọi giá trị giữ nguyên. `SP0010` đủ hàng nhưng cũng không bị trừ:

| Code | Name | Ton | CanXuat | Status | SoDongTheKho |
|---|---|---|---|---|---|
| SP0010 | MacBook Air M2 13 inch | 43 | 5 | draft | 0 |
| SP0033 | Chuột Logitech G102 | 15 | 20 | draft | 0 |

Trường hợp thành công: sửa số lượng `SP0033` trong phiếu xuống 8 bằng `sp_export_save`.

```sql
DECLARE @r BIGINT;
EXEC dbo.sp_export_save @id = 248, @customer_id = 1, @receipt_date = '2026-12-22',
    @note = N'Đơn hàng văn phòng', @user_id = 3,
    @details = N'[{"FK_Product":10,"Quantity":5,"Price":25880000},
                  {"FK_Product":33,"Quantity":8,"Price":400000}]',
    @receipt_id = @r OUTPUT;
```

Sau đó chạy lại đúng lệnh duyệt trên. Cùng câu `SELECT` cho kết quả:

| Code | Name | Ton | CanXuat | Status | SoDongTheKho |
|---|---|---|---|---|---|
| SP0010 | MacBook Air M2 13 inch | 38 | 5 | approved | 2 |
| SP0033 | Chuột Logitech G102 | 7 | 8 | approved | 2 |

Hai dòng thẻ kho của phiếu ghi số lượng âm vì là hàng xuất:

```sql
SELECT p.Code, m.RefCode, m.Quantity, m.BalanceAfter
FROM dbo.StockMovements m JOIN dbo.Products p ON p.Id = m.FK_Product
WHERE m.RefCode = N'PX00248' ORDER BY m.Id;
```

| Code | RefCode | Quantity | BalanceAfter |
|---|---|---|---|
| SP0010 | PX00248 | -5 | 38 |
| SP0033 | PX00248 | -8 | 7 |

**Thử hai phiên cùng duyệt.** Sản phẩm `SP0006` được đưa về đúng 10 chiếc. Hai phiếu nháp `PX00287` và `PX00288` đều xuất 7 chiếc của sản phẩm này: từng phiếu thì đủ hàng, cả hai thì không. Hai kết nối riêng đến SQL Server, mở bằng một script, chạy hai đoạn lệnh sau.

Phiên 1 mở thêm một giao tác bên ngoài để giữ khóa đủ lâu cho việc quan sát. `COMMIT` bên trong procedure chỉ giảm `@@TRANCOUNT` từ 2 xuống 1; khóa được giữ đến `COMMIT` ngoài cùng.

```sql
BEGIN TRAN;
EXEC dbo.tx_export_approve @receipt_id = 287, @approver_id = 2, @approved_at = NULL;
-- chưa COMMIT; quan sát phiên 2 xong mới chạy lệnh dưới
COMMIT;
```

Phiên 2:

```sql
EXEC dbo.tx_export_approve @receipt_id = 288, @approver_id = 2, @approved_at = NULL;
```

Trong lúc phiên 2 chưa trả kết quả, một kết nối thứ ba đọc `sys.dm_exec_requests` để xem nó đang chờ gì. Diễn biến đo được:

| Giây | Phiên 1 (session 59) | Phiên 2 (session 62) |
|---|---|---|
| 0,00 | `BEGIN TRAN` | |
| 0,02 | Duyệt `PX00287`, xong ở giây 0,04; `SP0006` còn 3, chưa `COMMIT` | |
| 1,06 | | Bắt đầu duyệt `PX00288`, chưa có kết quả |
| 4,07 | Vẫn giữ khóa | `suspended`, chờ khóa `LCK_M_RS_U`, bị session 59 chặn, đã chờ khoảng 3 giây |
| 6,26 | `COMMIT` | Hết chờ và nhận lỗi, sau 5,20 giây |

Thông báo phiên 2 nhận được:

`Msg 50000: Sản phẩm SP0006 - Samsung Galaxy Z Flip 5 không đủ tồn (còn 3, cần 7)`

Sau khi cả hai phiên kết thúc, `PX00287` là `approved`, `PX00288` vẫn là `draft` và `SP0006` còn 3 chiếc.

**Giải thích**

Câu đọc `Products WITH (UPDLOCK, HOLDLOCK)` phải đặt trước bước kiểm tra tồn. Phiên 2 dừng ở câu này nên chưa kiểm tra tồn. Khi phiên 1 `COMMIT`, phiên 2 đọc được số mới là 3 và báo đúng “còn 3, cần 7”.

Nếu không khóa trước khi kiểm tra, hai phiên có thể cùng thấy còn 10 và cùng cho là đủ. Khi thử một bản sao bỏ hai gợi ý khóa và thêm lệnh chờ 2 giây giữa bước kiểm tra và bước trừ, cả hai phiên đều qua bước kiểm tra. Một phiên trừ xong, phiên còn lại bị `trg_products_update` chặn với thông báo “Tồn kho không được âm”. Trigger giữ được số tồn đúng, nhưng thông báo không cho biết sản phẩm nào thiếu và thiếu bao nhiêu.

`UPDLOCK` cần thiết vì khóa đọc thông thường cho phép nhiều phiên cùng giữ. Khi thử bằng một đoạn lệnh ngắn (đọc một sản phẩm, chờ 1 giây rồi sửa nó) chỉ dùng `HOLDLOCK`, hai phiên cùng giữ khóa đọc rồi cùng muốn sửa, chờ lẫn nhau và SQL Server phải hủy một phiên với lỗi 1205 (deadlock). Thêm `UPDLOCK` vào đoạn lệnh đó, phiên sau chỉ phải chờ, không phiên nào bị hủy.

Thứ tự khóa cố định: phiếu trước, sản phẩm sau, sản phẩm theo `Id` tăng dần. Nếu một phiên khóa sản phẩm A rồi B, phiên khác khóa B rồi A, mỗi phiên giữ thứ phiên kia cần và lại xảy ra lỗi 1205. Khóa theo cùng thứ tự thì phiên đến sau chỉ phải chờ.

Cách khóa này có một nhược điểm. Bảng `Products` lúc thử chỉ có 45 dòng nên SQL Server quét cả bảng để tìm sản phẩm của phiếu, và khóa được giữ trên mọi dòng đã đọc, không chỉ các dòng của phiếu. Khi thử với hai phiếu xuất hai sản phẩm khác nhau, phiên sau vẫn phải chờ, nên các phiếu được duyệt lần lượt. Ở lần thử trên, lệnh duyệt của phiên 1 chỉ chạy khoảng 0,02 giây nên trong sử dụng bình thường thời gian chờ rất ngắn.
