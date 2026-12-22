### 3.1.1. View vw_product_list

**Mục đích**

Cung cấp danh sách sản phẩm đã ghép sẵn tên danh mục, giá trị hàng đang tồn và trạng thái tồn. Trang sản phẩm (`ProductController@index`), trang tồn kho (`StockController@index`), trang tổng quan (`DashboardController@index`) và báo cáo tồn kho (`ReportController@inventory`) cùng đọc view này, nên giá trị tồn và trạng thái tồn trong các danh sách này được lấy từ cùng một cách tính.

**Cột trả về**

| Cột | Ý nghĩa |
|---|---|
| `Id`, `Code`, `Name`, `Unit` | Khóa, mã, tên, đơn vị tính của sản phẩm |
| `ImportPrice`, `SalePrice` | Giá nhập, giá bán |
| `Quantity`, `MinStock` | Tồn hiện tại, tồn tối thiểu |
| `FK_Category`, `CategoryName` | Khóa và tên danh mục |
| `StockValue` | Giá trị tồn, bằng `Quantity * ImportPrice` |
| `StockStatus` | `out`, `low` hoặc `ok`, do `fn_stock_status` trả về |

**Mã lệnh**

{{sql:tv1/vw_product_list}}

**Kết quả chạy**

Liệt kê các sản phẩm cần nhập thêm, sản phẩm còn ít nhất đứng trước:

```sql
SELECT Code, Quantity, MinStock, StockValue, StockStatus
FROM dbo.vw_product_list
WHERE StockStatus <> N'ok'
ORDER BY Quantity, Code;
```

Câu lệnh trả về 10 dòng, bảng dưới là 6 dòng đầu:

| Code | Quantity | MinStock | StockValue | StockStatus |
|---|---|---|---|---|
| SP0006 | 3 | 10 | 53700000.00 | low |
| SP0009 | 3 | 20 | 30600000.00 | low |
| SP0027 | 3 | 10 | 6900000.00 | low |
| SP0004 | 4 | 5 | 106000000.00 | low |
| SP0017 | 4 | 15 | 61200000.00 | low |
| SP0013 | 8 | 10 | 284000000.00 | low |

**Giải thích**

Điểm chính nằm ở hai cột cuối của câu `SELECT`. `StockValue` và `StockStatus` không được lưu trong bảng `Products` mà tính lại mỗi lần đọc. Nếu lưu thành cột, mỗi lần duyệt phiếu, kiểm kê hay đổi giá nhập đều phải cập nhật thêm hai cột này; chỉ cần sót một chỗ là danh sách hiển thị sai.

Trạng thái tồn không viết thẳng bằng `CASE` trong view mà gọi hàm `dbo.fn_stock_status` (mục 3.3.1). Trong cơ sở dữ liệu, quy tắc “thế nào là sắp hết hàng” chỉ viết ở một chỗ. Riêng model `Product` phía PHP có hàm `isLowStock` viết lại quy tắc này cho trang chi tiết sản phẩm, nên khi đổi quy tắc phải sửa cả hàm SQL lẫn hàm PHP. Vì view đã có cột `StockStatus`, ứng dụng lọc sản phẩm cần nhập thêm bằng điều kiện `StockStatus <> 'ok'` như ví dụ trên.

Phép nối với `Categories` dùng `JOIN` (inner join) vì cột `Products.FK_Category` bắt buộc có giá trị và có khóa ngoại, nên không sản phẩm nào bị mất khỏi danh sách. View cũng không có `ORDER BY`: SQL Server không cho phép sắp xếp trong view (nếu không kèm `TOP`, `OFFSET` hoặc `FOR XML`), và kể cả khi có `TOP`, thứ tự kết quả cũng không được bảo đảm. Mỗi màn hình tự sắp xếp theo nhu cầu của mình.
