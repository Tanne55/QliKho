### 3.2.1. Procedure sp_product_save

**Mục đích**

Thêm mới hoặc sửa một sản phẩm. Trước khi ghi, procedure kiểm tra mã trùng, giá âm và danh mục không tồn tại; trường hợp sửa một sản phẩm không tồn tại được phát hiện ngay sau lệnh `UPDATE` bằng `@@ROWCOUNT = 0`. Ứng dụng gọi từ `ProductController@store` và `ProductController@update`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@id` | `BIGINT` | `NULL` là thêm mới, có giá trị là sửa sản phẩm đó |
| `@code` | `NVARCHAR(30)` | Mã sản phẩm, không được trùng |
| `@name` | `NVARCHAR(200)` | Tên sản phẩm |
| `@unit` | `NVARCHAR(30)` | Đơn vị tính |
| `@import_price` | `DECIMAL(15,2)` | Giá nhập, không âm |
| `@sale_price` | `DECIMAL(15,2)` | Giá bán, không âm |
| `@min_stock` | `INT` | Tồn tối thiểu |
| `@description` | `NVARCHAR(MAX)` | Mô tả, có thể `NULL` |
| `@category_id` | `BIGINT` | Danh mục của sản phẩm |
| `@product_id` | `BIGINT OUTPUT` | Trả về khóa của sản phẩm vừa thêm hoặc sửa |

**Mã lệnh**

{{sql:tv1/sp_product_save}}

**Kết quả chạy**

Trước khi gọi, bảng `Products` chưa có mã `SP0044`:

```sql
SELECT COUNT(*) AS SoSanPham, SUM(CASE WHEN Code = N'SP0044' THEN 1 ELSE 0 END) AS CoSP0044
FROM dbo.Products;
```

| SoSanPham | CoSP0044 |
|---|---|
| 43 | 0 |

Thêm sản phẩm mới:

```sql
DECLARE @product_id BIGINT;
EXEC dbo.sp_product_save
    @id = NULL, @code = N'SP0044', @name = N'Webcam Logitech C922', @unit = N'Cái',
    @import_price = 1850000, @sale_price = 2130000, @min_stock = 5,
    @description = NULL, @category_id = 5, @product_id = @product_id OUTPUT;
SELECT @product_id AS product_id;
```

Procedure trả về `product_id` bằng 44. Đọc lại dòng vừa thêm:

```sql
SELECT Code, Name, Quantity, ImportPrice, SalePrice
FROM dbo.Products WHERE Code = N'SP0044';
```

| Code | Name | Quantity | ImportPrice | SalePrice |
|---|---|---|---|---|
| SP0044 | Webcam Logitech C922 | 0 | 1850000.00 | 2130000.00 |

Thêm lần nữa với cùng mã thì bị từ chối:

```sql
DECLARE @product_id BIGINT;
EXEC dbo.sp_product_save
    @id = NULL, @code = N'SP0044', @name = N'Webcam khác', @unit = N'Cái',
    @import_price = 900000, @sale_price = 1100000, @min_stock = 5,
    @description = NULL, @category_id = 5, @product_id = @product_id OUTPUT;
```

`Msg 50000: Mã sản phẩm SP0044 đã tồn tại`

**Giải thích**

Đoạn quan trọng nhất là điều kiện kiểm tra trùng mã: `WHERE Code = @code AND Id IS DISTINCT FROM @id`. Một câu điều kiện này phải đúng cho cả hai trường hợp. Khi sửa, nó bỏ qua chính sản phẩm đang sửa, nên giữ nguyên mã cũ vẫn lưu được. Khi thêm mới, `@id` là `NULL`.

`IS DISTINCT FROM` (có từ SQL Server 2022) coi `NULL` là một giá trị để so sánh, nên mọi sản phẩm đều “khác” `NULL` và mã trùng bị phát hiện. Nếu viết `Id <> @id`, phép so sánh với `NULL` cho kết quả không xác định, không dòng nào thỏa mãn và phép kiểm tra trùng mã mất tác dụng khi thêm mới. Lúc đó chỉ còn ràng buộc `UNIQUE` của cột `Code` chặn lại bằng một thông báo tiếng Anh khó hiểu.

Kết quả chạy còn cho thấy `Quantity` của sản phẩm mới là 0. Procedure không nhận tham số tồn kho và không ghi cột này ở cả hai nhánh: số tồn chỉ thay đổi khi duyệt phiếu hoặc kiểm kê, nhờ đó thẻ kho luôn giải thích được con số tồn.
