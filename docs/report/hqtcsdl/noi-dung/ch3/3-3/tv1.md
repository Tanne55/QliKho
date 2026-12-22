### 3.3.1. Function fn_stock_status

**Mục đích**

Xếp loại tình trạng tồn của một sản phẩm từ số tồn và số tồn tối thiểu. View `vw_product_list` gọi hàm này để tạo cột `StockStatus`, qua đó trang sản phẩm, trang tổng quan, trang tồn kho và báo cáo tồn kho lấy trạng thái từ cùng một chỗ.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@quantity` | `INT` | Số lượng đang tồn |
| `@min_stock` | `INT` | Số lượng tồn tối thiểu |

Hàm trả về `NVARCHAR(10)`: `out` (hết hàng), `low` (dưới tồn tối thiểu) hoặc `ok` (đủ).

**Mã lệnh**

{{sql:tv1/fn_stock_status}}

**Kết quả chạy**

Gọi hàm với bốn trường hợp:

```sql
SELECT v.Quantity, v.MinStock, dbo.fn_stock_status(v.Quantity, v.MinStock) AS Status
FROM (VALUES (0, 10), (4, 20), (20, 20), (25, 20)) AS v(Quantity, MinStock);
```

| Quantity | MinStock | Status |
|---|---|---|
| 0 | 10 | out |
| 4 | 20 | low |
| 20 | 20 | ok |
| 25 | 20 | ok |

**Giải thích**

Thứ tự hai nhánh `WHEN` quyết định kết quả. `CASE` lấy nhánh đầu tiên đúng, nên điều kiện hẹp hơn (`@quantity <= 0`) phải đứng trước. Nếu đảo lại, sản phẩm có 0 cái và tồn tối thiểu 10 sẽ thỏa `0 < 10` trước và bị xếp là `low`: hàng đã hết hẳn lại hiện như hàng sắp hết. Ngược lại, sản phẩm có tồn tối thiểu bằng 0 mà hết hàng vẫn được báo `out` nhờ nhánh đầu.

Nhánh thứ hai dùng dấu `<` chứ không phải `<=`: tồn đúng bằng mức tối thiểu (dòng 20 và 20) vẫn là đủ hàng, vì mức tối thiểu là lượng được phép giữ.

Hàm chỉ tính trên hai tham số, không đọc bảng nào, nên dùng được cho từng dòng của một truy vấn như trong view. Hai cột `Quantity` và `MinStock` của `Products` đều không cho `NULL`, nên khi gọi từ view không xảy ra trường hợp so sánh với `NULL`.
