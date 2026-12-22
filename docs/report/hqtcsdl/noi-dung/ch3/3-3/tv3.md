### 3.3.3. Function fn_export_shortage_count

**Mục đích**

Đếm số dòng chi tiết của một phiếu xuất mà kho không đủ hàng. Trang chi tiết phiếu (`ExportReceiptController@show`) dùng kết quả để cảnh báo người xem, giao tác `tx_export_approve` dùng để từ chối duyệt.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@receipt_id` | `BIGINT` | Khóa của phiếu xuất |

Hàm trả về `INT`: số dòng thiếu tồn, 0 nghĩa là không dòng nào thiếu.

**Mã lệnh**

{{sql:tv3/fn_export_shortage_count}}

**Kết quả chạy**

Tạo một phiếu nháp có hai dòng cùng sản phẩm `SP0027`, mỗi dòng 2 cái, trong khi kho còn 3, rồi gọi hàm:

```sql
DECLARE @id BIGINT;
EXEC dbo.sp_export_save
    @id = NULL, @customer_id = 1, @receipt_date = '2026-12-22',
    @note = N'Thử hàm đếm thiếu tồn', @user_id = 3,
    @details = N'[{"FK_Product":27,"Quantity":2,"Price":2650000},
                  {"FK_Product":27,"Quantity":2,"Price":2650000}]',
    @receipt_id = @id OUTPUT;
SELECT r.Code, p.Code AS SanPham, d.Quantity AS SoLuongDong, p.Quantity AS TonHienTai,
    dbo.fn_export_shortage_count(r.Id) AS SoDongThieu
FROM dbo.ExportReceipts r
JOIN dbo.ExportReceiptDetails d ON d.FK_ExportReceipt = r.Id
JOIN dbo.Products p ON p.Id = d.FK_Product
WHERE r.Id = @id;
```

| Code | SanPham | SoLuongDong | TonHienTai | SoDongThieu |
|---|---|---|---|---|
| PX00300 | SP0027 | 2 | 3 | 2 |
| PX00300 | SP0027 | 2 | 3 | 2 |

Phiếu đủ hàng (`PX00298`, khóa 298) và một khóa phiếu không tồn tại đều cho 0:

```sql
SELECT dbo.fn_export_shortage_count(298) AS PhieuDuHang, dbo.fn_export_shortage_count(999999) AS PhieuKhongCo;
```

| PhieuDuHang | PhieuKhongCo |
|---|---|
| 0 | 0 |

**Giải thích**

Cả hàm dựa vào `SUM(Quantity) OVER (PARTITION BY FK_Product)`. Hàm cửa sổ này giữ nguyên từng dòng chi tiết nhưng thay số lượng của dòng bằng tổng số lượng của sản phẩm đó trong cả phiếu. Sau đó mới nối với `Products` và đếm những dòng có tổng lớn hơn tồn.

Ví dụ trên cho thấy lý do. Nếu so từng dòng thì 2 không lớn hơn 3, cả hai dòng đều “đủ” và kết quả là 0, nhưng duyệt phiếu sẽ phải xuất 4 cái trong khi chỉ có 3. Tính theo tổng thì cả hai dòng được tính là thiếu nên kết quả là 2. Form trên web không cho chọn một sản phẩm hai lần, nhưng procedure và bảng chi tiết không cấm, nên hàm phải tự xử lý trường hợp này.

Kết quả 0 với khóa không tồn tại chỉ có nghĩa là không có dòng nào thiếu; nơi gọi phải tự kiểm tra phiếu có tồn tại, như `tx_export_approve` đã làm trước khi gọi hàm.
