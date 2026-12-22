### 3.1.4. View vw_monthly_import_export

**Mục đích**

Tổng hợp mỗi tháng một dòng gồm giá trị nhập, giá trị xuất, số lượng nhập và số lượng xuất. Trang tổng quan (`DashboardController@index`, hàm `monthly`) đọc view này để hiển thị số liệu sáu tháng gần nhất.

**Cột trả về**

| Cột | Ý nghĩa |
|---|---|
| `Month` | Tháng dạng `yyyy-MM` |
| `ImportValue` | Tổng tiền các phiếu nhập đã duyệt trong tháng |
| `ExportValue` | Tổng tiền các phiếu xuất đã duyệt trong tháng |
| `ImportQuantity` | Số lượng hàng nhập theo thẻ kho |
| `ExportQuantity` | Số lượng hàng xuất theo thẻ kho |

**Mã lệnh**

{{sql:tv4/vw_monthly_import_export}}

**Kết quả chạy**

```sql
SELECT TOP (6) Month, ImportValue, ExportValue, ImportQuantity, ExportQuantity
FROM dbo.vw_monthly_import_export
ORDER BY Month DESC;
```

| Month | ImportValue | ExportValue | ImportQuantity | ExportQuantity |
|---|---|---|---|---|
| 2026-12 | 1549720000.00 | 2965370000.00 | 332 | 281 |
| 2026-11 | 8407950000.00 | 7594650000.00 | 585 | 629 |
| 2026-10 | 7820810000.00 | 9857480000.00 | 904 | 777 |
| 2026-09 | 6712680000.00 | 9571650000.00 | 835 | 819 |
| 2026-08 | 3537900000.00 | 8946010000.00 | 335 | 765 |
| 2026-07 | 3958350000.00 | 12066120000.00 | 367 | 1051 |

**Giải thích**

Cả view xoay quanh truy vấn con ghép ba nguồn bằng `UNION ALL`. Giá trị nằm ở đầu phiếu (`TotalAmount`), còn số lượng nằm ở thẻ kho `StockMovements`. Mỗi nhánh chỉ điền phần mình có và đặt 0 vào các cột còn lại, sau đó `GROUP BY Month` cộng tất cả lại.

Không nối phiếu với thẻ kho bằng `JOIN` vì một phiếu có nhiều dòng thẻ kho, nên `TotalAmount` sẽ bị cộng lặp theo số dòng. Phải dùng `UNION ALL` chứ không phải `UNION`: `UNION` loại các dòng trùng nhau, nên hai phiếu cùng tháng có cùng tổng tiền sẽ chỉ được tính một lần.

Hai nhánh đầu chỉ lấy phiếu có `Status = N'approved'` vì phiếu nháp và phiếu hủy không làm thay đổi kho. Nhánh thẻ kho lọc `Type IN (N'import', N'export')`, tức là bỏ chênh lệch do kiểm kê (`adjust`): kiểm kê sửa số tồn cho đúng thực tế, không phải mua vào hay bán ra. Cột `Month` dùng kiểu chuỗi `yyyy-MM` (`CONVERT` kiểu 126) nên sắp xếp theo chuỗi cũng đúng thứ tự thời gian. Tháng không có phát sinh thì không có dòng; ứng dụng tự điền số 0 cho tháng đó.
