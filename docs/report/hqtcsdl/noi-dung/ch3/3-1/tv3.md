### 3.1.3. View vw_export_receipts

**Mục đích**

Hiển thị phiếu xuất dưới dạng người đọc được: tên khách hàng, tên người lập, người duyệt và số dòng hàng. Trang danh sách phiếu xuất (`ExportReceiptController@index`) đọc view này rồi thêm điều kiện tìm kiếm, lọc và phân trang.

**Cột trả về**

| Cột | Ý nghĩa |
|---|---|
| `Id`, `Code`, `Status` | Khóa, mã phiếu, trạng thái (`draft`, `approved`, `cancelled`) |
| `ReceiptDate`, `TotalAmount`, `Note` | Ngày phiếu, tổng tiền, ghi chú |
| `FK_Customer`, `CustomerName` | Khóa và tên khách hàng |
| `FK_CreatedBy`, `CreatorName` | Khóa và tên người lập |
| `FK_ApprovedBy`, `ApproverName`, `ApprovedAt` | Người duyệt và thời điểm duyệt, `NULL` nếu chưa duyệt |
| `ItemCount` | Số dòng chi tiết của phiếu (không phải tổng số lượng hàng) |
| `CreatedAt` | Thời điểm tạo phiếu |

**Mã lệnh**

{{sql:tv3/vw_export_receipts}}

**Kết quả chạy**

Truy vấn theo đúng thứ tự của trang danh sách, ngày mới nhất đứng trước:

```sql
SELECT TOP (5) Code AS SoPhieuXuat, Status, CustomerName, ItemCount, TotalAmount
FROM dbo.vw_export_receipts
ORDER BY ReceiptDate DESC, Id DESC;
```

| SoPhieuXuat | Status | CustomerName | ItemCount | TotalAmount |
|---|---|---|---|---|
| PX00299 | draft | Bác. Bành Quốc | 1 | 880000.00 |
| PX00298 | draft | Hứa Sương | 1 | 33240000.00 |
| PX00297 | approved | Thân Trà | 4 | 513410000.00 |
| PX00296 | approved | Bế Lập Hội | 3 | 315320000.00 |
| PX00295 | approved | Bành Vọng | 1 | 16700000.00 |

View cũng dùng được cho thống kê:

```sql
SELECT Status, COUNT(*) AS n, SUM(ItemCount) AS items FROM dbo.vw_export_receipts GROUP BY Status;
```

| Status | n | items |
|---|---|---|
| approved | 297 | 761 |
| draft | 2 | 2 |

**Giải thích**

Đáng chú ý nhất là cách tính `ItemCount`: một truy vấn con tương quan, đếm các dòng trong `ExportReceiptDetails` có `FK_ExportReceipt` bằng `Id` của phiếu đang xét. Nhờ vậy mỗi phiếu luôn đúng một dòng trong view.

Cách khác là nối thẳng bảng chi tiết vào rồi `GROUP BY`. Khi đó mọi cột còn lại của view đều phải liệt kê trong `GROUP BY`, và nếu dùng inner join thì phiếu chưa có dòng nào sẽ bị mất. Nếu nối bảng chi tiết mà quên gom nhóm, một phiếu ba mặt hàng sẽ hiện thành ba dòng và tổng tiền bị cộng ba lần khi tính tổng trên view.

Cột `TotalAmount` được lấy thẳng từ đầu phiếu, không cộng lại trong view, vì `sp_export_save` đã tính và ghi tổng tiền mỗi lần lưu phiếu (mục 3.2.3). Phần nối bảng `users` hai lần và lý do dùng `LEFT JOIN` cho người duyệt giống view phiếu nhập (mục 3.1.2).
