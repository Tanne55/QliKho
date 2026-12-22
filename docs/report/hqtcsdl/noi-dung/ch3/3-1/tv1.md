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
SELECT Code, Name, CategoryName, Quantity, MinStock, StockValue, StockStatus
FROM dbo.vw_product_list
WHERE StockStatus <> N'ok'
ORDER BY Quantity, Code;
```

Câu lệnh trả về 9 dòng, bảng dưới là 6 dòng đầu:

| Name | Quantity | MinStock | StockValue |
|---|---|---|---|
| HP Pavilion 15 | 3 | 10 | 45900000.00 |
| iPad Gen 10 64GB | 3 | 15 | 26700000.00 |
| Samsung Galaxy A55 | 4 | 20 | 34800000.00 |
| Samsung Galaxy Tab S9 | 4 | 15 | 67200000.00 |
| Tai nghe Sony WH-1000XM5 | 4 | 10 | 27200000.00 |
| Balo laptop Tomtoc 15 inch | 4 | 10 | 3800000.00 |

Cả sáu dòng đều có `StockStatus` bằng `low`.

**Giải thích**

Đoạn quan trọng nhất là hai cột cuối của câu `SELECT`. `StockValue` và `StockStatus` không được lưu trong bảng `Products` mà tính lại mỗi lần đọc. Nếu lưu thành cột, mỗi lần duyệt phiếu, kiểm kê hay đổi giá nhập đều phải cập nhật thêm hai cột này; chỉ cần sót một chỗ là danh sách hiển thị sai.

Trạng thái tồn không viết thẳng bằng `CASE` trong view mà gọi hàm `dbo.fn_stock_status` (mục 3.3.1). Trong cơ sở dữ liệu, quy tắc “thế nào là sắp hết hàng” chỉ viết ở một chỗ. Riêng model `Product` phía PHP có hàm `isLowStock` viết lại quy tắc này cho trang chi tiết sản phẩm, nên khi đổi quy tắc phải sửa cả hàm SQL lẫn hàm PHP. Vì view đã có cột `StockStatus`, ứng dụng lọc sản phẩm cần nhập thêm bằng điều kiện `StockStatus <> 'ok'` như ví dụ trên.

Phép nối với `Categories` dùng `JOIN` (inner join) vì cột `Products.FK_Category` bắt buộc có giá trị và có khóa ngoại, nên không sản phẩm nào bị mất khỏi danh sách. View cũng không có `ORDER BY`: SQL Server không cho phép sắp xếp trong view (nếu không kèm `TOP`), mỗi màn hình tự sắp xếp theo nhu cầu của mình.
