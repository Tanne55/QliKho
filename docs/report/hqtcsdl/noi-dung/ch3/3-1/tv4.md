### 3.1.4. View vw_monthly_import_export

**Mục đích**

Tổng hợp mỗi tháng một dòng gồm giá trị nhập, giá trị xuất, số lượng nhập và số lượng xuất. Trang tổng quan (`DashboardController@index`, hàm `monthly`) đọc view này để vẽ số liệu sáu tháng gần nhất.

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
| 2026-12 | 3611600000.00 | 3437850000.00 | 389 | 349 |
| 2026-11 | 8422790000.00 | 6511700000.00 | 699 | 561 |
| 2026-10 | 3152050000.00 | 7805020000.00 | 531 | 600 |
| 2026-09 | 5811800000.00 | 7423590000.00 | 504 | 593 |
| 2026-08 | 7094900000.00 | 9081700000.00 | 598 | 725 |
| 2026-07 | 7341160000.00 | 10944030000.00 | 665 | 936 |

**Giải thích**

Đoạn quan trọng nhất là truy vấn con ghép ba nguồn bằng `UNION ALL`. Giá trị nằm ở đầu phiếu (`TotalAmount`), còn số lượng nằm ở thẻ kho `StockMovements`. Mỗi nhánh chỉ điền phần mình có và đặt 0 vào các cột còn lại, sau đó `GROUP BY Month` cộng tất cả lại.

Không nối phiếu với thẻ kho bằng `JOIN` vì một phiếu có nhiều dòng thẻ kho, nên `TotalAmount` sẽ bị cộng lặp theo số dòng. Phải dùng `UNION ALL` chứ không phải `UNION`: `UNION` loại các dòng trùng nhau, nên hai phiếu cùng tháng có cùng tổng tiền sẽ chỉ được tính một lần.

Hai nhánh đầu chỉ lấy phiếu có `Status = N'approved'` vì phiếu nháp và phiếu hủy không làm thay đổi kho. Nhánh thẻ kho lọc `Type IN (N'import', N'export')`, tức là bỏ chênh lệch do kiểm kê (`adjust`): kiểm kê sửa số tồn cho đúng thực tế, không phải mua vào hay bán ra. Cột `Month` dùng kiểu chuỗi `yyyy-MM` (`CONVERT` kiểu 126) nên sắp xếp theo chuỗi cũng đúng thứ tự thời gian. Tháng không có phát sinh thì không có dòng; ứng dụng tự điền số 0 cho tháng đó.
