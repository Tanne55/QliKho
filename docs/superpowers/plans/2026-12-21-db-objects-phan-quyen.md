# Đối tượng CSDL (View / SP / Function / Trigger / Transaction) + Phân quyền SQL Server – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Chuyển các luồng thao tác CSDL của QLKho2 sang 25 đối tượng SQL Server (5 thành viên × 5 loại: View, Stored Procedure, Function, Trigger, Transaction) và thêm mô hình phân quyền ở tầng CSDL (database role + database user + GRANT/DENY), để thỏa mãn đề bài tập lớn.

**Architecture:** Mỗi đối tượng là một file `.sql` (`CREATE OR ALTER …`) trong `database/sql/tvN/`; `SqlObjectLoader` nạp chúng theo thứ tự loại (function → view → procedure → trigger) từ một migration và từ lệnh `php artisan db:objects`. PHP không còn tự cộng/trừ tồn hay ghi thẻ kho: `StockService` và controller gọi procedure qua `App\Database\Procedure`, đọc danh sách qua model chỉ-đọc trỏ vào view. `DbSecurity` tạo 4 database role lồng nhau (guest ⊂ staff ⊂ manager ⊂ admin) và 4 database user `WITHOUT LOGIN`; middleware `UseDatabaseRole` chạy `EXECUTE AS USER = 'qlkho_<vai trò>'` đầu mỗi request và `REVERT` cuối request, nên SQL Server chặn thao tác trái quyền (lỗi 229) chứ không chỉ middleware Laravel. Procedure/view do `dbo` sở hữu nên nhờ **ownership chaining** role chỉ cần `EXECUTE`/`SELECT` mà vẫn ghi được bảng.

**Tech Stack:** Laravel 9.52, PHP 8.0 + `pdo_sqlsrv` 5.11.1, SQL Server 2022 Developer (instance mặc định `localhost:1433`, Windows Authentication), PHPUnit 9, Blade + Bootstrap.

**Phân công, báo cáo, nộp bài:** xem [2026-12-22-phan-cong-5-thanh-vien.md](2026-12-22-phan-cong-5-thanh-vien.md) – kế hoạch nhóm, quyết định ai làm task nào và theo thứ tự nào.

**Spec:** `YeuCauBTL_2026_K66.pdf` (môn Hệ quản trị CSDL, bản chính thức: “trong SQL server”, “Mỗi nhóm ít nhất tạo 5 đối tượng khác nhau”) và ảnh chụp màn chiếu trên lớp. Nguyên văn trên ảnh:
- “Ứng dụng mô hình phân quyền (bảo mật)”
- “View, Store Procedure, Function, Trigger, Transaction (Mỗi thành viên tạo 5 đối tượng khác nhau, tổng cả nhóm có khoảng 25 đối tượng)”
- “Có thể kế thừa sản phẩm môn Công nghệ web” → giữ nguyên ứng dụng QLKho2, chỉ đổi tầng dữ liệu.

## Hiện trạng (đã xong trước plan này)

- Laravel đã kết nối SQL Server: `.env` `DB_CONNECTION=sqlsrv`, `DB_DATABASE=QLKho2`, user/pass trống (Windows Auth), `DB_TRUST_SERVER_CERTIFICATE=true`; `phpunit.xml` dùng `QLKho2_test`. Cả hai DB collation `Vietnamese_100_CI_AS`.
- Migration đổi `restrictOnDelete()` → `noActionOnDelete()`; `DashboardController@monthly` đổi `DATE_FORMAT` → `CONVERT(char(7), …, 126)`.
- `php artisan migrate:fresh --seed` chạy được (43 sản phẩm, 816 dòng thẻ kho); `php artisan test` → 9 PASS.
- Dự án **chưa** là git repo.

## Global Constraints

- Đích là **SQL Server 2022**, schema `dbo`. Mọi tham chiếu đối tượng ghi kèm schema: `dbo.fn_x(...)`, `EXEC dbo.sp_x`.
- Tên: `vw_` view, `fn_` function, `sp_` procedure thường, `tx_` procedure có `BEGIN TRAN`, `trg_` trigger. Tên file = tên đối tượng + `.sql`, mỗi file đúng **một** batch bắt đầu bằng `CREATE OR ALTER` (không `GO`, không `DROP`). `CREATE OR ALTER` giữ nguyên quyền đã cấp khi nạp lại.
- Mọi procedure và trigger bắt đầu bằng `SET NOCOUNT ON;` (thiếu → `pdo_sqlsrv` nhận thêm result set rỗng “rows affected”). Procedure ghi dữ liệu không trả result set; kết quả qua tham số `OUTPUT`.
- Mọi chuỗi tiếng Việt viết `N'…'`; tham số/biến chuỗi dùng `NVARCHAR`. Không dùng bảng `#temp` có cột chuỗi (tempdb collation `SQL_Latin1_General_CP1_CI_AS` khác DB → “Cannot resolve the collation conflict”); dùng biến bảng `DECLARE @t TABLE (…)` hoặc thêm `COLLATE DATABASE_DEFAULT`.
- Lỗi nghiệp vụ: `THROW 50000, @msg, 1;` (câu lệnh trước phải kết thúc bằng `;`). `THROW` chỉ nhận chuỗi hằng hoặc **biến**: thông báo có ghép dữ liệu phải `DECLARE @msg NVARCHAR(2048) = CONCAT(…)` trước, viết `THROW 50000, CONCAT(…), 1` là sai cú pháp (lỗi 102). `THROW` coi `%` trong thông báo là ký tự đặc biệt: thông báo có ghép dữ liệu người dùng nhập (tên, mã, email…) phải qua `REPLACE(@msg, N'%', N'%%')` trước khi `THROW`. Thông báo tiếng Việt, đúng chữ như trong từng task.
- Procedure ghi nhiều câu lệnh dùng đúng khung:
  ```sql
  BEGIN TRY
      BEGIN TRAN;
      -- …
      COMMIT;
  END TRY
  BEGIN CATCH
      IF @@TRANCOUNT > 0 ROLLBACK;
      THROW;
  END CATCH
  ```
  PHP **không bao giờ** gọi procedure bên trong `DB::transaction` (lỗi trong trigger làm transaction “doomed”, `ROLLBACK` hủy luôn transaction ngoài).
- Trigger SQL Server là statement-level (`AFTER` / `INSTEAD OF`, không có `BEFORE`): mọi trigger phải đúng khi câu lệnh đụng nhiều dòng (dùng `inserted`/`deleted` theo tập, không gán vào biến đơn).
- Không dùng SQL động (`EXEC(@sql)`, `sp_executesql`) trong procedure: SQL động phá ownership chaining → role bị từ chối quyền.
- Mã phiếu sinh theo số lớn nhất trong cột `Code` (không theo `Id`), vì `DELETE` không reset identity.
- Tên database role: `r_qlkho_guest`, `r_qlkho_staff`, `r_qlkho_manager`, `r_qlkho_admin`. Database user (`WITHOUT LOGIN`): `qlkho_guest`, `qlkho_staff`, `qlkho_manager`, `qlkho_admin`. Không có mật khẩu nào trong `.env`.
- Trạng thái phiếu giữ nguyên: `draft`, `approved`, `cancelled`. Loại thẻ kho: `import`, `export`, thêm `adjust`.
- Không đổi URL/route hiện có; route mới liệt kê trong task.

## Review Focus

1. **Collation conflict:** procedure dùng bảng tạm `#t` có cột `NVARCHAR` rồi `JOIN` với `Products.Code` → lỗi “Cannot resolve the collation conflict”. Mong đợi: lưu sản phẩm `Code='SP-Á1'`, `Name='Bàn phím cơ'`, lưu trùng mã → thông báo hiển thị đúng `'Mã sản phẩm SP-Á1 đã tồn tại'` (đúng dấu, không thành `?`). (Test ở Task 3.)
2. **Câu lệnh đụng nhiều dòng:** `UPDATE Products SET Quantity = Quantity - 5` khi chỉ một vài sản phẩm bị âm. Mong đợi: trigger chặn cả câu lệnh, không sản phẩm nào bị đổi. (Test ở Task 6.)
3. **Gọi procedure trong transaction ngoài:** dev sau này bọc `Procedure::call` trong `DB::transaction`. Mong đợi: `Procedure::call` ném `LogicException` khi `DB::transactionLevel() > 0`. (Test ở Task 1.)
4. **Duyệt 2 lần / bấm đúp:** phiếu đã duyệt bị gửi duyệt lần nữa. Mong đợi: lần 2 báo “Phiếu PN00001 không còn ở trạng thái nháp”, tồn chỉ cộng một lần, thẻ kho 1 dòng. (Test ở Task 4.)
5. **Người dùng mất vai trò khi đang đăng nhập** (`FK_Role` = NULL): chạy dưới `qlkho_guest` không đọc được view → lỗi 229 → trang 500. Mong đợi: bị đăng xuất, về `/login` với thông báo “Tài khoản chưa được phân quyền”. (Test ở Task 7.)

## Phân công 25 đối tượng

| Thành viên | Phạm vi | View | Function | Stored Procedure | Trigger | Transaction |
|---|---|---|---|---|---|---|
| TV1 | Danh mục – Sản phẩm | `vw_product_list` | `fn_stock_status` | `sp_product_save` | `trg_products_delete` (INSTEAD OF DELETE) | `tx_category_merge` |
| TV2 | Phiếu nhập | `vw_import_receipts` | `fn_next_receipt_code` | `sp_import_save` | `trg_import_receipts_update` (AFTER UPDATE) | `tx_import_approve` |
| TV3 | Phiếu xuất | `vw_export_receipts` | `fn_export_shortage_count` | `sp_export_save` | `trg_export_receipts_update` (AFTER UPDATE) | `tx_export_approve` |
| TV4 | Tồn kho – Báo cáo | `vw_monthly_import_export` | `fn_opening_stock` | `sp_report_import_export` | `trg_products_update` (AFTER UPDATE) | `tx_stock_adjust` |
| TV5 | Người dùng – Bảo mật | `vw_user_accounts` | `fn_user_has_role` | `sp_user_save` | `trg_users_audit` (AFTER UPDATE) | `tx_user_remove` |

Phụ trợ (ngoài 25, `database/sql/shared/`): `sp_receipt_cancel`, `sp_receipt_delete_draft`, `sp_user_register`.

## File Structure

| File | Trách nhiệm |
|---|---|
| `app/Database/SqlObjectLoader.php` | Quét `database/sql/**.sql`, chạy `CREATE OR ALTER` theo thứ tự loại; `dropAll` |
| `app/Database/Procedure.php` | Gọi procedure (OUTPUT / result set), đổi lỗi 50000 → `BusinessException` |
| `app/Database/DbSecurity.php` | Ma trận quyền → `CREATE ROLE/USER`, `ALTER ROLE … ADD MEMBER`, `GRANT`, `DENY` |
| `app/Console/Commands/DbObjectsCommand.php` | `php artisan db:objects` = nạp lại đối tượng + cấp quyền |
| `app/Http/Middleware/UseDatabaseRole.php` | `EXECUTE AS USER` theo vai trò, `sp_set_session_context`, `REVERT` |
| `app/Models/Views/*.php` | Model chỉ-đọc cho 4 view danh sách |
| `app/Models/AuditLog.php`, `app/Models/StockAdjustment.php` | Bảng mới |
| `config/qlkho.php` | `db_role_switch` |
| `database/sql/tv1..tv5/*.sql`, `database/sql/shared/*.sql` | 28 đối tượng |
| `database/migrations/2026_12_21_0000{01,02,10,20}_*.php` | Bảng mới, nạp đối tượng, cấp quyền |
| `tests/TruncatesDatabase.php` | Trait test: `migrate:fresh` 1 lần, xóa sạch dữ liệu trước mỗi test |
| `tests/Feature/Database/Tv{1..5}*Test.php`, `DbRoleSecurityTest.php` | Test từng thành viên + phân quyền |
| `docs/DATABASE_OBJECTS.md` | Danh sách đối tượng theo thành viên, ma trận quyền, kịch bản demo SSMS |

---

### Task 0: Git (người dùng xác nhận)

- [ ] **Step 1:** `git init`; kiểm tra `.gitignore` có `.env`, `/vendor`; commit “baseline: QLKho2 chạy trên SQL Server”.

---

### Task 1: Hạ tầng – loader, helper gọi procedure, bảng mới, trait test

**Files:**
- Create: `app/Database/SqlObjectLoader.php`, `app/Database/Procedure.php`, `app/Console/Commands/DbObjectsCommand.php`, `config/qlkho.php`
- Create: `app/Models/AuditLog.php`, `app/Models/StockAdjustment.php`
- Create: `database/migrations/2026_12_21_000001_create_stock_adjustments_table.php`, `2026_12_21_000002_create_audit_logs_table.php`, `2026_12_21_000010_create_db_objects.php`
- Create: `tests/TruncatesDatabase.php`, `tests/Feature/Database/InfrastructureTest.php`, `tests/fixtures/sql/fn_fixture_add.sql`, `tests/fixtures/sql/sp_fixture_fail.sql`
- Modify: `tests/Feature/WebFlowTest.php` (`TruncatesDatabase` thay `RefreshDatabase`), `phpunit.xml` (`<env name="DB_ROLE_SWITCH" value="false"/>`), `app/Exceptions/Handler.php`, `app/Models/StockMovement.php`

**Interfaces:**
- Produces:
  - `SqlObjectLoader::__construct(?string $connection = null)`; `load(string $dir): array` (tên đã nạp, theo thứ tự); `dropAll(string $dir): void` (`DROP {TYPE} IF EXISTS dbo.name`, thứ tự ngược); `static typeOf(string $name): string` (`'FUNCTION'|'VIEW'|'PROCEDURE'|'TRIGGER'` theo tiền tố `fn_|vw_|sp_|tx_|trg_`; tiền tố khác → `InvalidArgumentException`). Nạp bằng `DB::unprepared(file)`.
  - `Procedure::call(string $name, array $args = [], array $outs = []): array` – `$outs` = `['receipt_id' => 'bigint', …]`. Chạy một batch `SET NOCOUNT ON; DECLARE @receipt_id bigint; EXEC dbo.<name> ?, …, @receipt_id OUTPUT; SELECT @receipt_id AS receipt_id;` qua PDO, duyệt hết `nextRowset()` (lỗi trong procedure có thể chỉ hiện khi sang rowset sau), trả `['receipt_id' => …]` (mảng rỗng nếu không có OUTPUT).
  - `Procedure::select(string $name, array $args = []): array` – result set có cột đầu tiên, dạng mảng object.
  - `Procedure::scalar(string $function, array $args = [])` – `SELECT dbo.<fn>(?, …) AS v`.
  - Cả ba: `PDOException`/`QueryException` có `errorInfo[1] == 50000` → `BusinessException(thông báo)` với thông báo = `errorInfo[2]` đã bỏ tiền tố `[Microsoft][ODBC Driver 17 for SQL Server][SQL Server]` (regex `/^(\[[^\]]*\])+\s*/`). `call` ném `LogicException('Không gọi procedure trong DB::transaction')` khi `DB::transactionLevel() > 0`.
  - Bảng `StockAdjustments`: `Id`, `Code` nvarchar(30) unique, `FK_Product` (noAction), `OldQuantity` int, `NewQuantity` int, `Reason` nvarchar(255), `FK_CreatedBy` → `users.id` (noAction), `CreatedAt`.
  - Bảng `AuditLogs`: `Id`, `FK_Actor` nullable → `users.id` (**không** khai FK – tránh “multiple cascade paths” của SQL Server khi `users` đã có nhiều FK SET NULL; giữ cột bigint + index), `Action` nvarchar(30), `TableName` nvarchar(50), `RecordId` bigint, `OldValue` nvarchar(max) nullable, `NewValue` nvarchar(max) nullable (JSON), `CreatedAt` datetime.
  - `StockMovement::ADJUST = 'adjust'`.
  - `config('qlkho.db_role_switch')` (env `DB_ROLE_SWITCH`, mặc định `true`).
  - Trait `Tests\TruncatesDatabase` với `setUpTruncatesDatabase()`: lần đầu mỗi tiến trình chạy `migrate:fresh`; mỗi test: với mọi bảng người dùng trừ `migrations`: `ALTER TABLE … NOCHECK CONSTRAINT ALL` và `DISABLE TRIGGER ALL`, `DELETE FROM` từng bảng, rồi `WITH CHECK CHECK CONSTRAINT ALL` và `ENABLE TRIGGER ALL`.

- [ ] **Step 1: Viết test thất bại** `tests/Feature/Database/InfrastructureTest.php` (dùng `TruncatesDatabase`):
  - `test_type_of_maps_prefixes`: `typeOf('vw_a')==='VIEW'`, `typeOf('tx_a')==='PROCEDURE'`, `typeOf('trg_a')==='TRIGGER'`, `typeOf('x_a')` ném `InvalidArgumentException`.
  - `test_loader_creates_and_reloads`: `load(base_path('tests/fixtures/sql'))` trả `['fn_fixture_add', 'sp_fixture_fail']`; `Procedure::scalar('fn_fixture_add', [2, 3]) == 5`; `load` lần 2 không lỗi; `dropAll` xong thì `OBJECT_ID('dbo.fn_fixture_add')` là NULL.
  - `test_throw_50000_becomes_business_exception`: `sp_fixture_fail` = `THROW 50000, N'Lỗi thử có dấu', 1;` → `Procedure::call('sp_fixture_fail')` ném `BusinessException` với message đúng `'Lỗi thử có dấu'`.
  - `test_call_inside_transaction_is_refused` (Review Focus 3): `DB::transaction(fn () => Procedure::call('sp_fixture_fail'))` → `LogicException`.
  - `test_new_tables_exist`: `Schema::hasTable('StockAdjustments')` và `'AuditLogs'` đều true.
- [ ] **Step 2:** `php artisan test --filter=InfrastructureTest` → FAIL (class không tồn tại).
- [ ] **Step 3:** Viết loader, `Procedure`, 2 migration bảng, model (`UPDATED_AT = null`), config, trait. Migration `000010_create_db_objects`: `up()` = `(new SqlObjectLoader)->load(database_path('sql'))`, `down()` = `dropAll(...)` (tạo thư mục `database/sql/.gitkeep` để thư mục tồn tại). `Handler`: thêm renderable cho `QueryException` có `errorInfo[1] == 50000` → `back()->withInput()->with('error', thông báo đã bỏ tiền tố)` (lưới an toàn).
- [ ] **Step 4:** `DbObjectsCommand` (`db:objects`): gọi `load(database_path('sql'))`; nếu class `App\Database\DbSecurity` tồn tại (Task 7) thì `DbSecurity::apply()`. Đổi `WebFlowTest` sang `TruncatesDatabase`.
- [ ] **Step 5:** `php artisan test` → toàn bộ PASS (9 cũ + 5 mới).
- [ ] **Step 6:** Commit `feat(db): loader đối tượng SQL, helper gọi procedure, bảng StockAdjustments/AuditLogs`.

---

### Task 2: TV5 – Người dùng & Bảo mật

**Files:**
- Create: `database/sql/tv5/fn_user_has_role.sql`, `vw_user_accounts.sql`, `sp_user_save.sql`, `trg_users_audit.sql`, `tx_user_remove.sql`, `database/sql/shared/sp_user_register.sql`
- Create: `app/Models/Views/UserAccount.php`, `app/Http/Controllers/AuditLogController.php`, `resources/views/audit-logs/index.blade.php`
- Modify: `UserController.php`, `AuthController.php@register`, `resources/views/users/index.blade.php`, `routes/web.php` (nhóm `role:admin`: `Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index')`), `resources/views/layouts/master.blade.php` (mục “Nhật ký” cho admin)
- Test: `tests/Feature/Database/Tv5UserObjectsTest.php`

**Interfaces:**
- Produces (SQL):
  - `dbo.fn_user_has_role(@user_id BIGINT, @codes NVARCHAR(100)) RETURNS BIT` → 1 khi user tồn tại, `IsActive = 1` và `Roles.Code IN (SELECT value FROM STRING_SPLIT(@codes, ','))`; ngược lại 0. Dùng bởi mọi `tx_`/`sp_` cần kiểm tra quyền (Task 3–6).
  - `vw_user_accounts`: `id, name, email, Phone, IsActive, FK_Role, RoleCode, RoleName, ImportCount, ExportCount, created_at` (số phiếu do user lập; **không có** `password`, `remember_token`).
  - `sp_user_save(@id BIGINT, @name NVARCHAR(255), @email NVARCHAR(255), @phone NVARCHAR(20), @password_hash NVARCHAR(255), @role_id BIGINT, @is_active BIT, @actor_id BIGINT, @user_id BIGINT OUTPUT)` – `@id` NULL = thêm; `@password_hash` NULL khi sửa = giữ nguyên; ghi `created_at`/`updated_at = SYSDATETIME()`. Thông báo: actor không phải admin → `N'Bạn không có quyền quản lý người dùng'`; tự khóa/tự đổi quyền → `N'Không thể tự khóa hoặc đổi quyền của chính mình'`; email trùng → `N'Email <email> đã được sử dụng'`.
  - `sp_user_register(@name, @email, @phone, @password_hash, @user_id BIGINT OUTPUT)` – luôn tạo vai trò `staff`, `IsActive = 1`; email trùng → như trên. (Thay `User::create` trong `AuthController@register`, vì SQL Server không cấp được `INSERT` theo cột cho guest.)
  - `trg_users_audit` (AFTER UPDATE ON `users`): với mỗi dòng (`inserted` JOIN `deleted` theo `id`) ghi 1 dòng `AuditLogs` cho **mỗi** thay đổi: `FK_Role` khác → `Action='role_changed'` (Old/New = `{"FK_Role": n}` dựng bằng `FOR JSON PATH, WITHOUT_ARRAY_WRAPPER` hoặc `CONCAT`); `IsActive` 1→0 → `'locked'`, 0→1 → `'unlocked'`; `password` khác → `'password_changed'` (không ghi hash). `FK_Actor = TRY_CAST(SESSION_CONTEXT(N'app_user_id') AS BIGINT)`, `TableName='users'`, `RecordId = id`, `CreatedAt = SYSDATETIME()`. So sánh có NULL dùng `IS DISTINCT FROM` (SQL Server 2022).
  - `tx_user_remove(@user_id BIGINT, @actor_id BIGINT, @action NVARCHAR(10) OUTPUT)` – actor không phải admin → `N'Bạn không có quyền quản lý người dùng'`; tự xóa → `N'Không thể xóa chính mình'`; user có phiếu (lập hoặc duyệt) → `IsActive = 0`, `@action='locked'`; ngược lại ghi `AuditLogs` `Action='deleted'` (OldValue chứa email, name) rồi `DELETE`, `@action='deleted'`.
- Produces (PHP): `App\Models\Views\UserAccount` (`$table='vw_user_accounts'`, `$primaryKey='id'`, `$timestamps=false`, `save()`/`delete()` ném `LogicException`).

- [ ] **Step 1: Viết test thất bại** `Tv5UserObjectsTest` (dùng `TruncatesDatabase`, seed `RoleSeeder`, tạo admin/manager/staff bằng factory):
  - `test_fn_user_has_role`: `Procedure::scalar('fn_user_has_role', [$admin->id, 'admin,manager']) == 1`; staff → `0`; staff bị khóa và `'staff'` → `0`.
  - `test_view_hides_password`: `Schema::getColumnListing('vw_user_accounts')` không chứa `password`; dòng của staff có `RoleCode === 'staff'`.
  - `test_sp_user_save_rules`: admin tự khóa mình → `BusinessException` `'Không thể tự khóa hoặc đổi quyền của chính mình'`; manager làm actor → `'Bạn không có quyền quản lý người dùng'`; admin tạo user mới → `user_id` > 0.
  - `test_trigger_logs_role_change_and_lock`: `EXEC sp_set_session_context N'app_user_id', <admin.id>`; đổi role staff→manager và khóa trong 1 lần `sp_user_save` → `AuditLogs` có đúng 2 dòng `role_changed`, `locked`, `FK_Actor = admin.id`.
  - `test_trigger_handles_multi_row_update`: `User::query()->update(['IsActive' => false])` trên 3 user đang hoạt động → 3 dòng `locked`.
  - `test_tx_user_remove_locks_when_has_receipts`: staff có 1 phiếu (chưa có factory phiếu: `ImportReceipt::create([...])` với `Supplier::factory()`, `Code='PN00001'`, `Status='draft'`, `ReceiptDate=today`, `FK_CreatedBy=staff.id`) → `action === 'locked'`, user còn và `IsActive` false; user không có phiếu → `'deleted'`, user mất, có `AuditLogs.Action='deleted'`.
  - `test_web_user_destroy_with_receipts_locks`: admin `DELETE /users/{staff}` → session `success` = `'Tài khoản có phiếu kho nên đã được khóa thay vì xóa'`.
  - `test_register_creates_staff`: `POST /register` → user mới có `RoleCode='staff'` trong view, đã đăng nhập.
- [ ] **Step 2:** `php artisan test --filter=Tv5` → FAIL.
- [ ] **Step 3:** Viết 6 file SQL; `php artisan db:objects`.
- [ ] **Step 4:** Sửa `UserController`: `index` lọc/paginate trên `UserAccount` (blade dùng `$row->RoleName` thay `$row->role?->Name`); `store`/`update` giữ `validate` + `Hash::make`, rồi `Procedure::call('sp_user_save', [...], ['user_id' => 'bigint'])`, bỏ kiểm tra tự khóa trong PHP; `destroy` gọi `tx_user_remove` (`['action' => 'nvarchar(10)']`), `deleted` → `'Xóa người dùng thành công'`, `locked` → thông báo ở Step 1. `AuthController@register` gọi `sp_user_register` rồi `Auth::loginUsingId`. `AuditLogController@index`: 20 dòng/trang, mới nhất trước, kèm tên actor.
- [ ] **Step 5:** `php artisan test` → PASS.
- [ ] **Step 6:** Commit `feat(db): TV5 người dùng – fn_user_has_role, vw_user_accounts, sp_user_save, trg_users_audit, tx_user_remove`.

---

### Task 3: TV1 – Danh mục & Sản phẩm

**Files:**
- Create: `database/sql/tv1/fn_stock_status.sql`, `vw_product_list.sql`, `sp_product_save.sql`, `trg_products_delete.sql`, `tx_category_merge.sql`
- Create: `app/Models/Views/ProductListItem.php`
- Modify: `ProductController.php` (index/store/update/destroy), `CategoryController.php` (+ `merge`), `StockController.php@index`, `ReportController.php@inventory`, `resources/views/products/index.blade.php`, `stocks/index.blade.php`, `categories/show.blade.php` (form gộp), `routes/web.php` (nhóm `role:admin,manager`: `Route::post('categories/{category}/merge', [CategoryController::class, 'merge'])->name('categories.merge')`)
- Test: `tests/Feature/Database/Tv1ProductObjectsTest.php`

**Interfaces:**
- Produces (SQL):
  - `dbo.fn_stock_status(@quantity INT, @min_stock INT) RETURNS NVARCHAR(10)` → `'out'` khi `@quantity <= 0`, `'low'` khi `@quantity < @min_stock`, còn lại `'ok'`.
  - `vw_product_list`: `Id, Code, Name, Unit, ImportPrice, SalePrice, Quantity, MinStock, FK_Category, CategoryName, StockValue (= Quantity * ImportPrice), StockStatus (= dbo.fn_stock_status)`.
  - `sp_product_save(@id BIGINT, @code NVARCHAR(30), @name NVARCHAR(200), @unit NVARCHAR(30), @import_price DECIMAL(15,2), @sale_price DECIMAL(15,2), @min_stock INT, @description NVARCHAR(MAX), @category_id BIGINT, @product_id BIGINT OUTPUT)` – không bao giờ ghi `Quantity`. Lỗi: mã trùng (bỏ qua chính nó) → `N'Mã sản phẩm <code> đã tồn tại'`; giá âm → `N'Giá không được âm'`; danh mục không có → `N'Danh mục không tồn tại'`.
  - `trg_products_delete` (INSTEAD OF DELETE ON `Products`): nếu bất kỳ dòng nào trong `deleted` có `StockMovements` hoặc dòng chi tiết phiếu nhập/xuất → `THROW 50000, N'Sản phẩm đã phát sinh nhập/xuất kho, không thể xóa', 1`; ngược lại `DELETE FROM Products WHERE Id IN (SELECT Id FROM deleted)`. (Phải là INSTEAD OF: với AFTER, khóa ngoại NO ACTION báo lỗi 547 trước khi trigger chạy.)
  - `tx_category_merge(@from_id BIGINT, @to_id BIGINT, @moved INT OUTPUT)` – `@from_id = @to_id` → `N'Không thể gộp danh mục vào chính nó'`; một trong hai không tồn tại → `N'Danh mục không tồn tại'`; chuyển mọi sản phẩm sang `@to_id` (`@moved = @@ROWCOUNT`), xóa danh mục nguồn.
- Produces (PHP): `App\Models\Views\ProductListItem` (`vw_product_list`, khóa `Id`, chỉ-đọc như `UserAccount`), `isLowStock(): bool` (`StockStatus !== 'ok'`).

- [ ] **Step 1: Viết test thất bại** `Tv1ProductObjectsTest`:
  - `test_fn_stock_status`: `(0,5)→'out'`, `(3,5)→'low'`, `(5,5)→'ok'`.
  - `test_view_columns_and_value`: `Quantity=4, ImportPrice=2500` → `StockValue == 10000`, `CategoryName` đúng.
  - `test_sp_product_save_vietnamese_and_duplicate` (Review Focus 1): tạo `Code='SP-Á1', Name='Bàn phím cơ'` → `Product::find(id)->Name === 'Bàn phím cơ'`; tạo lại cùng mã → `BusinessException` `'Mã sản phẩm SP-Á1 đã tồn tại'`; sửa chính nó giữ mã → OK.
  - `test_trigger_blocks_delete_with_movement`: sản phẩm có 1 `StockMovement` → `Product::find()->delete()` ném `QueryException` (`errorInfo[1] == 50000`); web `DELETE /products/{id}` (manager) → session `error` = thông báo trigger; sản phẩm không có phát sinh → xóa được.
  - `test_tx_category_merge`: A có 2 sản phẩm, B rỗng → `moved = 2`, A bị xóa, 2 sản phẩm thuộc B; gộp A vào A → `'Không thể gộp danh mục vào chính nó'`; web `POST /categories/{A}/merge` `target_id=B` (manager) → redirect `categories.show` của B với `success`; staff → 403.
- [ ] **Step 2:** `php artisan test --filter=Tv1` → FAIL.
- [ ] **Step 3:** Viết 5 file SQL, `php artisan db:objects`.
- [ ] **Step 4:** `ProductController@index` và `StockController@index` query `ProductListItem` (tổng giá trị = `SUM(StockValue)`); blade dùng `$row->CategoryName`, `$row->isLowStock()`. `store`/`update` gọi `sp_product_save` (giữ `rules()`); `destroy` bỏ kiểm tra `StockMovement::exists()` – để trigger báo lỗi. `ReportController@inventory` đọc `vw_product_list` (lọc `low` = `StockStatus <> 'ok'`). `CategoryController@merge(Request, Category)`: validate `target_id` `required|exists:Categories,Id`, gọi `tx_category_merge`, thông báo `"Đã chuyển {moved} sản phẩm sang danh mục {tên B}"`.
- [ ] **Step 5:** `php artisan test` → PASS.
- [ ] **Step 6:** Commit `feat(db): TV1 sản phẩm – vw_product_list, fn_stock_status, sp_product_save, trg_products_delete, tx_category_merge`.

---

### Task 4: TV2 – Phiếu nhập (+ procedure phụ trợ phiếu)

**Files:**
- Create: `database/sql/tv2/fn_next_receipt_code.sql`, `vw_import_receipts.sql`, `sp_import_save.sql`, `trg_import_receipts_update.sql`, `tx_import_approve.sql`
- Create: `database/sql/shared/sp_receipt_cancel.sql`, `sp_receipt_delete_draft.sql`
- Create: `app/Models/Views/ImportReceiptListItem.php`
- Modify: `app/Services/StockService.php`, `ImportReceiptController.php@index`, `resources/views/imports/index.blade.php`, `database/seeders/ReceiptSeeder.php` (dòng 112: `$service->cancel($receipt, $approver)` – chạy CLI không có `auth()->user()`, thiếu actor sẽ bị `sp_receipt_cancel` từ chối)
- Test: `tests/Feature/Database/Tv2ImportObjectsTest.php`

**Interfaces:**
- Consumes: `dbo.fn_user_has_role` (Task 2), `Procedure` (Task 1).
- Produces (SQL):
  - `dbo.fn_next_receipt_code(@prefix NCHAR(2)) RETURNS NVARCHAR(30)` – `'PN'` → `ImportReceipts`, `'PX'` → `ExportReceipts`, `'KK'` → `StockAdjustments`; kết quả `@prefix + RIGHT('00000' + CAST(n AS NVARCHAR), 5)` với `n = ISNULL(MAX(TRY_CAST(SUBSTRING(Code, 3, 10) AS INT)), 0) + 1`; bảng rỗng → `PN00001`. Prefix khác → NULL.
  - `vw_import_receipts`: `Id, Code, Status, ReceiptDate, TotalAmount, Note, FK_Supplier, SupplierName, FK_CreatedBy, CreatorName, FK_ApprovedBy, ApproverName, ApprovedAt, ItemCount, CreatedAt`.
  - `sp_import_save(@id BIGINT, @supplier_id BIGINT, @receipt_date DATE, @note NVARCHAR(255), @user_id BIGINT, @details NVARCHAR(MAX), @receipt_id BIGINT OUTPUT)` – `@details` = JSON `[{"FK_Product":1,"Quantity":10,"Price":1000}, …]` (PHP đã điền giá mặc định), đọc bằng `OPENJSON(@details) WITH (FK_Product BIGINT '$.FK_Product', Quantity INT '$.Quantity', Price DECIMAL(15,2) '$.Price')`. Thêm: `Code = dbo.fn_next_receipt_code(N'PN')`, `Status='draft'`, `FK_CreatedBy=@user_id`, `@receipt_id = SCOPE_IDENTITY()`. Sửa: đọc đầu phiếu `WITH (UPDLOCK, ROWLOCK)`, không phải nháp → `N'Phiếu <Code> không còn ở trạng thái nháp'`; xóa chi tiết cũ. Chèn chi tiết với `Amount = Quantity * Price`, rồi `TotalAmount = SUM(Amount)`, `UpdatedAt`. Dùng khung transaction.
  - `trg_import_receipts_update` (AFTER UPDATE ON `ImportReceipts`), kiểm tra theo tập, theo thứ tự: có dòng `deleted.Status <> 'draft'` → `N'Phiếu <Code> không còn ở trạng thái nháp'` (Code của dòng đầu tiên vi phạm); có `inserted.Status` ngoài 3 giá trị → `N'Trạng thái phiếu không hợp lệ: <Status>'`; có `inserted.Status='approved' AND FK_ApprovedBy IS NULL` → `N'Phiếu đã duyệt phải có người duyệt'`. (THROW trong trigger tự rollback câu lệnh.)
  - `tx_import_approve(@receipt_id BIGINT, @approver_id BIGINT, @approved_at DATETIME2)` – `@approved_at` NULL = `SYSDATETIME()`. Thuật toán (thứ tự cố định để tránh deadlock):
    ```sql
    -- 1. dbo.fn_user_has_role(@approver_id, N'admin,manager') = 0 → N'Bạn không có quyền duyệt phiếu'
    -- 2. SELECT @code = Code, @status = Status, @date = ReceiptDate
    --      FROM ImportReceipts WITH (UPDLOCK, HOLDLOCK) WHERE Id = @receipt_id
    --    không thấy → N'Phiếu không tồn tại'; @status <> 'draft' → N'Phiếu <Code> không còn ở trạng thái nháp'
    -- 3. Khóa sản phẩm: SELECT … FROM Products WITH (UPDLOCK, HOLDLOCK) WHERE Id IN (chi tiết) (theo Id)
    -- 4. UPDATE p SET p.Quantity = p.Quantity + d.Quantity, p.UpdatedAt = SYSDATETIME()
    --      FROM Products p JOIN ImportReceiptDetails d ON d.FK_Product = p.Id WHERE d.FK_ImportReceipt = @receipt_id
    -- 5. INSERT StockMovements (FK_Product, Type='import', RefType='ImportReceipt', RefId, RefCode,
    --      Quantity = d.Quantity, BalanceAfter = p.Quantity (sau bước 4), MovementDate = @date, CreatedAt)
    --    SELECT … FROM ImportReceiptDetails d JOIN Products p … ORDER BY d.Id
    -- 6. UPDATE ImportReceipts SET Status='approved', FK_ApprovedBy, ApprovedAt, UpdatedAt WHERE Id = @receipt_id
    ```
  - `sp_receipt_cancel(@type NVARCHAR(6), @receipt_id BIGINT, @actor_id BIGINT)` – `@type` ∈ `'import'|'export'` (nhánh `IF`, không SQL động); actor không phải admin/manager → `N'Bạn không có quyền hủy phiếu'`; đặt `Status='cancelled'` (trigger chặn phiếu không còn nháp).
  - `sp_receipt_delete_draft(@type NVARCHAR(6), @receipt_id BIGINT, @actor_id BIGINT)` – phiếu không nháp → `N'Phiếu <Code> không còn ở trạng thái nháp'`; actor không phải admin/manager và không phải người lập → `N'Bạn chỉ được xóa phiếu nháp do mình tạo'`; xóa (chi tiết cascade).
- Produces (PHP) – `StockService`, chữ ký giữ nguyên để controller và `ReceiptSeeder` không đổi:
  - `saveImport(array $data, User $user, ?ImportReceipt $receipt = null): ImportReceipt` → `sp_import_save` (`json_encode($data['details'])`), trả `ImportReceipt::findOrFail($out['receipt_id'])`.
  - `approveImport(ImportReceipt $receipt, User $approver, ?Carbon $at = null): ImportReceipt` → `tx_import_approve` (`$at?->format('Y-m-d H:i:s')`), trả `$receipt->fresh()`.
  - `cancel(Model $receipt, ?User $actor = null): Model` → `sp_receipt_cancel` (`$actor` null = `auth()->user()`; type suy từ class).
  - `deleteDraft(Model $receipt, ?User $actor = null): void` → `sp_receipt_delete_draft`.

- [ ] **Step 1: Viết test thất bại** `Tv2ImportObjectsTest`:
  - `test_fn_next_receipt_code`: bảng rỗng → `'PN00001'`; sau khi lưu 1 phiếu → `'PN00002'`; `'XX'` → `null`.
  - `test_sp_import_save_creates_and_updates`: tạo phiếu 2 dòng (10×1000, 2×500) → `Code='PN00001'`, `TotalAmount == 11000`, 2 chi tiết, `Amount` đúng; sửa thành 1 dòng → còn 1 chi tiết, `TotalAmount` cập nhật.
  - `test_trigger_blocks_editing_approved`: `ImportReceipt::whereKey($id)->update(['Note' => 'x'])` trên phiếu đã duyệt → `QueryException` 50000 `'Phiếu PN00001 không còn ở trạng thái nháp'`.
  - `test_tx_import_approve_updates_stock_once` (Review Focus 4): duyệt → `Products.Quantity` +10, 1 `StockMovement` `BalanceAfter=10`, `Type='import'`; duyệt lần 2 → `BusinessException` `'Phiếu PN00001 không còn ở trạng thái nháp'`, tồn vẫn 10, vẫn 1 movement.
  - `test_tx_import_approve_rejects_staff`: approver là staff → `'Bạn không có quyền duyệt phiếu'`, phiếu vẫn `draft`.
  - `test_delete_draft_ownership`: staff khác xóa → `'Bạn chỉ được xóa phiếu nháp do mình tạo'`; người lập xóa → mất phiếu và chi tiết.
  - `test_view_import_receipts`: dòng view có `SupplierName`, `CreatorName`, `ItemCount = 2`.
- [ ] **Step 2:** `php artisan test --filter=Tv2` → FAIL.
- [ ] **Step 3:** Viết 7 file SQL, `php artisan db:objects`.
- [ ] **Step 4:** Viết lại `saveImport`, `approveImport`, `cancel`, `deleteDraft` của `StockService` theo Interfaces. `saveExport`/`approveExport` và các helper chúng dùng (`nextCode`, `changeStock`, `buildDetails`, `sumAmount`, `lockDraft`, `markApproved`) giữ nguyên tới Task 5. `ImportReceiptController@index` dùng `ImportReceiptListItem` (cùng bộ lọc), model cast `ReceiptDate` `date`, blade dùng `SupplierName`/`CreatorName`.
- [ ] **Step 5:** `php artisan test` → PASS; `php artisan migrate:fresh --seed` → không lỗi (seeder đi qua procedure).
- [ ] **Step 6:** Commit `feat(db): TV2 phiếu nhập – fn_next_receipt_code, vw_import_receipts, sp_import_save, trg_import_receipts_update, tx_import_approve`.

---

### Task 5: TV3 – Phiếu xuất

**Files:**
- Create: `database/sql/tv3/fn_export_shortage_count.sql`, `vw_export_receipts.sql`, `sp_export_save.sql`, `trg_export_receipts_update.sql`, `tx_export_approve.sql`
- Create: `app/Models/Views/ExportReceiptListItem.php`
- Modify: `StockService.php` (phần xuất; xóa `nextCode`, `changeStock`, `buildDetails`, `sumAmount`, `lockDraft`, `markApproved` và mọi `DB::transaction`), `ExportReceiptController.php@index/show`, `resources/views/exports/index.blade.php`, `exports/show.blade.php`
- Test: `tests/Feature/Database/Tv3ExportObjectsTest.php`

**Interfaces:**
- Consumes: `dbo.fn_next_receipt_code(N'PX')`, `dbo.fn_user_has_role`, `sp_receipt_cancel`, `sp_receipt_delete_draft`.
- Produces (SQL):
  - `dbo.fn_export_shortage_count(@receipt_id BIGINT) RETURNS INT` – số dòng chi tiết có `d.Quantity > Products.Quantity`.
  - `vw_export_receipts`: như `vw_import_receipts`, thay `FK_Supplier/SupplierName` bằng `FK_Customer/CustomerName`.
  - `sp_export_save(...)`: chữ ký và hành vi như `sp_import_save`, `@customer_id` thay `@supplier_id`, mã `PX…`.
  - `trg_export_receipts_update`: như `trg_import_receipts_update` trên `ExportReceipts`.
  - `tx_export_approve(@receipt_id BIGINT, @approver_id BIGINT, @approved_at DATETIME2)` – như `tx_import_approve` với `Type='export'`, `RefType='ExportReceipt'`, `Quantity = -d.Quantity`, trừ tồn. Sau khi khóa sản phẩm (bước 3), nếu `dbo.fn_export_shortage_count(@receipt_id) > 0`: lấy dòng thiếu đầu tiên (theo `d.Id`) gán `@msg = CONCAT(N'Sản phẩm ', Code, N' - ', Name, N' không đủ tồn (còn ', Quantity, N', cần ', d.Quantity, N')')` rồi `THROW 50000, @msg, 1` – cùng thông báo với code PHP cũ.
- Produces (PHP): `StockService::saveExport(array, User, ?ExportReceipt): ExportReceipt`, `approveExport(ExportReceipt, User, ?Carbon): ExportReceipt` (chữ ký cũ); `ExportReceiptController@show` truyền thêm `shortage` = `Procedure::scalar('fn_export_shortage_count', [$id])`; blade show hiện cảnh báo `"{n} dòng không đủ tồn, chưa thể duyệt"` khi phiếu nháp và `shortage > 0`.

- [ ] **Step 1: Viết test thất bại** `Tv3ExportObjectsTest`:
  - `test_fn_export_shortage_count`: 2 sản phẩm tồn 5, phiếu xuất 3 và 8 → `1`.
  - `test_tx_export_approve_ok`: tồn 10, xuất 4 → tồn 6, movement `Quantity=-4`, `BalanceAfter=6`, `Type='export'`.
  - `test_tx_export_approve_shortage_rolls_back`: phiếu 2 dòng, dòng 2 thiếu → `BusinessException` `'Sản phẩm <Code> - <Name> không đủ tồn (còn 5, cần 8)'`; tồn **cả hai** sản phẩm không đổi, 0 movement, phiếu vẫn `draft`.
  - `test_web_shortage_message`: manager `POST /exports/{id}/approve` phiếu thiếu tồn (tên sản phẩm 200 ký tự có dấu) → redirect với session `error` chứa đủ tên sản phẩm; tồn không đổi.
  - `test_export_show_warns_shortage`: `GET /exports/{id}` → thấy `'1 dòng không đủ tồn, chưa thể duyệt'`.
- [ ] **Step 2:** `php artisan test --filter=Tv3` → FAIL.
- [ ] **Step 3:** Viết 5 file SQL, `php artisan db:objects`.
- [ ] **Step 4:** Viết lại phần xuất `StockService`, xóa helper cũ; nối `ExportReceiptController@index` với `ExportReceiptListItem`, blade như Task 4.
- [ ] **Step 5:** `php artisan test` → PASS (toàn bộ `WebFlowTest`); `php artisan migrate:fresh --seed` → không lỗi.
- [ ] **Step 6:** Commit `feat(db): TV3 phiếu xuất – fn_export_shortage_count, vw_export_receipts, sp_export_save, trg_export_receipts_update, tx_export_approve`.

---

### Task 6: TV4 – Tồn kho & Báo cáo

**Files:**
- Create: `database/sql/tv4/fn_opening_stock.sql`, `vw_monthly_import_export.sql`, `sp_report_import_export.sql`, `trg_products_update.sql`, `tx_stock_adjust.sql`
- Modify: `StockController.php` (+ `adjust`), `resources/views/stocks/show.blade.php` (form kiểm kê cho admin/manager), `resources/views/stocks/movements.blade.php` (nhãn `adjust` = “Kiểm kê”, badge `bg-info`, không link), `DashboardController.php@monthly`, `ReportController.php@importExport/stockCard` (nhãn `adjust` → `'Kiểm kê'`), `routes/web.php` (nhóm `role:admin,manager`: `Route::post('stocks/{product}/adjust', [StockController::class, 'adjust'])->name('stocks.adjust')`)
- Test: `tests/Feature/Database/Tv4StockObjectsTest.php`

**Interfaces:**
- Consumes: `dbo.fn_user_has_role`, `dbo.fn_next_receipt_code(N'KK')`; bảng `StockAdjustments`; `StockMovement::ADJUST`.
- Produces (SQL):
  - `dbo.fn_opening_stock(@product_id BIGINT, @date DATE) RETURNS INT` = `ISNULL(SUM(Quantity), 0)` của `StockMovements` có `MovementDate < @date`.
  - `vw_monthly_import_export`: `Month (CHAR(7) 'yyyy-mm' = CONVERT(char(7), d, 126)), ImportValue, ExportValue, ImportQuantity, ExportQuantity` – giá trị từ phiếu `approved` theo `ReceiptDate`, số lượng từ `StockMovements` `Type` `import`/`export` (bỏ `adjust`); mỗi tháng có phát sinh một dòng (UNION ALL 3 nguồn rồi `GROUP BY Month`).
  - `sp_report_import_export(@from DATE, @to DATE, @category_id BIGINT)` – result set, cột và cách lọc **giống** query hiện tại của `ReportController@importExport`: `ProductCode, ProductName, Unit, CategoryName, Opening, QtyIn, QtyOut, Closing, ClosingValue`; `Opening = dbo.fn_opening_stock(p.Id, @from)`, `Closing = dbo.fn_opening_stock(p.Id, DATEADD(day, 1, @to))`; `@category_id` NULL = mọi danh mục; chỉ sản phẩm có movement `<= @to`; sắp theo `p.Code`. `adjust` dương tính vào `QtyIn`, âm vào `QtyOut`.
  - `trg_products_update` (AFTER UPDATE ON `Products`): `IF EXISTS (SELECT 1 FROM inserted WHERE Quantity < 0)` → `THROW 50000, N'Tồn kho không được âm', 1` (cả câu lệnh bị hủy).
  - `tx_stock_adjust(@product_id BIGINT, @new_quantity INT, @reason NVARCHAR(255), @user_id BIGINT, @adjustment_id BIGINT OUTPUT)` – không phải admin/manager → `N'Bạn không có quyền kiểm kê'`; khóa sản phẩm `WITH (UPDLOCK, HOLDLOCK)`; chênh lệch 0 → `N'Số lượng thực tế trùng với tồn hiện tại'`; chèn `StockAdjustments` (`Code = dbo.fn_next_receipt_code(N'KK')`), cập nhật `Products.Quantity` (trigger chặn âm), chèn `StockMovements` (`Type='adjust'`, `RefType='StockAdjustment'`, `RefId`, `RefCode`, `Quantity = chênh lệch`, `BalanceAfter = @new_quantity`, `MovementDate = CAST(SYSDATETIME() AS DATE)`).
- Produces (PHP): `StockController@adjust(Request, Product)` validate `Quantity` `required|integer` (không đặt `min:0` – để trigger chứng minh chặn âm), `Reason` `required|string|max:255`; thành công → `redirect()->route('stocks.show', $product->Id)->with('success', "Đã kiểm kê {Code}: {cũ} → {mới}")`.

- [ ] **Step 1: Viết test thất bại** `Tv4StockObjectsTest` (tạo dữ liệu bằng `StockService` của Task 4–5):
  - `test_fn_opening_stock`: nhập 10 ngày 2026-12-01, xuất 3 ngày 2026-12-05 → `fn_opening_stock(p,'2026-12-05') == 10`, `(p,'2026-12-06') == 7`.
  - `test_report_matches`: `Procedure::select('sp_report_import_export', ['2026-12-03','2026-12-31', null])` → 1 dòng `Opening=10, QtyIn=0, QtyOut=3, Closing=7`; web `GET /reports/import-export?from=2026-12-03&to=2026-12-31` (manager) thấy `7`.
  - `test_view_monthly`: dòng `Month='2026-12'` có `ImportQuantity=10`, `ExportQuantity=3`, `ImportValue` = tổng phiếu nhập đã duyệt.
  - `test_trigger_blocks_negative_stock_multi_row` (Review Focus 2): 3 sản phẩm tồn 10, 10, 2 → `DB::update('UPDATE Products SET Quantity = Quantity - 5')` → `QueryException` 50000 `'Tồn kho không được âm'`; cả 3 sản phẩm giữ nguyên tồn.
  - `test_tx_stock_adjust`: tồn 7 → kiểm kê 5 → tồn 5, `StockAdjustments.Code='KK00001'`, movement `Type='adjust'`, `Quantity=-2`, `BalanceAfter=5`; kiểm kê 5 lần nữa → `'Số lượng thực tế trùng với tồn hiện tại'`; kiểm kê -1 qua web → session `error` `'Tồn kho không được âm'` và **không** có `StockAdjustments` thứ 2 (rollback); staff `POST /stocks/{id}/adjust` → 403.
  - `test_stock_pages_show_adjust_label`: `GET /stocks/{id}` thấy `'Kiểm kê'`.
- [ ] **Step 2:** `php artisan test --filter=Tv4` → FAIL.
- [ ] **Step 3:** Viết 5 file SQL, `php artisan db:objects`.
- [ ] **Step 4:** `DashboardController@monthly` đọc `vw_monthly_import_export` (vẫn trả đủ 6 tháng, tháng thiếu = 0; bỏ đoạn `CONVERT` tạm hiện có); `ReportController@importExport` dùng `Procedure::select('sp_report_import_export', …)` (giữ CSV, totals); `stockCard` lấy tồn đầu bằng `Procedure::scalar('fn_opening_stock', …)`; viết `adjust` + form + nhãn.
- [ ] **Step 5:** `php artisan test` → PASS.
- [ ] **Step 6:** Commit `feat(db): TV4 tồn kho – fn_opening_stock, vw_monthly_import_export, sp_report_import_export, trg_products_update, tx_stock_adjust`.

---

### Task 7: Phân quyền tầng CSDL – role, user, GRANT/DENY, EXECUTE AS

**Files:**
- Create: `app/Database/DbSecurity.php`, `database/migrations/2026_12_21_000020_apply_db_security.php`, `app/Http/Middleware/UseDatabaseRole.php`
- Modify: `config/database.php` (kết nối `sqlsrv` thêm `'pooling' => false`: request chết khi chưa `REVERT` sẽ trả kết nối còn mạo danh về pool, request sau lỗi 596 “session is in the kill state”), `app/Http/Kernel.php` (nhóm `web` + `$middlewarePriority`), `app/Console/Commands/DbObjectsCommand.php`
- Test: `tests/Unit/DbSecurityTest.php`, `tests/Feature/Database/DbRoleSecurityTest.php`

**Interfaces:**
- Consumes: tên mọi đối tượng Task 2–6.
- Produces:
  - `DbSecurity::MATRIX` – mảng `role => [privilege => [object, …]]`, **chính xác** như bảng dưới.
  - `DbSecurity::statements(): array` – thuần (không chạm DB), theo thứ tự: tạo role (`IF DATABASE_PRINCIPAL_ID(N'r_qlkho_x') IS NULL CREATE ROLE r_qlkho_x;`), tạo user (`IF DATABASE_PRINCIPAL_ID(N'qlkho_x') IS NULL CREATE USER qlkho_x WITHOUT LOGIN;`), `ALTER ROLE r_qlkho_x ADD MEMBER qlkho_x;`, lồng role (`ALTER ROLE r_qlkho_guest ADD MEMBER r_qlkho_staff;`, `ALTER ROLE r_qlkho_staff ADD MEMBER r_qlkho_manager;`, `ALTER ROLE r_qlkho_manager ADD MEMBER r_qlkho_admin;`), rồi các `GRANT …` / `DENY …` dạng `GRANT EXECUTE ON dbo.tx_import_approve TO r_qlkho_manager;`. Lệnh `ADD MEMBER` bọc `IF IS_ROLEMEMBER(...) = 0` để chạy lại được.
  - `DbSecurity::apply(): void` – chạy `statements()` trên kết nối mặc định (DB hiện tại). Migration `000020`: `up()` = `apply()`; `down()` drop user rồi role (thứ tự admin → guest, gỡ member trước).
  - `UseDatabaseRole::handle`: (1) `EXEC sp_set_session_context N'app_user_id', ?` (id người đăng nhập hoặc NULL) – luôn chạy. (2) Nếu `config('qlkho.db_role_switch')`: `EXECUTE AS USER = N'qlkho_guest'`; đọc `Auth::user()`; có user mà `role` NULL → `REVERT`, `Auth::logout()`, redirect `route('login')` with `error` `'Tài khoản chưa được phân quyền'`; có role → `REVERT` rồi `EXECUTE AS USER = N'qlkho_<Code>'` (Code lấy từ whitelist `admin|manager|staff`, không nối chuỗi tùy ý). (3) Gọi `$next`, và trong `finally` chạy `REVERT` nếu đã `EXECUTE AS`. Đặt trong nhóm `web` **sau** `StartSession`, **trước** `SubstituteBindings`; thêm vào `$middlewarePriority` ngay sau `Authenticate` và trước `SubstituteBindings`.

**Ma trận quyền (schema `dbo`):**

| Role | Quyền |
|---|---|
| `r_qlkho_guest` | `SELECT` `users`, `Roles`; `UPDATE (remember_token, updated_at)` ON `users`; `EXECUTE` `sp_user_register`; **`DENY INSERT, UPDATE, DELETE`** ON `StockMovements, StockAdjustments, AuditLogs, ImportReceipts, ImportReceiptDetails, ExportReceipts, ExportReceiptDetails` (DENY lan xuống mọi role con; procedure vẫn ghi được nhờ ownership chaining) |
| `r_qlkho_staff` (thành viên của guest) | `UPDATE (password)` ON `users`; `SELECT` `Categories, Suppliers, Customers, Products, ImportReceipts, ImportReceiptDetails, ExportReceipts, ExportReceiptDetails, StockMovements, StockAdjustments`; `SELECT` `vw_product_list, vw_import_receipts, vw_export_receipts, vw_monthly_import_export`; `EXECUTE` `sp_import_save, sp_export_save, sp_receipt_delete_draft, fn_export_shortage_count` |
| `r_qlkho_manager` (thành viên của staff) | `INSERT, UPDATE, DELETE` `Categories, Suppliers, Customers`; `DELETE` `Products`; `EXECUTE` `sp_product_save, tx_category_merge, tx_import_approve, tx_export_approve, sp_receipt_cancel, sp_report_import_export, tx_stock_adjust, fn_opening_stock` |
| `r_qlkho_admin` (thành viên của manager) | `SELECT` `vw_user_accounts, AuditLogs`; `EXECUTE` `sp_user_save, tx_user_remove` |

Không role nào có `INSERT/UPDATE` trực tiếp trên `Products`; hàm dùng bên trong procedure/view (`fn_stock_status`, `fn_next_receipt_code`, `fn_user_has_role`) không cần cấp vì ownership chaining.

- [ ] **Step 1: Viết test thất bại** `tests/Unit/DbSecurityTest.php` (không cần DB):
  - `test_statements_contain_key_grants`: `statements()` chứa `'GRANT EXECUTE ON dbo.tx_import_approve TO r_qlkho_manager;'` và `'ALTER ROLE r_qlkho_staff ADD MEMBER r_qlkho_manager;'` (trong khối `IF`).
  - `test_stock_tables_denied_for_guest_tree`: có câu `DENY INSERT, UPDATE, DELETE ON dbo.StockMovements TO r_qlkho_guest;`; không câu nào `GRANT INSERT`/`GRANT UPDATE` trên `dbo.Products`.
  - `test_every_procedure_in_sql_dir_is_granted`: mọi file `sp_*.sql`/`tx_*.sql` trong `database/sql` xuất hiện trong ít nhất một `GRANT EXECUTE` (bắt quên cấp quyền khi thêm procedure).
- [ ] **Step 2: Viết test thất bại** `DbRoleSecurityTest` (dùng `TruncatesDatabase`; `config(['qlkho.db_role_switch' => true])` trong `setUp`; helper `asDbUser(string $user, callable $fn)` = `EXECUTE AS USER` / `try { $fn() } finally { REVERT }`):
  - `test_staff_denied_direct_write`: dưới `qlkho_staff`, `UPDATE Products SET Quantity = 999` → `QueryException` `errorInfo[1] == 229`; `INSERT INTO StockMovements …` → 229.
  - `test_staff_can_call_allowed_procedure`: dưới `qlkho_staff`, `Procedure::call('sp_import_save', …)` thành công (ownership chaining); `Procedure::call('tx_import_approve', …)` → 229.
  - `test_manager_cannot_read_user_view`: dưới `qlkho_manager`, `SELECT * FROM vw_user_accounts` → 229; dưới `qlkho_admin` → OK.
  - `test_middleware_impersonates`: route test tạm (đăng ký trong test, nhóm `web`+`auth`) trả `DB::selectOne('SELECT USER_NAME() AS u')->u` → với staff đăng nhập trả `'qlkho_staff'`; sau request `USER_NAME()` trên kết nối test là `'dbo'` (đã REVERT). Manager duyệt phiếu qua web → tồn tăng.
  - `test_reconnect_after_unreverted_impersonation`: `EXECUTE AS USER = N'qlkho_staff'`, không `REVERT`, `DB::disconnect()` → câu truy vấn kế tiếp chạy được và `USER_NAME()` là `'dbo'`.
  - `test_user_without_role_is_logged_out` (Review Focus 5): user `FK_Role = null` `GET /stocks` → redirect `/login`, session `error` `'Tài khoản chưa được phân quyền'`.
  - `test_audit_actor_is_web_user`: admin khóa staff qua `PUT /users/{id}` → `AuditLogs.FK_Actor = admin.id`.
  - `test_all_pages_render_with_db_roles`: chạy lại danh sách trang của `WebFlowTest::test_all_pages_render` với role switch bật, lần lượt staff (chỉ các trang staff được vào), manager, admin → không trang nào 500 (bắt thiếu GRANT).
- [ ] **Step 3:** `php artisan test --filter="DbSecurityTest|DbRoleSecurityTest"` → FAIL.
- [ ] **Step 4:** Viết `DbSecurity`, migration, middleware, đăng ký Kernel; `db:objects` gọi `DbSecurity::apply()` sau khi nạp đối tượng.
- [ ] **Step 5:** `php artisan test` → toàn bộ PASS. `php artisan migrate` trên `QLKho2`, chạy `php artisan serve --port=8002`, đăng nhập lần lượt `staff@`, `manager@`, `admin@qlkho.test` và đi qua: tạo phiếu, duyệt, kiểm kê, báo cáo, quản lý người dùng, nhật ký – không trang nào lỗi 500.
- [ ] **Step 6:** Commit `feat(db): phân quyền SQL Server – database role/user, GRANT/DENY, EXECUTE AS theo vai trò`.

---

### Task 8: Tài liệu nộp bài

**Files:**
- Create: `docs/DATABASE_OBJECTS.md`
- Modify: `README.md` (mục “Cơ sở dữ liệu”: bảng mới, lệnh `php artisan db:objects`, biến `DB_ROLE_SWITCH`), `docs/MODULES.md` (luồng Nhập–Xuất: sơ đồ tuần tự đổi thành `StockService → EXEC tx_export_approve`; ma trận quyền thêm cột tầng CSDL)

- [ ] **Step 1:** `docs/DATABASE_OBJECTS.md` gồm: bảng phân công 25 đối tượng kèm link tới file `.sql`; mỗi đối tượng 1 dòng mục đích + nơi ứng dụng gọi (controller@hàm); ma trận quyền Task 7; kịch bản demo trong SSMS:
  ```sql
  USE QLKho2;
  EXECUTE AS USER = 'qlkho_staff';
  UPDATE dbo.Products SET Quantity = 999;           -- Msg 229: bị từ chối
  EXEC dbo.tx_import_approve 1, 2, NULL;            -- Msg 229: staff không được duyệt
  SELECT TOP 5 * FROM dbo.vw_product_list;          -- được
  REVERT;
  ```
- [ ] **Step 2:** Kiểm tra số đối tượng trên `QLKho2`:
  `php artisan tinker --execute="echo DB::selectOne(\"SELECT COUNT(*) AS n FROM sys.objects WHERE is_ms_shipped = 0 AND type IN ('V','P','FN','IF','TF','TR') AND (name LIKE 'vw[_]%' OR name LIKE 'fn[_]%' OR name LIKE 'sp[_]%' OR name LIKE 'tx[_]%' OR name LIKE 'trg[_]%')\")->n;"` → `28`.
- [ ] **Step 3:** Commit `docs: danh sách đối tượng CSDL và ma trận phân quyền`.
