### 3.5.1. Giao tác tx_category_merge

**Mục đích**

Gộp hai danh mục bị tạo trùng: chuyển mọi sản phẩm của danh mục nguồn sang danh mục đích, sau đó xóa danh mục nguồn. Ứng dụng gọi từ `CategoryController@merge`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@from_id` | `BIGINT` | Danh mục nguồn, sẽ bị xóa |
| `@to_id` | `BIGINT` | Danh mục đích, nhận sản phẩm |
| `@moved` | `INT OUTPUT` | Trả về số sản phẩm đã chuyển |

**Mã lệnh**

{{sql:tv1/tx_category_merge}}

**Kết quả chạy**

Chuẩn bị danh mục `Tablet` (khóa 7) có 2 sản phẩm, trùng nghĩa với `Máy tính bảng` (khóa 3). Dữ liệu trước khi gộp:

```sql
SELECT c.Id, c.Name, COUNT(p.Id) AS SoSanPham
FROM dbo.Categories c LEFT JOIN dbo.Products p ON p.FK_Category = c.Id
WHERE c.Id IN (3, 7) GROUP BY c.Id, c.Name;
```

| Id | Name | SoSanPham |
|---|---|---|
| 3 | Máy tính bảng | 4 |
| 7 | Tablet | 2 |

Trường hợp bị hủy: danh mục đích 99 không tồn tại.

```sql
DECLARE @moved INT;
EXEC dbo.tx_category_merge @from_id = 7, @to_id = 99, @moved = @moved OUTPUT;
```

`Msg 50000: Danh mục không tồn tại`

Lỗi xảy ra sau `BEGIN TRAN`, nên khối `CATCH` chạy `ROLLBACK`. Chạy lại câu `SELECT` ở trên, số sản phẩm không đổi:

| Id | Name | SoSanPham |
|---|---|---|
| 3 | Máy tính bảng | 4 |
| 7 | Tablet | 2 |

Trường hợp thành công:

```sql
DECLARE @moved INT;
EXEC dbo.tx_category_merge @from_id = 7, @to_id = 3, @moved = @moved OUTPUT;
SELECT @moved AS moved;
```

| moved |
|---|
| 2 |

Dữ liệu sau khi gộp, đọc bằng cùng câu `SELECT`; danh mục 7 không còn:

| Id | Name | SoSanPham |
|---|---|---|
| 3 | Máy tính bảng | 6 |

**Giải thích**

Hai lệnh ghi phải theo thứ tự `UPDATE` rồi `DELETE`, vì khóa ngoại không cho xóa danh mục còn sản phẩm. Chỗ cần giao tác là khoảng giữa hai lệnh này: sản phẩm đã chuyển đi mà danh mục nguồn chưa xóa.

Một tình huống có thể gây lỗi ở đó là người khác vừa thêm sản phẩm mới vào danh mục nguồn. Khi thử tình huống này (chèn lệnh chờ 2 giây giữa `UPDATE` và `DELETE` trong một bản sao của procedure), lệnh `DELETE` báo lỗi 547 của khóa ngoại. Đọc lại sau đó, sản phẩm đã chuyển được trả về danh mục nguồn.

Việc trả về này là nhờ `ROLLBACK` trong khối `CATCH`. Procedure không bật `XACT_ABORT`, nên lỗi 547 chỉ hủy riêng lệnh `DELETE`; giao tác vẫn mở và lệnh `UPDATE` trước đó vẫn còn hiệu lực. Nếu quên `ROLLBACK`, giao tác treo lại và giữ khóa. Nếu `COMMIT` ở đây, sản phẩm đã đổi danh mục còn danh mục nguồn vẫn nằm lại. Khi thử một ví dụ tương tự (chuyển một sản phẩm sang danh mục mới, xóa danh mục đó thì gặp lỗi 547, rồi `COMMIT`), lệnh `UPDATE` trước đó vẫn được lưu.

Khóa `UPDLOCK, HOLDLOCK` trên hai danh mục xử lý trường hợp hai người cùng gộp một danh mục. Khi thử bằng hai phiên, phiên sau phải chờ phiên trước `COMMIT`, rồi nhận thông báo “Danh mục không tồn tại”. Phép đếm phải ra đủ 2 dòng thì mới làm tiếp, nên một câu kiểm tra dùng được cho cả nguồn và đích.

`SET @moved = @@ROWCOUNT` phải đứng ngay sau `UPDATE`, vì lệnh `DELETE` tiếp theo sẽ ghi đè giá trị của `@@ROWCOUNT`.
