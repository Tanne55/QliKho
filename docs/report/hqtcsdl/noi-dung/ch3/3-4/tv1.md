### 3.4.1. Trigger trg_products_delete

**Mục đích**

Không cho xóa sản phẩm đã có thẻ kho hoặc đã nằm trong phiếu nhập, phiếu xuất, vì xóa đi thì lịch sử kho mất sản phẩm để tham chiếu. Sản phẩm mới tạo, chưa dùng ở đâu thì vẫn xóa được. Trên web, trigger chạy khi bấm nút “Xóa” ở trang sản phẩm (`ProductController@destroy`).

**Bảng và sự kiện**

- Bảng: `Products`.
- Sự kiện: `INSTEAD OF DELETE`, chạy thay cho lệnh `DELETE`.
- Bảng ảo: `deleted`, chứa các sản phẩm mà câu lệnh định xóa.

**Mã lệnh**

{{sql:tv1/trg_products_delete}}

**Kết quả chạy**

Thêm hai sản phẩm mới `SP0044`, `SP0045` bằng `sp_product_save`; `SP0043` có sẵn và đã có thẻ kho. Dữ liệu trước khi xóa:

```sql
SELECT Code, Name,
    (SELECT COUNT(*) FROM dbo.StockMovements WHERE FK_Product = p.Id) AS SoDongTheKho
FROM dbo.Products p WHERE Code IN (N'SP0043', N'SP0044', N'SP0045');
```

| Code | Name | SoDongTheKho |
|---|---|---|
| SP0043 | Cáp mạng Cat6 hộp 305m | 18 |
| SP0044 | Giá đỡ laptop nhôm | 0 |
| SP0045 | Giá đỡ điện thoại | 0 |

Trường hợp bị từ chối: xóa cả ba sản phẩm bằng một câu lệnh.

```sql
DELETE FROM dbo.Products WHERE Code IN (N'SP0043', N'SP0044', N'SP0045');
```

`Msg 50000: Sản phẩm đã phát sinh nhập/xuất kho, không thể xóa`

Chạy lại câu `SELECT` trên, cả ba vẫn còn, kể cả hai sản phẩm chưa dùng:

| Code | Name | SoDongTheKho |
|---|---|---|
| SP0043 | Cáp mạng Cat6 hộp 305m | 18 |
| SP0044 | Giá đỡ laptop nhôm | 0 |
| SP0045 | Giá đỡ điện thoại | 0 |

Trường hợp được phép: chỉ xóa hai sản phẩm chưa phát sinh.

```sql
DELETE FROM dbo.Products WHERE Code IN (N'SP0044', N'SP0045');
```

Cùng câu `SELECT` chỉ còn trả về `SP0043`:

| Code | Name | SoDongTheKho |
|---|---|---|
| SP0043 | Cáp mạng Cat6 hộp 305m | 18 |

**Giải thích**

Trigger này phải là `INSTEAD OF`. Ba bảng `StockMovements`, `ImportReceiptDetails`, `ExportReceiptDetails` có khóa ngoại đến `Products` và không cho xóa dòng cha. `StockAdjustments` cũng có khóa ngoại, nhưng mỗi lần kiểm kê đều ghi thẻ kho nên kiểm tra `StockMovements` là đủ. Trigger `AFTER` chỉ chạy khi câu lệnh đã qua kiểm tra khóa ngoại, nên với sản phẩm đã phát sinh, nó không bao giờ có cơ hội chạy. Khi thử đổi trigger này sang `AFTER DELETE` rồi xóa `SP0043`, kết quả là lỗi 547 của khóa ngoại (trích phần đầu thông báo):

`Msg 547: The DELETE statement conflicted with the REFERENCE constraint "importreceiptdetails_fk_product_foreign".`

Dữ liệu vẫn an toàn nhờ khóa ngoại, nhưng người dùng không hiểu được thông báo. `INSTEAD OF` chạy trước bước ghi nên kiểm tra được trước và báo bằng tiếng Việt.

Vì trigger thay cho lệnh `DELETE`, nó phải tự xóa bằng câu `DELETE` ở cuối. Khi thử bỏ câu này, lệnh xóa `SP0044` không báo lỗi nhưng sản phẩm vẫn còn nguyên. Câu `DELETE` bên trong không làm trigger chạy lại lần nữa: SQL Server không gọi lại trigger `INSTEAD OF` cho lệnh do chính nó thực hiện trên cùng bảng.

Trigger lấy danh sách cần xóa từ cả bảng `deleted` bằng `EXISTS` và `IN`, nên đúng khi xóa một hay nhiều dòng. Chỉ một dòng vi phạm là cả câu lệnh bị từ chối, như ví dụ ba sản phẩm ở trên.
