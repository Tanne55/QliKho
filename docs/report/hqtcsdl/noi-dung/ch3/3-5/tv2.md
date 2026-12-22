### 3.5.2. Giao tác tx_import_approve

**Mục đích**

Duyệt một phiếu nhập nháp. Ba việc phải được lưu cùng nhau: cộng tồn cho từng sản phẩm, ghi một dòng thẻ kho cho mỗi dòng phiếu, chuyển phiếu sang đã duyệt kèm người duyệt. Ứng dụng gọi từ `ImportReceiptController@approve` qua `StockService::approveImport`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@receipt_id` | `BIGINT` | Phiếu nhập cần duyệt |
| `@approver_id` | `BIGINT` | Người duyệt, phải là quản lý kho hoặc quản trị viên |
| `@approved_at` | `DATETIME2` | Thời điểm duyệt, `NULL` là lấy giờ hiện tại |

**Mã lệnh**

{{sql:tv2/tx_import_approve}}

**Kết quả chạy**

Phiếu nháp `PN00049` (khóa 49) có 3 dòng: `SP0007` 10 chiếc, `SP0017` 5 chiếc và lại `SP0007` 6 chiếc với giá khác. Tồn trước khi duyệt:

```sql
SELECT Code, Name, Quantity FROM dbo.Products
WHERE Code IN (N'SP0007', N'SP0017');
```

| Code | Name | Quantity |
|---|---|---|
| SP0007 | Xiaomi Redmi Note 13 | 4 |
| SP0017 | HP Pavilion 15 | 4 |

Trường hợp thành công:

```sql
EXEC dbo.tx_import_approve @receipt_id = 49, @approver_id = 2, @approved_at = NULL;
```

Tồn sau khi duyệt, đọc bằng cùng câu `SELECT`:

| Code | Name | Quantity |
|---|---|---|
| SP0007 | Xiaomi Redmi Note 13 | 20 |
| SP0017 | HP Pavilion 15 | 9 |

Thẻ kho có đúng 3 dòng theo thứ tự của phiếu:

```sql
SELECT p.Code, m.RefCode, m.Quantity, m.BalanceAfter
FROM dbo.StockMovements m JOIN dbo.Products p ON p.Id = m.FK_Product
WHERE m.RefCode = N'PN00049' ORDER BY m.Id;
```

| Code | RefCode | Quantity | BalanceAfter |
|---|---|---|---|
| SP0007 | PN00049 | 10 | 14 |
| SP0017 | PN00049 | 5 | 9 |
| SP0007 | PN00049 | 6 | 20 |

Trường hợp bị hủy: chạy lại đúng lệnh duyệt trên cho phiếu đã duyệt.

`Msg 50000: Phiếu PN00049 không còn ở trạng thái nháp`

Sau `ROLLBACK`, tồn không bị cộng lần thứ hai và thẻ kho của phiếu vẫn là 3 dòng:

```sql
SELECT Code, Quantity,
    (SELECT COUNT(*) FROM dbo.StockMovements WHERE RefCode = N'PN00049') AS SoDongTheKho
FROM dbo.Products WHERE Code IN (N'SP0007', N'SP0017');
```

| Code | Quantity | SoDongTheKho |
|---|---|---|
| SP0007 | 20 | 3 |
| SP0017 | 9 | 3 |

**Giải thích**

Phần này giải thích cách cộng tồn; cách khóa dòng giống phiếu xuất và được trình bày ở mục 3.5.3.

Lệnh cộng tồn không ghép `Products` thẳng với bảng chi tiết mà ghép với kết quả đã `GROUP BY FK_Product`. Lý do là `UPDATE ... FROM ... JOIN` chỉ sửa mỗi dòng đích một lần, dù dòng đó khớp với nhiều dòng nguồn. Khi chạy riêng lệnh `UPDATE` này không có `GROUP BY` với các dòng của phiếu ở trên, `SP0007` chỉ được cộng 10 thay vì 16, và SQL Server không báo lỗi gì. Form trên web không cho chọn một sản phẩm hai lần, nhưng procedure không nên dựa vào điều đó.

Cột `BalanceAfter` là số tồn ngay sau mỗi dòng thẻ kho. Lúc ghi thẻ kho, `Products.Quantity` đã là tồn cuối (20), nên với mỗi dòng phải trừ đi phần của các dòng đứng sau cùng sản phẩm. Hàm cửa sổ `SUM(...) OVER` với phạm vi từ `1 FOLLOWING` đến `UNBOUNDED FOLLOWING` tính đúng phần này: dòng 1 có 20 - 6 = 14; dòng 3 không còn dòng nào sau nó, `ISNULL` đổi `NULL` thành 0 nên kết quả là 20.

Trạng thái phiếu được đọc bằng `UPDLOCK, HOLDLOCK` rồi mới kiểm tra. Nhờ vậy, khi hai quản lý cùng bấm duyệt một phiếu, người thứ hai phải chờ rồi mới đọc trạng thái. Khi thử bằng hai phiên với một phiếu nhập 5 chiếc, phiên sau nhận thông báo “không còn ở trạng thái nháp” và tồn chỉ tăng một lần, từ 53 lên 58.
