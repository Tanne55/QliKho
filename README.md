# projectQLKho2 – Quản lý kho (bản MVC giống projectQLSV)

Laravel 9 + SQL Server 2022. Viết lại từ projectQLKho nhưng **không dùng API**: resource controller trả về `view()` hoặc
`redirect()->route(...)->with('success', ...)`, giao diện Blade + Bootstrap 5.3.8 (CDN), gần như không JS
(chỉ `confirm()` khi xóa/duyệt và `window.print()`). Một kho duy nhất, không có chuyển kho.

## Cài đặt & chạy

1. SQL Server 2022 (instance mặc định `localhost`, cổng 1433) + driver PHP `pdo_sqlsrv` 5.11.1 cho PHP 8.0
   (`php_pdo_sqlsrv_80_ts_x64.dll`, `php_sqlsrv_80_ts_x64.dll` trong `C:\xampp\php\ext`, bật trong `php.ini`).
   `.env`: `DB_CONNECTION=sqlsrv`, `DB_DATABASE=QLKho2`, `DB_USERNAME`/`DB_PASSWORD` để trống = Windows Authentication,
   `DB_TRUST_SERVER_CERTIFICATE=true`. Tạo 2 database:
   ```
   sqlcmd -S localhost -E -C -Q "CREATE DATABASE QLKho2 COLLATE Vietnamese_100_CI_AS; CREATE DATABASE QLKho2_test COLLATE Vietnamese_100_CI_AS"
   ```
2. Tạo bảng, đối tượng CSDL, database role + dữ liệu mẫu (6 tháng phiếu nhập/xuất). Tài khoản Windows chạy lệnh cần
   quyền tạo đối tượng, role, user và `EXECUTE AS` (vd. `db_owner`):
   ```
   php artisan migrate:fresh --seed
   ```
3. Chạy server rồi mở http://127.0.0.1:8002
   ```
   php artisan serve --port=8002
   ```
4. Chạy test (database `QLKho2_test`, cấu hình trong `phpunit.xml`):
   ```
   php artisan test
   ```

### Tài khoản mẫu (mật khẩu: `password`)

| Email | Vai trò | Quyền |
|---|---|---|
| admin@qlkho.test | Quản trị viên | Toàn quyền + quản lý người dùng, xem nhật ký tài khoản |
| manager@qlkho.test | Quản lý kho | Thêm/sửa/xóa danh mục, NCC, KH, sản phẩm; gộp danh mục; kiểm kê; sửa/xóa mọi phiếu nháp; duyệt/hủy phiếu; báo cáo |
| staff@qlkho.test | Nhân viên kho | Xem dữ liệu, tồn kho; tạo phiếu; sửa/xóa phiếu nháp của mình |

Đăng ký mới (`/register`) mặc định là Nhân viên kho. Không đủ quyền → trang `errors/403`.

## Tài liệu

- [docs/MODULES.md](docs/MODULES.md): mô tả 5 module (luồng xử lý, file liên quan, ma trận quyền, danh sách route).
- [docs/DATABASE_OBJECTS.md](docs/DATABASE_OBJECTS.md): view / function / procedure / trigger / transaction theo thành viên,
  phân quyền ở SQL Server, kịch bản demo SSMS.
- [docs/report/BaoCao_QLKho2.docx](docs/report/BaoCao_QLKho2.docx) / [.pdf](docs/report/BaoCao_QLKho2.pdf): báo cáo bài tập lớn.
- Sinh lại báo cáo (cần server đang chạy ở cổng 8002, Python có `python-docx`, `matplotlib`, Microsoft Word để cập nhật mục lục và xuất PDF):
  ```
  php vendor/bin/phpunit --log-junit junit.xml
  php docs/report/scripts/export_data.php . data.json
  python docs/report/scripts/screenshots.py http://127.0.0.1:8002 docs/report/img
  python docs/report/scripts/charts.py data.json junit.xml docs/report/img
  python docs/report/scripts/build_report.py . data.json docs/report/BaoCao_QLKho2.docx
  powershell -File docs/report/scripts/word_finalize.ps1 -Docx <đường dẫn tuyệt đối .docx> -Pdf <đường dẫn tuyệt đối .pdf>
  ```
  (chạy `php artisan test` sẽ làm mới `QLKho2_test`, không đụng dữ liệu mẫu của `QLKho2`)

## Cấu trúc

```
routes/web.php                       Route::resource + middleware 'auth' và 'role:...'
                                     (nhóm admin/manager khai báo trước để /x/create không bị /x/{id} bắt)
app/Http/Middleware/CheckRole.php    'role:admin,manager' → abort(403)
app/Http/Controllers/*               Auth, Dashboard, Category, Supplier, Customer, Product, Stock,
                                     ImportReceipt, ExportReceipt, Report, User, AuditLog
app/Services/StockService.php        lưu / xóa / duyệt / hủy phiếu bằng cách gọi procedure
app/Database/                        SqlObjectLoader (nạp database/sql), Procedure (gọi procedure), DbSecurity (phân quyền)
app/Http/Middleware/UseDatabaseRole  EXECUTE AS USER theo vai trò cho mỗi request
database/sql/tv1..tv5, shared/       mỗi file một view / function / procedure / trigger
app/Exceptions/BusinessException.php lỗi nghiệp vụ → Handler quay lại trang trước với session('error')
resources/views/layouts/master       navbar theo role + thông báo success / error / lỗi validate
resources/views/<module>/            index, create, edit, show (giống students/* của QLSV)
resources/views/imports|exports/     details.blade.php = 5 dòng sản phẩm cố định (dòng trống bị bỏ qua,
                                     đơn giá trống = giá nhập / giá bán của sản phẩm)
resources/views/reports/             tồn kho, nhập-xuất-tồn, thẻ kho, top sản phẩm; ?export=csv tải CSV, nút In để lưu PDF
lang/vi/validation.php               thông báo validate tiếng Việt
```

## Cơ sở dữ liệu

| Bảng | Ghi chú |
|---|---|
| Roles | admin / manager / staff |
| users | bảng mặc định Laravel + FK_Role, Phone, IsActive |
| Categories, Suppliers, Customers | danh mục |
| Products | sản phẩm, `Quantity` = tồn hiện tại (chỉ thay đổi khi duyệt phiếu hoặc kiểm kê) |
| ImportReceipts / ImportReceiptDetails | phiếu nhập |
| ExportReceipts / ExportReceiptDetails | phiếu xuất |
| StockMovements | thẻ kho: mỗi lần nhập/xuất/kiểm kê 1 dòng, BalanceAfter = tồn sau giao dịch |
| StockAdjustments | phiếu kiểm kê: tồn cũ, tồn mới, lý do |
| AuditLogs | nhật ký thay đổi tài khoản |

Phiếu: `draft` (nháp) → `approved` (đã duyệt, đã tác động tồn) hoặc `cancelled` (đã hủy). Chỉ phiếu nháp được sửa/xóa.

### Đối tượng CSDL và phân quyền

Tồn kho, thẻ kho và trạng thái phiếu do procedure / trigger của SQL Server xử lý; mỗi request chạy dưới database user
theo vai trò nên SQL Server tự chặn thao tác trái quyền. Chi tiết: [docs/DATABASE_OBJECTS.md](docs/DATABASE_OBJECTS.md).

| Lệnh / biến | Tác dụng |
|---|---|
| `php artisan db:objects` | Nạp lại `database/sql/**.sql` và cấp lại quyền (sau khi sửa file `.sql`) |
| `php artisan db:export-objects storage/app/doi-tuong.sql` | Gộp mọi đối tượng và lệnh phân quyền thành một file chạy được trong SSMS |
| `DB_ROLE_SWITCH` (`.env`) | Mặc định `true`; `false` = không `EXECUTE AS`, truy vấn chạy bằng tài khoản kết nối |
