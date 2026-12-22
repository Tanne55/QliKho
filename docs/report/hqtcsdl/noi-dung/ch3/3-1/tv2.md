### 3.1.2. View vw_import_receipts

**Mục đích**

Bảng `ImportReceipts` chỉ lưu khóa của nhà cung cấp, người lập và người duyệt. View này đổi các khóa đó thành tên và đếm số dòng hàng của từng phiếu, để trang danh sách phiếu nhập (`ImportReceiptController@index`) chỉ cần một câu truy vấn rồi lọc theo mã, trạng thái và khoảng ngày.

**Cột trả về**

| Cột | Ý nghĩa |
|---|---|
| `Id`, `Code`, `Status` | Khóa, mã phiếu, trạng thái (`draft`, `approved`, `cancelled`) |
| `ReceiptDate`, `TotalAmount`, `Note` | Ngày phiếu, tổng tiền, ghi chú |
| `FK_Supplier`, `SupplierName` | Khóa và tên nhà cung cấp |
| `FK_CreatedBy`, `CreatorName` | Khóa và tên người lập |
| `FK_ApprovedBy`, `ApproverName`, `ApprovedAt` | Người duyệt và thời điểm duyệt, `NULL` nếu chưa duyệt |
| `ItemCount` | Số dòng chi tiết của phiếu |
| `CreatedAt` | Thời điểm tạo phiếu |

**Mã lệnh**

{{sql:tv2/vw_import_receipts}}

**Kết quả chạy**

Năm phiếu nhập được tạo gần nhất:

```sql
SELECT TOP (5) Code AS SoPhieuNhap, Status, CreatorName, ApproverName, ItemCount
FROM dbo.vw_import_receipts
ORDER BY Id DESC;
```

| SoPhieuNhap | Status | CreatorName | ApproverName | ItemCount |
|---|---|---|---|---|
| PN00044 | cancelled | Nông Quốc Lộ | NULL | 3 |
| PN00043 | draft | Bác. Khương Luật | NULL | 3 |
| PN00042 | draft | Em. Dã Tuyết Khôi | NULL | 3 |
| PN00041 | approved | Em. Dã Tuyết Khôi | Trần Quản Lý | 4 |
| PN00040 | approved | Nguyễn Nhân Viên | Trần Quản Lý | 3 |

**Giải thích**

Đoạn quan trọng nhất là hai phép nối tới bảng `users`. Bảng này được nối hai lần với hai bí danh: `c` lấy tên người lập, `a` lấy tên người duyệt.

Người lập dùng `JOIN` vì phiếu nào cũng có người lập. Người duyệt phải dùng `LEFT JOIN` vì phiếu nháp và phiếu đã hủy có `FK_ApprovedBy` bằng `NULL`. Nếu viết `JOIN` thường, điều kiện `a.id = r.FK_ApprovedBy` không đúng với `NULL` và các phiếu chưa duyệt biến mất khỏi danh sách: trong kết quả trên sẽ mất ba phiếu `PN00044`, `PN00043`, `PN00042`, trong đó hai phiếu nháp là những phiếu đang chờ quản lý duyệt.

Cột `ItemCount` là một truy vấn con đếm trong bảng chi tiết, tính riêng cho từng phiếu. Cách này được trình bày ở view phiếu xuất (mục 3.1.3).
