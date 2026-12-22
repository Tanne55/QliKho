# Tài liệu module – projectQLKho2

Tài liệu mô tả 5 module của hệ thống Quản lý kho bản 2 (QLKho2): luồng xử lý, các file liên quan và vai trò từng file.
Bản 2 viết lại projectQLKho theo cấu trúc **projectQLSV** (MVC truyền thống): không có API, controller trả về view hoặc redirect, một kho duy nhất.

| # | Module | Tóm tắt |
|---|--------|---------|
| 1 | [UI/UX Frontend](#1-module-uiux-frontend) | Blade + Bootstrap, form HTML gửi thẳng tới controller, gần như không JS |
| 2 | [Đăng nhập / Đăng ký / Đổi mật khẩu / Phân quyền](#2-module-đăng-nhập--đăng-ký--đổi-mật-khẩu--phân-quyền) | Session auth, 3 role, middleware `role:` |
| 3 | [Thống kê – Báo cáo](#3-module-thống-kê--báo-cáo) | Tổng quan, tồn kho, 4 báo cáo, xuất CSV / In PDF |
| 4 | [CRUD danh mục](#4-module-crud-danh-mục) | Sản phẩm, danh mục, nhà cung cấp, khách hàng, người dùng |
| 5 | [Nghiệp vụ Nhập – Xuất](#5-luồng-nghiệp-vụ-chính-nhập--xuất) | Phiếu nháp → duyệt → cập nhật tồn + thẻ kho |

Danh sách view / function / procedure / trigger, ma trận quyền ở tầng CSDL và kịch bản demo SSMS:
[DATABASE_OBJECTS.md](DATABASE_OBJECTS.md).

---

## 0. Tổng quan kiến trúc

- **Backend:** Laravel 9 (PHP 8.0), mô hình MVC. Xác thực bằng **session** (`Auth::attempt`, cookie `laravel_session`), có CSRF token trong mọi form.
- **Frontend:** Blade render đầy đủ dữ liệu ngay trên server, Bootstrap 5.3.8 qua CDN. Không dùng `fetch`, không có thư mục `public/js`.
- **CSDL:** SQL Server 2022 `QLKho2` (test dùng `QLKho2_test`). Bảng đặt tên PascalCase, khóa chính `Id`, khóa ngoại `FK_xxx`, timestamp `CreatedAt/UpdatedAt` (riêng bảng `users` giữ mặc định Laravel + thêm `FK_Role`, `Phone`, `IsActive`).
- **Xử lý trong CSDL:** tồn kho, thẻ kho và trạng thái phiếu do procedure / trigger trong [database/sql/](../database/sql/) thực hiện; PHP chỉ truyền tham số. Danh sách sản phẩm, tồn kho, phiếu và người dùng đọc từ view. Bảng `StockAdjustments` (phiếu kiểm kê) và `AuditLogs` (nhật ký tài khoản) phục vụ các đối tượng này.
- **Phân quyền 2 tầng:** middleware `role:` của Laravel và database role của SQL Server (`EXECUTE AS USER`).
- **Một kho:** không có bảng `Warehouses`, `Stocks`, `Transfers`. Tồn hiện tại nằm ở cột `Products.Quantity`.
- **Kết quả trả về:** thành công → `redirect()->route(...)->with('success', '...')`; lỗi nghiệp vụ → `back()->with('error', '...')`; lỗi validate → Laravel tự quay lại form kèm `$errors` và `old()`.

### Luồng request chung

```mermaid
flowchart LR
    A[Trình duyệt mở /products<br/>hoặc submit form] --> B[routes/web.php<br/>Route::resource]
    B --> C{auth}
    C -- chưa đăng nhập --> L[redirect /login]
    C -- đã đăng nhập --> U[UseDatabaseRole<br/>EXECUTE AS USER theo vai trò]
    U --> K{role:admin,manager}
    K -- sai quyền --> X[abort 403<br/>errors/403.blade.php]
    K -- hợp lệ --> G[Controller<br/>validate]
    G --> H[StockService / Procedure::call<br/>EXEC procedure]
    G --> I[Model Eloquent / DB<br/>bảng và view]
    H --> D[(SQL Server<br/>procedure + trigger)]
    I --> D
    D --> V{GET hay POST?}
    V -- GET --> R[return view<br/>Blade render bảng]
    V -- POST/PUT/DELETE --> S[redirect + with success]
    D -. THROW 50000 .-> E[BusinessException<br/>Handler: back with error]
```

### File hạ tầng dùng chung

| File | Vai trò |
|------|---------|
| [routes/web.php](../routes/web.php) | Toàn bộ route. Nhóm `guest` (login, register), nhóm `auth`, trong đó nhóm `role:admin` và `role:admin,manager` **khai báo trước** nhóm xem chung để `/products/create` không bị route `/products/{product}` (show) bắt mất. |
| [routes/api.php](../routes/api.php) | Để trống (bản này không dùng API). |
| [app/Exceptions/Handler.php](../app/Exceptions/Handler.php) | `BusinessException` → quay lại trang trước với `session('error')` và giữ dữ liệu đã nhập; `QueryException` mang lỗi 50000 (trigger chặn câu lệnh Eloquent) cũng báo đúng thông báo đó; lỗi khóa ngoại / unique SQL 23000 → "Không thể thực hiện vì dữ liệu đang được sử dụng ở nơi khác". |
| [app/Exceptions/BusinessException.php](../app/Exceptions/BusinessException.php) | Exception cho lỗi nghiệp vụ (không đủ tồn, phiếu không còn nháp…). |
| [app/Database/Procedure.php](../app/Database/Procedure.php) | Gọi procedure / function (kể cả tham số `OUTPUT`); đổi `THROW 50000` thành `BusinessException`; riêng `Procedure::call` từ chối chạy trong `DB::transaction`. |
| [app/Database/SqlObjectLoader.php](../app/Database/SqlObjectLoader.php) | Nạp `database/sql/**.sql` theo thứ tự function → view → procedure → trigger. |
| [app/Database/DbSecurity.php](../app/Database/DbSecurity.php) | Ma trận quyền → database role / user, `GRANT`, `DENY`. |
| [app/Http/Middleware/UseDatabaseRole.php](../app/Http/Middleware/UseDatabaseRole.php) | `EXECUTE AS USER` theo vai trò cho mỗi request, `REVERT` khi xong; đăng xuất tài khoản bị khóa hoặc không còn vai trò. |
| [app/Console/Commands/DbObjectsCommand.php](../app/Console/Commands/DbObjectsCommand.php), [DbExportObjectsCommand.php](../app/Console/Commands/DbExportObjectsCommand.php) | `php artisan db:objects` (nạp lại + cấp quyền), `php artisan db:export-objects {path}` (gộp thành một file). |
| [app/Providers/AppServiceProvider.php](../app/Providers/AppServiceProvider.php) | `Paginator::useBootstrapFive()` để `{!! $x->links() !!}` ra phân trang Bootstrap. |
| [lang/vi/validation.php](../lang/vi/validation.php) | Thông báo validate tiếng Việt và tên trường (`attributes`). |

### Ma trận quyền (3 role)

Cột **Tầng CSDL** là quyền tối thiểu SQL Server đòi hỏi (chi tiết: [DATABASE_OBJECTS.md](DATABASE_OBJECTS.md#ma-trận-quyền)); role sau kế thừa role trước, `guest` là khi chưa đăng nhập.

| Chức năng | admin | manager | staff | Tầng CSDL |
|-----------|:-----:|:-------:|:-----:|-----------|
| Đăng nhập, đăng ký | ✔ | ✔ | ✔ | `guest`: `SELECT users, Roles`; `UPDATE (remember_token, updated_at) ON users`; `EXECUTE sp_user_register` |
| Đổi mật khẩu | ✔ | ✔ | ✔ | `staff`: `UPDATE (password) ON users` |
| Xem tổng quan, tồn kho / thẻ kho | ✔ | ✔ | ✔ | `staff`: `SELECT` bảng và view kho |
| Xem danh mục (sản phẩm, danh mục, NCC, KH) | ✔ | ✔ | ✔ | `staff`: `SELECT` |
| Thêm / sửa / xóa danh mục, NCC, KH | ✔ | ✔ | ✘ | `manager`: `INSERT, UPDATE, DELETE` trên bảng |
| Thêm / sửa sản phẩm, gộp danh mục, kiểm kê | ✔ | ✔ | ✘ | `manager`: `EXECUTE sp_product_save, tx_category_merge, tx_stock_adjust` |
| Xóa sản phẩm | ✔ | ✔ | ✘ | `manager`: `DELETE ON Products` |
| Tạo phiếu nhập / xuất (nháp) | ✔ | ✔ | ✔ | `staff`: `EXECUTE sp_import_save, sp_export_save` |
| Sửa / xóa phiếu nháp | ✔ (mọi phiếu) | ✔ (mọi phiếu) | chỉ phiếu do mình tạo | `staff`: `EXECUTE sp_import_save, sp_export_save, sp_receipt_delete_draft`. Cả controller (`canEdit()`) và ba procedure đều kiểm tra người tạo |
| Duyệt / hủy phiếu | ✔ | ✔ | ✘ | `manager`: `EXECUTE tx_import_approve, tx_export_approve, sp_receipt_cancel` |
| Báo cáo | ✔ | ✔ | ✘ | `manager`: `EXECUTE sp_report_import_export` (nhập – xuất – tồn), `fn_opening_stock` (thẻ kho). Báo cáo tồn kho và top sản phẩm chỉ bị chặn bởi middleware `role:` (`staff` đã `SELECT` được dữ liệu) |
| Quản lý người dùng, xem nhật ký | ✔ | ✘ | ✘ | `admin`: `EXECUTE sp_user_save, tx_user_remove`; `SELECT vw_user_accounts, AuditLogs` |

---

## 1. Module UI/UX Frontend

### Mục đích
Cung cấp giao diện quản trị (navbar + nội dung) theo đúng mẫu projectQLSV: mỗi module có 4 view `index / create / edit / show`, dữ liệu được Blade render sẵn, thao tác bằng form HTML.

### Luồng
1. Người dùng mở một URL, ví dụ `/imports`. [routes/web.php](../routes/web.php) gọi `ImportReceiptController@index`.
2. Controller lấy dữ liệu (lọc theo query string `?search=&status=&from=&to=`, `paginate(10)->withQueryString()`) rồi `return view('imports.index', [...])`.
3. View kế thừa [layouts/master.blade.php](../resources/views/layouts/master.blade.php):
   - navbar: các mục Báo cáo / Người dùng / Nhật ký chỉ hiện khi `auth()->user()->hasRole(...)`;
   - dropdown tên người dùng + vai trò, Đổi mật khẩu, nút Đăng xuất (form POST có `@csrf`);
   - khối thông báo `session('success')`, `session('error')` và danh sách `$errors`.
4. Bấm **Thêm / Sửa** → trang `create` / `edit` với form `method="post"` (sửa dùng `@method('PUT')`). Bấm **Xóa** → form `@method('DELETE')` ngay trong dòng của bảng.
5. Controller xử lý xong `redirect()` về `index` hoặc `show` kèm thông báo; layout hiển thị thông báo ở đầu trang.

### JavaScript còn lại

| Vị trí | Mục đích |
|--------|----------|
| `onclick="return confirm('...')"` trên nút Xóa / Duyệt / Hủy | Hỏi xác nhận trước thao tác không hoàn tác. |
| `onclick="window.print()"` trên trang phiếu và báo cáo | In / lưu PDF bằng trình duyệt; CSS `@media print` ẩn navbar, nút, phân trang. |
| `bootstrap.bundle.min.js` (CDN) | Dropdown, thu gọn navbar trên mobile, đóng thông báo. |

### File liên quan

**Layout & partial dùng chung**

| File | Vai trò |
|------|---------|
| [resources/views/layouts/master.blade.php](../resources/views/layouts/master.blade.php) | Layout chính: navbar theo vai trò, thông báo success / error / lỗi validate, CSS in. |
| [resources/views/layouts/auth.blade.php](../resources/views/layouts/auth.blade.php) | Layout cho trang đăng nhập / đăng ký. |
| [resources/views/partials/status.blade.php](../resources/views/partials/status.blade.php) | Badge trạng thái phiếu (Nháp / Đã duyệt / Đã hủy) từ `StockService::STATUS_LABELS`. |
| [resources/views/stocks/movements.blade.php](../resources/views/stocks/movements.blade.php) | Bảng thẻ kho dùng chung cho trang thẻ kho và trang chi tiết sản phẩm. |
| [resources/views/imports/details.blade.php](../resources/views/imports/details.blade.php), [exports/details.blade.php](../resources/views/exports/details.blade.php) | Bảng 5 dòng sản phẩm cố định của form phiếu. |
| [resources/views/reports/nav.blade.php](../resources/views/reports/nav.blade.php), [reports/actions.blade.php](../resources/views/reports/actions.blade.php) | Tab chọn báo cáo; nút Xuất CSV + In. |
| [resources/views/errors/403.blade.php](../resources/views/errors/403.blade.php) | Trang báo không đủ quyền. |

**Các trang (view)**

| Thư mục view | URL | Trang |
|--------------|-----|-------|
| `auth/` | `/login`, `/register`, `/change-password` | Đăng nhập, đăng ký, đổi mật khẩu. |
| `dashboard.blade.php` | `/` | Tổng quan: thẻ số liệu, phiếu chờ duyệt, bảng nhập/xuất 6 tháng, tồn theo danh mục, tồn thấp, top xuất, phiếu gần đây. |
| `stocks/` | `/stocks`, `/stocks/{product}` | Tồn kho (lọc danh mục, tìm kiếm, hàng dưới tối thiểu), thẻ kho từng sản phẩm. |
| `imports/`, `exports/` | `/imports`, `/exports` (+ `create`, `{id}`, `{id}/edit`) | Danh sách phiếu, form 5 dòng, chi tiết phiếu + nút theo vai trò. |
| `products/`, `categories/`, `suppliers/`, `customers/` | `/products`… | CRUD danh mục. |
| `reports/` | `/reports`, `/reports/import-export`, `/reports/stock-card`, `/reports/top-products` | 4 báo cáo (admin, manager). |
| `users/` | `/users` | Quản lý người dùng (admin). |
| `audit-logs/` | `/audit-logs` | Nhật ký thay đổi tài khoản (admin). |

### Ghi chú
- Ẩn/hiện nút bằng `@if` trong Blade chỉ để trải nghiệm; middleware `role:` và `canEdit()` trong controller mới là chốt chặn thật.
- Không cần build (không npm/mix).

---

## 2. Module Đăng nhập / Đăng ký / Đổi mật khẩu / Phân quyền

### Mục đích
Xác thực người dùng bằng session của Laravel, phân quyền theo 3 vai trò **admin** (Quản trị viên), **manager** (Quản lý kho), **staff** (Nhân viên kho), và cho admin quản lý tài khoản.

### Luồng

**Đăng ký**
1. [auth/register.blade.php](../resources/views/auth/register.blade.php) gửi `POST /register` (`name`, `email`, `Phone`, `password`, `password_confirmation`).
2. `AuthController@register` validate (email unique, mật khẩu ≥ 6 ký tự và khớp xác nhận), băm mật khẩu `Hash::make` rồi `EXEC sp_user_register` (luôn tạo role **staff**, `IsActive = 1`).
3. `Auth::loginUsingId($userId)`, `session()->regenerate()` → chuyển `/`.

**Đăng nhập**
1. [auth/login.blade.php](../resources/views/auth/login.blade.php) gửi `POST /login` (có ô "Ghi nhớ đăng nhập").
2. `AuthController@login`: `Auth::attempt()` sai → quay lại với "Email hoặc mật khẩu không đúng"; tài khoản bị khóa (`IsActive = false`) → `Auth::logout()` và báo "Tài khoản đã bị khóa".
3. Thành công → `session()->regenerate()` (chống session fixation) → `redirect()->intended('/')`.

**Đổi mật khẩu:** menu tên người dùng → `/change-password` → `PUT /change-password` → `AuthController@updatePassword` kiểm tra mật khẩu hiện tại rồi cập nhật; `trg_users_audit` ghi nhật ký.

**Đăng xuất:** form `POST /logout` → `Auth::logout()`, `session()->invalidate()`, `regenerateToken()` → `/login`.

**Phân quyền (3 lớp)**
1. **Theo role:** route bọc `auth`, rồi nhóm `role:admin,manager` hoặc `role:admin`. Middleware [CheckRole](../app/Http/Middleware/CheckRole.php) (alias `role` trong [app/Http/Kernel.php](../app/Http/Kernel.php)) gọi `User::hasRole(...)`; không đủ quyền → `abort(403)` → [errors/403.blade.php](../resources/views/errors/403.blade.php).
2. **Theo chủ sở hữu:** controller phiếu có `canEdit()` – phiếu phải còn nháp và staff chỉ sửa/xóa phiếu có `FK_CreatedBy` là mình; không đạt → về trang chi tiết với thông báo lỗi.
3. **Tầng CSDL:** [UseDatabaseRole](../app/Http/Middleware/UseDatabaseRole.php) chạy request dưới `qlkho_<vai trò>`, SQL Server từ chối thao tác trái quyền (lỗi 229). Tài khoản đang đăng nhập mà không còn vai trò hợp lệ bị đăng xuất với thông báo "Tài khoản chưa được phân quyền". Phạm vi và giới hạn của tầng này: [DATABASE_OBJECTS.md](DATABASE_OBJECTS.md#giới-hạn).

**Khóa tài khoản có hiệu lực ngay:** `UseDatabaseRole` đọc lại `IsActive` ở mỗi request (cả khi `DB_ROLE_SWITCH=false`). Tài khoản vừa bị khóa bị hủy phiên và đưa về `/login`, kể cả khi còn cookie "Ghi nhớ đăng nhập".

**Quản lý người dùng (admin)**
- `UserController`: danh sách từ `vw_user_accounts` (tìm theo tên/email, lọc quyền); thêm, sửa qua `sp_user_save` (để trống mật khẩu = giữ nguyên, checkbox Đang hoạt động); xóa qua `tx_user_remove`.
- Quy tắc nằm trong procedure: không tự khóa / tự đổi quyền / tự xóa chính mình; tài khoản đã có phiếu kho thì bị **khóa** thay vì xóa.
- Nhật ký `/audit-logs` (`AuditLogController@index`): đổi quyền, khóa, mở khóa, đổi mật khẩu, xóa tài khoản.

### File liên quan

| File | Vai trò |
|------|---------|
| [app/Http/Controllers/AuthController.php](../app/Http/Controllers/AuthController.php) | `showLogin/login`, `showRegister/register`, `logout`, `editPassword/updatePassword`. |
| [app/Http/Controllers/UserController.php](../app/Http/Controllers/UserController.php) | CRUD người dùng (chỉ admin), gọi `sp_user_save` / `tx_user_remove`. |
| [app/Http/Middleware/CheckRole.php](../app/Http/Middleware/CheckRole.php) | Middleware `role:a,b` → `abort(403)`. |
| [app/Http/Controllers/AuditLogController.php](../app/Http/Controllers/AuditLogController.php), [app/Models/AuditLog.php](../app/Models/AuditLog.php) | Xem nhật ký tài khoản (chỉ admin). |
| [app/Http/Middleware/Authenticate.php](../app/Http/Middleware/Authenticate.php) | Chưa đăng nhập → chuyển `route('login')`. |
| [app/Http/Middleware/RedirectIfAuthenticated.php](../app/Http/Middleware/RedirectIfAuthenticated.php) | Middleware `guest`: đã đăng nhập mà vào `/login` thì về `RouteServiceProvider::HOME` (`/`). |
| [app/Models/User.php](../app/Models/User.php) | Quan hệ `role()`, hàm `hasRole(...$codes)`; ẩn `password`. |
| [app/Models/Role.php](../app/Models/Role.php) | Bảng `Roles`, hằng `ADMIN`, `MANAGER`, `STAFF`. |
| [database/seeders/RoleSeeder.php](../database/seeders/RoleSeeder.php), [UserSeeder.php](../database/seeders/UserSeeder.php) | 3 vai trò; tài khoản mẫu `admin@`, `manager@`, `staff@qlkho.test` (mật khẩu `password`). |
| [resources/views/auth/*](../resources/views/auth/), [users/*](../resources/views/users/) | Giao diện đăng nhập, đăng ký, đổi mật khẩu, quản lý người dùng. |

---

## 3. Module Thống kê – Báo cáo

### Mục đích
Cung cấp số liệu tổng quan, tra cứu tồn kho và 4 báo cáo nghiệp vụ có thể tải CSV (mở bằng Excel) hoặc in / lưu PDF. Số liệu lấy từ `Products.Quantity` (tồn hiện tại) và `StockMovements` (thẻ kho) do [Module 5](#5-luồng-nghiệp-vụ-chính-nhập--xuất) ghi khi duyệt phiếu và khi kiểm kê.

### Luồng

**a) Tổng quan – mọi role:** `DashboardController@index` tính và truyền vào [dashboard.blade.php](../resources/views/dashboard.blade.php):
- `totals`: số sản phẩm, NCC, khách hàng; tổng tồn; giá trị tồn = Σ(`Quantity` × `ImportPrice`);
- `pending`: số phiếu nhập / xuất chờ duyệt (link sang danh sách đã lọc `?status=draft`);
- `monthly`: 6 tháng gần nhất – giá trị nhập/xuất (phiếu `approved`) và số lượng nhập/xuất (thẻ kho), đọc từ view `vw_monthly_import_export`;
- `stockByCategory`, `topExport` (top 5 xuất 30 ngày), `lowStock` (10 sản phẩm hết hàng hoặc dưới tối thiểu, từ `vw_product_list`), `recentImports`, `recentExports`.

**b) Tồn kho – mọi role:** `StockController@index` đọc `vw_product_list` (lọc `search`, `category_id`, `low=1`; tổng số lượng và giá trị theo bộ lọc), `StockController@show` thẻ kho của 1 sản phẩm có phân trang. Admin / manager kiểm kê ngay trên trang thẻ kho: `POST /stocks/{product}/adjust` → `StockController@adjust` → `tx_stock_adjust`.

**c) Báo cáo – admin, manager:** form lọc `method="get"`; nút **Xuất CSV** là cùng URL thêm `export=csv`.

| URL | Hàm | Nội dung |
|-----|-----|----------|
| `/reports` | `inventory` | Tồn kho hiện tại, lọc danh mục / chỉ hàng dưới tối thiểu; tổng SL và giá trị (`vw_product_list`). |
| `/reports/import-export` | `importExport` | Nhập – Xuất – Tồn theo kỳ, `sp_report_import_export` tính từ `StockMovements`: tồn đầu, nhập, xuất, tồn cuối, giá trị tồn cuối. |
| `/reports/stock-card` | `stockCard` | Thẻ kho 1 sản phẩm: tồn đầu kỳ (`fn_opening_stock`), từng phiếu và số dư lũy kế. |
| `/reports/top-products` | `topProducts` | Top sản phẩm nhập hoặc xuất nhiều nhất (`type`, `limit`), chỉ tính phiếu đã duyệt. |

Hàm phụ: `dateRange()` (`to` mặc định là hôm nay, `from` mặc định là đầu tháng của `to`, `to ≥ from`), `csv()` (`streamDownload`, ghi BOM UTF-8 để Excel hiển thị đúng tiếng Việt, thêm dòng tổng cộng).

### File liên quan

| File | Vai trò |
|------|---------|
| [app/Http/Controllers/DashboardController.php](../app/Http/Controllers/DashboardController.php) | `index()` số liệu tổng quan, `monthly()` thống kê 6 tháng. |
| [app/Http/Controllers/StockController.php](../app/Http/Controllers/StockController.php) | `index()` tồn kho, `show()` thẻ kho, `adjust()` kiểm kê. |
| [app/Http/Controllers/ReportController.php](../app/Http/Controllers/ReportController.php) | 4 báo cáo + `csv()`. |
| [app/Models/StockMovement.php](../app/Models/StockMovement.php) | Thẻ kho; hằng `IMPORT`, `EXPORT`, `ADJUST`. |
| [resources/views/dashboard.blade.php](../resources/views/dashboard.blade.php), [stocks/](../resources/views/stocks/), [reports/](../resources/views/reports/) | Giao diện. |
| [docs/report/](report/) | Báo cáo đồ án. `BaoCao_QLKho2.docx` / `.pdf` là bản cũ, viết cho phiên bản chạy MySQL, không nằm trong gói nộp. |

---

## 4. Module CRUD danh mục

### Mục đích
Quản lý dữ liệu nền dùng cho phiếu kho: **Sản phẩm**, **Danh mục**, **Nhà cung cấp**, **Khách hàng**. Mọi role được xem; chỉ admin/manager được thêm/sửa/xóa.

### Luồng chung (giống `StudentController` của QLSV)
1. **Xem:** `GET /{resource}?search=` → `index()` → `paginate(10)->withQueryString()` → view `index` (bảng + form tìm kiếm + `links()`).
2. **Thêm:** `GET /{resource}/create` → form → `POST /{resource}` → `store()` → `$request->validate(...)` → `Model::create()` → `redirect()->route('x.index')->with('success', ...)`.
3. **Sửa:** `GET /{resource}/{id}/edit` (route model binding) → form điền sẵn `old('Field', $model->Field)` → `PUT` → `update()` (rule unique bỏ qua chính bản ghi).
4. **Xóa:** form `DELETE` + `confirm()` → `destroy()` kiểm tra ràng buộc, đang được dùng thì quay lại với `error` (sản phẩm do trigger `trg_products_delete` chặn).
5. **Chi tiết:** `GET /{resource}/{id}` → `show()` kèm dữ liệu liên quan (sản phẩm của danh mục, phiếu của NCC/KH, thẻ kho của sản phẩm).
6. `create/store/edit/update/destroy` nằm trong nhóm `role:admin,manager` → staff vào sẽ gặp trang 403; nút Thêm/Sửa/Xóa cũng bị ẩn với staff. Lỗi validate hiện ở đầu trang (tiếng Việt), ô nhập giữ giá trị cũ.

### Chi tiết từng bảng

| Bảng | Controller | Model | Migration | View | Quy tắc riêng |
|------|-----------|-------|-----------|------|---------------|
| Danh mục | [CategoryController](../app/Http/Controllers/CategoryController.php) | [Category](../app/Models/Category.php) | [create_categories_table](../database/migrations/2026_10_28_000001_create_categories_table.php) | [categories/](../resources/views/categories/) | `Name` unique; không xóa được khi còn sản phẩm; gộp sang danh mục khác bằng `tx_category_merge` (`CategoryController@merge`). |
| Sản phẩm | [ProductController](../app/Http/Controllers/ProductController.php) | [Product](../app/Models/Product.php) | [create_products_table](../database/migrations/2026_10_28_000005_create_products_table.php) | [products/](../resources/views/products/) | Thêm / sửa qua `sp_product_save` (mã không trùng, giá không âm); `Quantity` không sửa ở form (chỉ đổi qua phiếu và kiểm kê); danh sách từ `vw_product_list`; `isLowStock()`; không xóa được khi đã phát sinh nhập/xuất. |
| Nhà cung cấp | [SupplierController](../app/Http/Controllers/SupplierController.php) | [Supplier](../app/Models/Supplier.php) | [create_suppliers_table](../database/migrations/2026_10_28_000002_create_suppliers_table.php) | [suppliers/](../resources/views/suppliers/) | `Code` unique; không xóa được khi đã có phiếu nhập. |
| Khách hàng | [CustomerController](../app/Http/Controllers/CustomerController.php) | [Customer](../app/Models/Customer.php) | [create_customers_table](../database/migrations/2026_10_28_000003_create_customers_table.php) | [customers/](../resources/views/customers/) | `Code` unique; không xóa được khi đã có phiếu xuất. |

**Dữ liệu mẫu:** [CategorySeeder](../database/seeders/CategorySeeder.php), [ProductSeeder](../database/seeders/ProductSeeder.php), [PartnerSeeder](../database/seeders/PartnerSeeder.php) cùng các factory trong [database/factories/](../database/factories/).

---

## 5. Luồng nghiệp vụ chính: Nhập – Xuất

### Mục đích
Quản lý biến động hàng hóa qua 2 loại phiếu, theo quy trình **lập phiếu nháp → duyệt → cập nhật tồn kho**, đảm bảo tồn kho không bao giờ âm và mọi biến động đều được ghi vào thẻ kho.

| Loại phiếu | Mã | Đối tác | Tác động khi duyệt |
|------------|----|---------|--------------------|
| Phiếu nhập (`ImportReceipts`) | `PN00001` | Nhà cung cấp | **+SL** vào `Products.Quantity` |
| Phiếu xuất (`ExportReceipts`) | `PX00001` | Khách hàng | **−SL** khỏi `Products.Quantity` (kiểm tra đủ tồn) |

### Mô hình dữ liệu
- **Đầu phiếu:** `Code`, `FK_Supplier` / `FK_Customer`, `ReceiptDate`, `Status`, `FK_CreatedBy`, `FK_ApprovedBy`, `ApprovedAt`, `TotalAmount`, `Note`.
- **Chi tiết phiếu:** `FK_Product`, `Quantity`, `Price`, `Amount`. Xóa đầu phiếu thì chi tiết bị xóa theo (cascade).
- **`Products.Quantity`:** tồn hiện tại.
- **`StockMovements` (thẻ kho):** `Type` (`import` / `export` / `adjust`), `RefType` / `RefId` / `RefCode` (phiếu gốc), `Quantity` (+ tăng, − giảm), `BalanceAfter`, `MovementDate`.

![ERD](report/hqtcsdl/img/erd.png)

### Trạng thái phiếu

```mermaid
stateDiagram-v2
    [*] --> draft: Tạo phiếu (mọi role)
    draft --> draft: Sửa (người tạo / admin / manager)
    draft --> [*]: Xóa phiếu nháp
    draft --> approved: Duyệt (admin, manager)<br/>cập nhật tồn + thẻ kho
    draft --> cancelled: Hủy (admin, manager)
    approved --> [*]
    cancelled --> [*]
```

Chỉ phiếu `draft` mới được sửa / xóa / duyệt / hủy. Phiếu `approved` đã tác động tồn kho nên **không thể hủy hay sửa**.

### Luồng 1 – Lập / sửa phiếu nháp
1. `/imports/create` → `create()` truyền danh sách nhà cung cấp, sản phẩm, `rows = DETAIL_ROWS (5)`.
2. Form [imports/create.blade.php](../resources/views/imports/create.blade.php) có phần đầu phiếu và bảng [details.blade.php](../resources/views/imports/details.blade.php) gồm 5 dòng `details[i][FK_Product|Quantity|Price]`. Dropdown sản phẩm ghi sẵn giá nhập (phiếu xuất ghi tồn hiện có và giá bán). Trang sửa hiện các dòng đã có + bù dòng trống (tối thiểu 5).
3. `store()` / `update()` gọi `validated()`:
   - bỏ các dòng chưa chọn sản phẩm (`array_filter`), `merge` lại vào request;
   - validate: có ít nhất 1 dòng, sản phẩm không trùng (`distinct`), SL ≥ 1, đơn giá ≥ 0 hoặc để trống;
   - đơn giá để trống → lấy `ImportPrice` (phiếu nhập) / `SalePrice` (phiếu xuất) của sản phẩm.
4. Khi sửa/xóa kiểm tra `canEdit()`; không đạt → về trang chi tiết với lỗi.
5. `StockService::saveImport | saveExport` → `EXEC sp_import_save | sp_export_save` (chi tiết truyền dạng JSON). Trong một transaction, procedure: phiếu mới thì kiểm tra người lập còn hoạt động và có vai trò, lấy application lock rồi sinh mã bằng `fn_next_receipt_code`, `Status = draft`; phiếu sửa thì khóa dòng, kiểm tra còn nháp và đúng người tạo (hoặc admin / manager), xóa chi tiết cũ; chèn chi tiết với `Amount`, từ chối nếu không có dòng nào, số lượng ≤ 0 hoặc đơn giá âm; tính `TotalAmount`.
6. `redirect()->route('imports.show', $id)->with('success', 'Tạo phiếu nhập PN00059 thành công')`.

### Luồng 2 – Duyệt phiếu (admin, manager)

```mermaid
sequenceDiagram
    actor M as Quản lý kho
    participant B as Trình duyệt (form POST)
    participant MW as Middleware auth, role
    participant C as ExportReceiptController
    participant S as StockService
    participant DB as SQL Server

    M->>B: Bấm "Duyệt phiếu" + confirm()
    B->>MW: POST /exports/{id}/approve (_token CSRF, cookie session)
    MW->>C: approve(request, export)
    C->>S: approveExport(receipt, user)
    S->>DB: EXEC dbo.tx_export_approve
    Note over DB: fn_user_has_role(người duyệt)<br/>BEGIN TRAN
    DB->>DB: khóa phiếu (phải là draft), rồi khóa các sản phẩm
    alt fn_export_shortage_count > 0
        DB-->>S: ROLLBACK, THROW 50000 "không đủ tồn"
        S-->>C: BusinessException
        C-->>B: Handler quay lại trang trước kèm session error
    else đủ tồn
        DB->>DB: trừ Products.Quantity theo tổng từng sản phẩm, ghi StockMovements
        DB->>DB: Status=approved, FK_ApprovedBy, ApprovedAt, COMMIT
        C-->>B: redirect /exports/{id} kèm session success
    end
```

Phiếu nhập tương tự với `tx_import_approve` (cộng tồn, không cần kiểm tra thiếu). Mỗi sản phẩm được cộng / trừ theo tổng số lượng các dòng của nó trong phiếu. Trigger `trg_products_update` chặn tồn âm; `trg_import_receipts_update` / `trg_export_receipts_update` chặn sửa phiếu đã duyệt, kể cả khi ghi thẳng vào bảng.

### Luồng 3 – Hủy / Xóa / Xem / In
- **Hủy** (admin, manager): `POST /{imports|exports}/{id}/cancel` → `StockService::cancel()` → `sp_receipt_cancel` → `Status = cancelled`.
- **Xóa** (người tạo hoặc admin/manager): `DELETE /{imports|exports}/{id}` → `StockService::deleteDraft()` → `sp_receipt_delete_draft`.
- **Xem:** `show()` → [imports/show.blade.php](../resources/views/imports/show.blade.php): thông tin phiếu, bảng chi tiết, nút Sửa / Xóa (nếu `canEdit`), Duyệt / Hủy (nếu admin/manager và phiếu nháp).
- **In:** nút "In phiếu" → `window.print()`.

### File liên quan

| File | Vai trò |
|------|---------|
| [database/sql/](../database/sql/) | Procedure, trigger, function, view của phiếu (xem [DATABASE_OBJECTS.md](DATABASE_OBJECTS.md)). |
| [app/Services/StockService.php](../app/Services/StockService.php) | `saveImport/saveExport`, `deleteDraft`, `approveImport/approveExport`, `cancel` – mỗi hàm gọi một procedure; hằng `DRAFT/APPROVED/CANCELLED`, `STATUS_LABELS`. |
| [app/Http/Controllers/ImportReceiptController.php](../app/Http/Controllers/ImportReceiptController.php) | `index` (lọc mã/trạng thái/ngày), `create`, `store`, `show`, `edit`, `update`, `destroy`, `approve`, `cancel`, `validated`, `canEdit`, `formData`; hằng `DETAIL_ROWS = 5`. |
| [app/Http/Controllers/ExportReceiptController.php](../app/Http/Controllers/ExportReceiptController.php) | Phiếu xuất – cấu trúc giống phiếu nhập, đối tác là khách hàng, giá mặc định là giá bán. |
| [app/Models/ImportReceipt.php](../app/Models/ImportReceipt.php), [ImportReceiptDetail.php](../app/Models/ImportReceiptDetail.php), [ExportReceipt.php](../app/Models/ExportReceipt.php), [ExportReceiptDetail.php](../app/Models/ExportReceiptDetail.php) | Phiếu + chi tiết; quan hệ `supplier` / `customer`, `creator`, `approver`, `details`. |
| [app/Models/Product.php](../app/Models/Product.php), [StockMovement.php](../app/Models/StockMovement.php) | Tồn hiện tại và thẻ kho. |
| [resources/views/imports/](../resources/views/imports/), [exports/](../resources/views/exports/) | `index`, `create`, `edit`, `show`, `details`. |
| [database/seeders/ReceiptSeeder.php](../database/seeders/ReceiptSeeder.php) | Mô phỏng 6 tháng nhập/xuất qua chính `StockService`, kèm phiếu nháp và phiếu hủy. |
| [tests/Feature/WebFlowTest.php](../tests/Feature/WebFlowTest.php) | Test: đăng nhập, tài khoản khóa, phân quyền 403, nhập → duyệt → cộng tồn, xuất quá tồn bị từ chối, staff không sửa phiếu người khác, không xóa danh mục còn sản phẩm, mọi trang render được, tải CSV. |
| [tests/Feature/Database/](../tests/Feature/Database/) | Test từng đối tượng CSDL theo thành viên, phân quyền database role, file xuất. |

![Trạng thái phiếu](report/img/state_phieu.png)

---

## Phụ lục – Danh sách route (`routes/web.php`)

| Method | URL | Quyền | Controller@hàm |
|--------|-----|-------|----------------|
| GET, POST | `/login`, `/register` | khách (`guest`) | AuthController@showLogin/login, showRegister/register |
| POST | `/logout` | đã đăng nhập | AuthController@logout |
| GET, PUT | `/change-password` | đã đăng nhập | AuthController@editPassword/updatePassword |
| GET | `/` | đã đăng nhập | DashboardController@index |
| GET | `/{categories,suppliers,customers,products}` và `/{id}` | đã đăng nhập | index / show |
| GET, POST, PUT, DELETE | `/{categories,suppliers,customers,products}/create`, `/{id}/edit`… | admin, manager | create / store / edit / update / destroy |
| GET | `/stocks`, `/stocks/{product}` | đã đăng nhập | StockController@index / show |
| POST | `/categories/{category}/merge` | admin, manager | CategoryController@merge |
| POST | `/stocks/{product}/adjust` | admin, manager | StockController@adjust |
| GET | `/audit-logs` | admin | AuditLogController@index |
| GET, POST, PUT, DELETE | `/{imports,exports}` (resource) | đã đăng nhập (sửa/xóa: người tạo hoặc admin/manager) | index / create / store / show / edit / update / destroy |
| POST | `/{imports,exports}/{id}/approve`, `/cancel` | admin, manager | approve / cancel |
| GET | `/reports`, `/reports/{import-export,stock-card,top-products}` (`?export=csv`) | admin, manager | ReportController |
| GET, POST, PUT, DELETE | `/users` (resource) | admin | UserController |

Tổng cộng 70 route (`php artisan route:list --except-vendor`).
