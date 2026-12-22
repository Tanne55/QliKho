# projectQLKho2 – Quản lý kho (bản MVC giống projectQLSV)

Laravel 9 + SQL Server 2022. Viết lại từ projectQLKho nhưng **không dùng API**: resource controller trả về `view()` hoặc
`redirect()->route(...)->with('success', ...)`, giao diện Blade + Bootstrap 5.3.8 (CDN), gần như không JS
(chỉ `confirm()` khi xóa/duyệt và `window.print()`). Một kho duy nhất, không có chuyển kho.

## Cài đặt & chạy

Các lệnh chạy trong thư mục gốc của dự án (chỗ có file `artisan`).

1. Cài phần mềm nền:
   - PHP 8.0 (XAMPP) và [Composer](https://getcomposer.org/).
   - SQL Server 2022, kèm công cụ `sqlcmd` (hoặc SSMS để chạy câu lệnh ở bước 4).
   - Microsoft ODBC Driver 17 hoặc 18 for SQL Server (`pdo_sqlsrv` cần driver này để kết nối).
   - Driver PHP `pdo_sqlsrv` 5.11.1: chép `php_pdo_sqlsrv_80_ts_x64.dll`, `php_sqlsrv_80_ts_x64.dll` vào `C:\xampp\php\ext`,
     thêm vào `php.ini` rồi kiểm tra bằng `php -m` (phải thấy `pdo_sqlsrv`):
     ```
     extension=php_sqlsrv_80_ts_x64.dll
     extension=php_pdo_sqlsrv_80_ts_x64.dll
     ```
2. Cài thư viện PHP và tạo file cấu hình (`vendor/` và `.env` không nằm trong git):
   ```
   composer install
   copy .env.example .env
   php artisan key:generate
   ```
3. Kiểm tra phần `DB_...` trong `.env`. Giá trị có sẵn dùng cho instance mặc định `localhost`, cổng 1433, database `QLKho2`;
   `DB_USERNAME` / `DB_PASSWORD` để trống = Windows Authentication; `DB_TRUST_SERVER_CERTIFICATE=true` vì SQL Server cài
   trên máy dùng chứng chỉ tự ký.

   Nếu SQL Server cài dạng **named instance** (vd. `SQLEXPRESS`): ghi tên instance vào `DB_HOST`, để trống `DB_PORT`, bật dịch vụ
   **SQL Server Browser**, và dùng đúng tên đó trong `sqlcmd -S` ở bước 4:
   ```
   DB_HOST=localhost\SQLEXPRESS
   DB_PORT=
   ```
4. Tạo 2 database (named instance: thay `localhost` bằng `localhost\SQLEXPRESS`):
   ```
   sqlcmd -S localhost -E -C -Q "CREATE DATABASE QLKho2 COLLATE Vietnamese_100_CI_AS; CREATE DATABASE QLKho2_test COLLATE Vietnamese_100_CI_AS"
   ```
5. Tạo bảng, đối tượng CSDL, database role + dữ liệu mẫu (6 tháng phiếu nhập/xuất). Lệnh này xóa mọi bảng đang có trong
   `QLKho2`. Tài khoản Windows chạy lệnh cần quyền tạo đối tượng, role, user và `EXECUTE AS` (vd. `db_owner`):
   ```
   php artisan migrate:fresh --seed
   ```
6. Chạy server rồi mở http://127.0.0.1:8002
   ```
   php artisan serve --port=8002
   ```
7. Chạy test (database `QLKho2_test`, cấu hình trong `phpunit.xml`; không đụng dữ liệu của `QLKho2`):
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

## Đóng gói bài nộp

Làm lần lượt theo thứ tự dưới đây, các lệnh chạy trong thư mục gốc. Cần làm xong phần "Cài đặt & chạy", có thêm Python 3 với
thư viện `python-docx` (`pip install python-docx`) và Microsoft Word.

1. Điền **toàn bộ** `docs/report/hqtcsdl/thong-tin-nhom.json`: `ma_nhom`, `ma_lop`, và `ma_sv`, `ho_ten` của cả 5 thành viên.
   Còn thiếu mục nào thì bước 5 dừng.
2. Tạo dữ liệu cho hai bảng còn trống (phiếu kiểm kê và nhật ký tài khoản). Chạy server, mở web và đăng nhập `admin@qlkho.test`:
   - Vào **Tồn kho**, mở một sản phẩm, nhập số lượng thực tế khác số tồn và lý do kiểm kê rồi bấm **Kiểm kê** (làm 1–2 lần).
   - Vào **Người dùng**, đổi vai trò hoặc khóa rồi mở khóa một tài khoản phụ (không phải 3 tài khoản mẫu ở bảng trên).

   Không thêm hay gộp sản phẩm, danh mục để số liệu trong báo cáo vẫn đúng. Sau bước này không chạy lại
   `php artisan migrate:fresh`, vì lệnh đó xóa dữ liệu vừa tạo.
3. Commit mọi thay đổi (thư mục `nop/` không nằm trong git).
4. Xuất code CSDL (bảng và dữ liệu, lấy từ database `QLKho2`, chỉ đọc database):

   ```
   powershell -ExecutionPolicy Bypass -File tools\xuat_csdl.ps1
   ```

   Lệnh tạo `nop/<Mã nhóm>_<Mã lớp>_CSDL.sql` (tham số khác: `-Database`, `-OutDir`, `-Server localhost\SQLEXPRESS`).
   Tệp không chứa `remember_token` và dữ liệu của `personal_access_tokens`, `password_resets`, `failed_jobs`. Trên máy khác:
   tạo database trống collation `Vietnamese_100_CI_AS`, chạy `_CSDL.sql` rồi `_DoiTuongCSDL.sql`
   (bằng `sqlcmd` thì thêm `-x`).
5. Tạo báo cáo Word và PDF. Trước khi chạy, đóng Word và tệp PDF của báo cáo nếu đang mở. Lệnh đầu ghép tệp `.docx`, lệnh
   sau mở bằng Word để cập nhật mục lục và xuất PDF. Thay `<Mã nhóm>_<Mã lớp>` bằng mã đã điền ở bước 1:

   ```
   python docs/report/scripts/build_hqtcsdl.py --nop nop
   powershell -ExecutionPolicy Bypass -File docs\report\scripts\word_finalize.ps1 "nop\<Mã nhóm>_<Mã lớp>_BaoCao.docx" "nop\<Mã nhóm>_<Mã lớp>_BaoCao.pdf"
   ```

6. Đóng gói, chạy sau cùng:

   ```
   powershell -ExecutionPolicy Bypass -File tools\dong_goi.ps1
   ```

   `dong_goi.ps1` tạo `<Mã nhóm>_<Mã lớp>_CodeUngDung.zip` (mã nguồn của commit hiện tại) và `_DoiTuongCSDL.sql` trong `nop/`
   (muốn thư mục khác thì ghi thêm đường dẫn ở cuối lệnh, và dùng cùng thư mục đó ở bước 4 và 5), rồi kiểm tra đủ 5 tệp nộp.
   Tệp nào còn thiếu thì script báo cách tạo.

## Tài liệu

- [docs/MODULES.md](docs/MODULES.md): mô tả 5 module (luồng xử lý, file liên quan, ma trận quyền, danh sách route).
- [docs/DATABASE_OBJECTS.md](docs/DATABASE_OBJECTS.md): view / function / procedure / trigger / transaction theo thành viên,
  phân quyền ở SQL Server, kịch bản demo SSMS.
- Báo cáo **cũ** (`BaoCao_QLKho2.docx` / `.pdf`, viết cho phiên bản chạy MySQL trước đây, không mô tả các đối tượng
  SQL Server và phân quyền hiện tại) không nằm trong gói nộp.

## Cấu trúc

```
routes/web.php                       Route::resource + middleware 'auth' và 'role:...'
                                     (nhóm admin/manager khai báo trước để /x/create không bị /x/{id} bắt)
app/Http/Middleware/CheckRole.php    'role:admin,manager' → abort(403)
app/Http/Controllers/*               Auth, Dashboard, Category, Supplier, Customer, Product, Stock,
                                     ImportReceipt, ExportReceipt, Report, User, AuditLog
app/Services/StockService.php        lưu / xóa / duyệt / hủy phiếu bằng cách gọi procedure
app/Database/                        SqlObjectLoader (nạp database/sql), Procedure (gọi procedure), DbSecurity (phân quyền)
app/Http/Middleware/UseDatabaseRole  EXECUTE AS USER theo vai trò cho mỗi request, đăng xuất tài khoản bị khóa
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
| `DB_ROLE_SWITCH` (`.env`) | Mặc định `true`; `false` = không `EXECUTE AS`, truy vấn chạy bằng tài khoản kết nối (tài khoản bị khóa vẫn bị đăng xuất) |
