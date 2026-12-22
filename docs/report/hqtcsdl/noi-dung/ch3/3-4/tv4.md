### 3.4.4. Trigger trg_products_update

**Mục đích**

Bảo đảm tồn kho không bao giờ âm, dù số tồn bị thay đổi bởi duyệt phiếu, kiểm kê hay một lệnh `UPDATE` viết tay. Trên web, thông báo của trigger này hiện ra khi nhập số kiểm kê âm (`StockController@adjust`).

**Bảng và sự kiện**

- Bảng: `Products`.
- Sự kiện: `AFTER UPDATE`.
- Bảng ảo: `inserted`, chứa số tồn mới của các sản phẩm bị sửa.

**Mã lệnh**

{{sql:tv4/trg_products_update}}

**Kết quả chạy**

Thử trên 5 sản phẩm của danh mục Màn hình (`FK_Category = 4`). Số tồn trước khi thử:

```sql
SELECT Code, Name, Quantity FROM dbo.Products
WHERE FK_Category = 4 ORDER BY Code;
```

| Code | Name | Quantity |
|---|---|---|
| SP0023 | Dell UltraSharp U2424H 24 inch | 125 |
| SP0024 | LG 27UP850 27 inch 4K | 87 |
| SP0025 | Samsung Odyssey G5 27 inch | 82 |
| SP0026 | Asus ProArt PA248QV | 86 |
| SP0027 | ViewSonic VA2432 | 3 |

Trường hợp bị từ chối: trừ mỗi sản phẩm 5 chiếc. Bốn sản phẩm đủ hàng, riêng `SP0027` sẽ còn -2.

```sql
UPDATE dbo.Products SET Quantity = Quantity - 5
WHERE FK_Category = 4;
```

`Msg 50000: Tồn kho không được âm`

Chạy lại câu `SELECT` trên, cả 5 sản phẩm giữ nguyên số tồn, kể cả bốn sản phẩm đủ hàng:

| Code | Name | Quantity |
|---|---|---|
| SP0023 | Dell UltraSharp U2424H 24 inch | 125 |
| SP0024 | LG 27UP850 27 inch 4K | 87 |
| SP0025 | Samsung Odyssey G5 27 inch | 82 |
| SP0026 | Asus ProArt PA248QV | 86 |
| SP0027 | ViewSonic VA2432 | 3 |

Trường hợp được phép: trừ mỗi sản phẩm 3 chiếc, `SP0027` vừa về 0.

```sql
BEGIN TRAN;

UPDATE dbo.Products SET Quantity = Quantity - 3
WHERE FK_Category = 4;

SELECT Code, Name, Quantity FROM dbo.Products
WHERE FK_Category = 4 ORDER BY Code;

ROLLBACK;
```

| Code | Name | Quantity |
|---|---|---|
| SP0023 | Dell UltraSharp U2424H 24 inch | 122 |
| SP0024 | LG 27UP850 27 inch 4K | 84 |
| SP0025 | Samsung Odyssey G5 27 inch | 79 |
| SP0026 | Asus ProArt PA248QV | 83 |
| SP0027 | ViewSonic VA2432 | 0 |

**Giải thích**

Cả trigger chỉ có một điều kiện: trong `inserted` có dòng nào `Quantity < 0` hay không. Câu lệnh viết `Quantity - 5` hay gán thẳng một con số thì `inserted` đều chứa số tồn mới, nên chỉ cần so sánh với 0.

Trigger không xét `INSERT`: không role nào được `INSERT` thẳng vào `Products`, và `sp_product_save` tạo sản phẩm với tồn 0.

Trigger dùng `AFTER` vì chỉ cần kiểm tra kết quả rồi cho qua hoặc hủy. Nếu dùng `INSTEAD OF`, trigger phải tự ghi lại mọi cột của `Products`; sau này thêm cột mà quên sửa trigger thì cột đó không bao giờ được cập nhật.

`EXISTS` xét tất cả các dòng. Khi thử thay bằng cách đọc một dòng vào biến (`SELECT @q = Quantity FROM inserted`), lệnh trừ 5 chiếc ở trên chạy không báo lỗi và `SP0027` thành -2, vì biến đã nhận giá trị của một sản phẩm khác còn đủ hàng.

Quy tắc này cũng viết được bằng ràng buộc `CHECK (Quantity >= 0)`. Khi thử tắt trigger và thêm ràng buộc này, SQL Server báo lỗi 547 bằng tiếng Anh. Với lỗi ràng buộc, `Handler` của ứng dụng chỉ hiện một câu chung. Trigger dùng mã 50000 như các lỗi nghiệp vụ khác nên ứng dụng hiện được nguyên văn “Tồn kho không được âm”.
