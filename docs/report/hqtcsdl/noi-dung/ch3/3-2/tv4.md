### 3.2.4. Procedure sp_report_import_export

**Mục đích**

Lập báo cáo Nhập – Xuất – Tồn theo khoảng ngày: tồn đầu kỳ, số nhập, số xuất, tồn cuối và giá trị tồn cuối của từng sản phẩm, có thể lọc theo danh mục. Ứng dụng gọi từ `ReportController@importExport`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@from` | `DATE` | Ngày đầu kỳ |
| `@to` | `DATE` | Ngày cuối kỳ (tính cả ngày này) |
| `@category_id` | `BIGINT` | Danh mục cần xem, `NULL` là mọi danh mục |

Procedure trả về một tập kết quả gồm `ProductCode`, `ProductName`, `Unit`, `CategoryName`, `Opening`, `QtyIn`, `QtyOut`, `Closing`, `ClosingValue`.

**Mã lệnh**

{{sql:tv4/sp_report_import_export}}

**Kết quả chạy**

Báo cáo danh mục Điện thoại từ ngày 01/12 đến 22/12/2026:

```sql
EXEC dbo.sp_report_import_export @from = '2026-12-01', @to = '2026-12-22', @category_id = 1;
```

Kết quả có 9 dòng, bảng dưới là 6 dòng đầu, lược bỏ các cột `ProductName`, `Unit`, `CategoryName`:

| ProductCode | Opening | QtyIn | QtyOut | Closing | ClosingValue |
|---|---|---|---|---|---|
| SP0001 | 51 | 0 | 1 | 50 | 925000000.00 |
| SP0002 | 18 | 0 | 8 | 10 | 289000000.00 |
| SP0003 | 53 | 0 | 0 | 53 | 805600000.00 |
| SP0004 | 4 | 0 | 0 | 4 | 106000000.00 |
| SP0005 | 15 | 0 | 0 | 15 | 130500000.00 |
| SP0006 | 3 | 0 | 0 | 3 | 53700000.00 |

Procedure chỉ đọc nên không làm thay đổi dữ liệu. Nhân viên kho không được cấp quyền chạy báo cáo:

```sql
EXECUTE AS USER = 'qlkho_staff';
EXEC dbo.sp_report_import_export @from = '2026-12-01', @to = '2026-12-22', @category_id = 1;
REVERT;
```

`Msg 229: The EXECUTE permission was denied on the object 'sp_report_import_export', database 'QLKho2_bc2', schema 'dbo'.`

**Giải thích**

Cần để ý cách chia vai giữa `WHERE` và `CASE`. Mệnh đề `WHERE` chỉ chặn đầu sau (`MovementDate <= @to`), tức là lấy toàn bộ lịch sử đến cuối kỳ, vì tồn cuối bằng tổng mọi thay đổi đến hết ngày `@to`. Hai cột nhập, xuất mới giới hạn thêm `MovementDate >= @from` bên trong `SUM(CASE …)`. Nếu đưa điều kiện `>= @from` lên `WHERE`, cột `Closing` chỉ còn là chênh lệch trong kỳ, không phải số hàng đang có. Tồn đầu lấy từ `fn_opening_stock` (mục 3.3.4), và mỗi dòng đều thỏa `Opening + QtyIn - QtyOut = Closing`.

Nhập và xuất được phân theo dấu của số lượng trên thẻ kho, nên chênh lệch kiểm kê cũng nằm trong hai cột này. Đây là điểm khác với `vw_monthly_import_export`, view đó bỏ kiểm kê. Vì truy vấn đi từ thẻ kho, sản phẩm chưa từng phát sinh không xuất hiện trong báo cáo. `ClosingValue` tính theo giá nhập hiện tại, không phải giá tại thời điểm cuối kỳ. Nếu `@from` lớn hơn `@to`, procedure dời `@from` về sau `@to` một ngày để kỳ rỗng, không cho số liệu vô nghĩa.
