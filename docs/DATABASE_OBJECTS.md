# Đối tượng CSDL và phân quyền – QLKho2

SQL Server 2022, schema `dbo`. Mỗi đối tượng là một file `.sql` (`CREATE OR ALTER …`) trong
[database/sql/](../database/sql/): 25 đối tượng chia cho 5 thành viên (mỗi người 1 View, 1 Function, 1 Stored Procedure,
1 Trigger, 1 Giao tác) và 3 procedure dùng chung, tổng cộng 28.

Tiền tố tên: `vw_` view, `fn_` function, `sp_` procedure, `tx_` procedure tự quản lý transaction (`BEGIN TRAN`),
`trg_` trigger.

## 1. Nạp, kiểm tra và xuất file nộp

| Việc | Lệnh |
|---|---|
| Tạo bảng, nạp đối tượng và cấp quyền | `php artisan migrate:fresh --seed` |
| Nạp lại đối tượng và quyền sau khi sửa file `.sql` | `php artisan db:objects` |
| Gộp mọi đối tượng và lệnh phân quyền thành một file | `php artisan db:export-objects storage/app/doi-tuong.sql` |

File xuất ra (UTF-8 có BOM) chạy trên database **đã có các bảng**: mở trong SSMS, chọn đúng database rồi F5
(hoặc `sqlcmd -S localhost -E -C -d <database> -b -i <file>`). Chạy lại nhiều lần được. Tài khoản chạy cần quyền tạo
đối tượng, role và user (vd. `db_owner`).

Đếm đối tượng đã nạp (kết quả: 28):

```sql
SELECT COUNT(*) AS n
FROM sys.objects
WHERE is_ms_shipped = 0 AND type IN ('V','P','FN','IF','TF','TR')
    AND (name LIKE 'vw[_]%' OR name LIKE 'fn[_]%' OR name LIKE 'sp[_]%' OR name LIKE 'tx[_]%' OR name LIKE 'trg[_]%');
```

## 2. 25 đối tượng theo thành viên

| Thành viên | Phạm vi | View | Function | Stored Procedure | Trigger | Transaction |
|---|---|---|---|---|---|---|
| TV1 | Danh mục – Sản phẩm | [vw_product_list](../database/sql/tv1/vw_product_list.sql) | [fn_stock_status](../database/sql/tv1/fn_stock_status.sql) | [sp_product_save](../database/sql/tv1/sp_product_save.sql) | [trg_products_delete](../database/sql/tv1/trg_products_delete.sql) | [tx_category_merge](../database/sql/tv1/tx_category_merge.sql) |
| TV2 | Phiếu nhập | [vw_import_receipts](../database/sql/tv2/vw_import_receipts.sql) | [fn_next_receipt_code](../database/sql/tv2/fn_next_receipt_code.sql) | [sp_import_save](../database/sql/tv2/sp_import_save.sql) | [trg_import_receipts_update](../database/sql/tv2/trg_import_receipts_update.sql) | [tx_import_approve](../database/sql/tv2/tx_import_approve.sql) |
| TV3 | Phiếu xuất | [vw_export_receipts](../database/sql/tv3/vw_export_receipts.sql) | [fn_export_shortage_count](../database/sql/tv3/fn_export_shortage_count.sql) | [sp_export_save](../database/sql/tv3/sp_export_save.sql) | [trg_export_receipts_update](../database/sql/tv3/trg_export_receipts_update.sql) | [tx_export_approve](../database/sql/tv3/tx_export_approve.sql) |
| TV4 | Tồn kho – Báo cáo | [vw_monthly_import_export](../database/sql/tv4/vw_monthly_import_export.sql) | [fn_opening_stock](../database/sql/tv4/fn_opening_stock.sql) | [sp_report_import_export](../database/sql/tv4/sp_report_import_export.sql) | [trg_products_update](../database/sql/tv4/trg_products_update.sql) | [tx_stock_adjust](../database/sql/tv4/tx_stock_adjust.sql) |
| TV5 | Người dùng – Bảo mật | [vw_user_accounts](../database/sql/tv5/vw_user_accounts.sql) | [fn_user_has_role](../database/sql/tv5/fn_user_has_role.sql) | [sp_user_save](../database/sql/tv5/sp_user_save.sql) | [trg_users_audit](../database/sql/tv5/trg_users_audit.sql) | [tx_user_remove](../database/sql/tv5/tx_user_remove.sql) |

## 3. Mục đích và nơi ứng dụng gọi

`Controller@hàm` là nơi ứng dụng web dùng đối tượng. Trigger không được gọi trực tiếp: cột này ghi thao tác làm nó chạy.
View được đọc qua model chỉ-đọc trong [app/Models/Views/](../app/Models/Views/) (báo cáo tồn kho và thống kê theo tháng dùng `DB::table`); procedure và function gọi qua
[App\Database\Procedure](../app/Database/Procedure.php); phiếu kho đi qua
[StockService](../app/Services/StockService.php).

### TV1 – Danh mục, Sản phẩm

| Đối tượng | Mục đích | Ứng dụng gọi |
|---|---|---|
| `vw_product_list` | Sản phẩm kèm tên danh mục, giá trị tồn (`Quantity × ImportPrice`) và trạng thái tồn | `ProductController@index`, `StockController@index`, `DashboardController@index` (tồn thấp), `ReportController@inventory` |
| `fn_stock_status` | Trả `out` (hết hàng), `low` (dưới tồn tối thiểu) hoặc `ok` | Qua cột `StockStatus` của `vw_product_list` |
| `sp_product_save` | Thêm / sửa sản phẩm; chặn mã trùng, giá âm, danh mục không tồn tại; không ghi `Quantity` | `ProductController@store`, `ProductController@update` |
| `trg_products_delete` | `INSTEAD OF DELETE`: chặn xóa sản phẩm đã có thẻ kho hoặc nằm trong phiếu | `ProductController@destroy` |
| `tx_category_merge` | Chuyển mọi sản phẩm sang danh mục đích rồi xóa danh mục nguồn | `CategoryController@merge` |

### TV2 – Phiếu nhập

| Đối tượng | Mục đích | Ứng dụng gọi |
|---|---|---|
| `vw_import_receipts` | Phiếu nhập kèm tên nhà cung cấp, người lập, người duyệt, số dòng | `ImportReceiptController@index` |
| `fn_next_receipt_code` | Mã kế tiếp theo số lớn nhất đã có: `PN`, `PX`, `KK` + 5 chữ số | Trong `sp_import_save` (`ImportReceiptController@store`), `sp_export_save` (`ExportReceiptController@store`), `tx_stock_adjust` (`StockController@adjust`); người gọi giữ application lock (`sp_getapplock`) đến `COMMIT` nên không trùng mã |
| `sp_import_save` | Tạo / sửa phiếu nhập nháp: đầu phiếu, chi tiết (JSON) và tổng tiền trong một transaction | `ImportReceiptController@store`, `ImportReceiptController@update` (qua `StockService::saveImport`) |
| `trg_import_receipts_update` | Không cho sửa phiếu đã duyệt / đã hủy, chặn trạng thái lạ, phiếu duyệt phải có người duyệt | Chạy khi `sp_import_save` (`ImportReceiptController@store`, `ImportReceiptController@update`), `tx_import_approve` (`ImportReceiptController@approve`), `sp_receipt_cancel` (`ImportReceiptController@cancel`) cập nhật `ImportReceipts` |
| `tx_import_approve` | Duyệt phiếu: khóa phiếu rồi sản phẩm, cộng tồn theo tổng từng sản phẩm, ghi thẻ kho | `ImportReceiptController@approve` (qua `StockService::approveImport`) |

### TV3 – Phiếu xuất

| Đối tượng | Mục đích | Ứng dụng gọi |
|---|---|---|
| `vw_export_receipts` | Phiếu xuất kèm tên khách hàng, người lập, người duyệt, số dòng | `ExportReceiptController@index` |
| `fn_export_shortage_count` | Số dòng chi tiết thiếu tồn, xét theo tổng số lượng từng sản phẩm trong phiếu | `ExportReceiptController@show` (cảnh báo); `tx_export_approve` |
| `sp_export_save` | Tạo / sửa phiếu xuất nháp: đầu phiếu, chi tiết (JSON) và tổng tiền trong một transaction | `ExportReceiptController@store`, `ExportReceiptController@update` (qua `StockService::saveExport`) |
| `trg_export_receipts_update` | Như trigger phiếu nhập, trên `ExportReceipts` | Chạy khi `sp_export_save` (`ExportReceiptController@store`, `ExportReceiptController@update`), `tx_export_approve` (`ExportReceiptController@approve`), `sp_receipt_cancel` (`ExportReceiptController@cancel`) cập nhật `ExportReceipts` |
| `tx_export_approve` | Duyệt phiếu: khóa phiếu rồi sản phẩm, từ chối nếu thiếu tồn, trừ tồn theo tổng từng sản phẩm, ghi thẻ kho | `ExportReceiptController@approve` (qua `StockService::approveExport`) |

### TV4 – Tồn kho, Báo cáo

| Đối tượng | Mục đích | Ứng dụng gọi |
|---|---|---|
| `vw_monthly_import_export` | Giá trị (phiếu đã duyệt) và số lượng (thẻ kho, không tính kiểm kê) nhập / xuất theo tháng | `DashboardController@index` (hàm `monthly`) |
| `fn_opening_stock` | Tồn đầu ngày = tổng thẻ kho trước ngày đó | `ReportController@stockCard`; trong `sp_report_import_export` |
| `sp_report_import_export` | Báo cáo Nhập – Xuất – Tồn theo kỳ, lọc danh mục | `ReportController@importExport` |
| `trg_products_update` | Không cho tồn kho âm; một dòng âm là hủy cả câu lệnh | Chạy khi `Products` bị cập nhật (duyệt phiếu, kiểm kê, sửa sản phẩm, gộp danh mục); kiểm kê số âm ở `StockController@adjust` bị chặn tại đây |
| `tx_stock_adjust` | Kiểm kê: lập phiếu `KK`, đặt tồn theo số đếm thực tế, ghi thẻ kho loại `adjust` | `StockController@adjust` |

### TV5 – Người dùng, Bảo mật

| Đối tượng | Mục đích | Ứng dụng gọi |
|---|---|---|
| `vw_user_accounts` | Tài khoản kèm vai trò và số phiếu đã lập, không lộ mật khẩu | `UserController@index` |
| `fn_user_has_role` | 1 nếu tài khoản còn hoạt động và có một trong các vai trò | Trong `tx_import_approve` (`ImportReceiptController@approve`), `tx_export_approve` (`ExportReceiptController@approve`), `tx_stock_adjust` (`StockController@adjust`), `sp_user_save` (`UserController@store`, `UserController@update`), `tx_user_remove` (`UserController@destroy`), `sp_receipt_cancel` (`ImportReceiptController@cancel`, `ExportReceiptController@cancel`), `sp_receipt_delete_draft` (`ImportReceiptController@destroy`, `ExportReceiptController@destroy`) |
| `sp_user_save` | Thêm / sửa tài khoản; chỉ admin, không tự khóa / tự đổi quyền, chặn email trùng | `UserController@store`, `UserController@update` |
| `trg_users_audit` | Ghi `AuditLogs` khi đổi vai trò, khóa, mở khóa, đổi mật khẩu | Chạy khi `users` bị cập nhật (`UserController@update`, `UserController@destroy`, `AuthController@updatePassword`); xem tại `AuditLogController@index` |
| `tx_user_remove` | Tài khoản đã có phiếu thì khóa, chưa có thì xóa và ghi nhật ký | `UserController@destroy` |

### Dùng chung (ngoài 25)

| Đối tượng | Mục đích | Ứng dụng gọi |
|---|---|---|
| [sp_receipt_cancel](../database/sql/shared/sp_receipt_cancel.sql) | Hủy phiếu nháp (admin, manager) | `ImportReceiptController@cancel`, `ExportReceiptController@cancel` |
| [sp_receipt_delete_draft](../database/sql/shared/sp_receipt_delete_draft.sql) | Xóa phiếu nháp; nhân viên chỉ xóa phiếu của mình | `ImportReceiptController@destroy`, `ExportReceiptController@destroy` |
| [sp_user_register](../database/sql/shared/sp_user_register.sql) | Tự đăng ký, luôn là Nhân viên kho | `AuthController@register` |

## 4. Phân quyền ở tầng CSDL

Cài đặt trong [DbSecurity](../app/Database/DbSecurity.php):

- 4 database role lồng nhau: `r_qlkho_guest` ⊂ `r_qlkho_staff` ⊂ `r_qlkho_manager` ⊂ `r_qlkho_admin`
  (role sau là thành viên của role trước nên kế thừa quyền).
- Mỗi role có một database user `WITHOUT LOGIN` (`qlkho_guest`, `qlkho_staff`, `qlkho_manager`, `qlkho_admin`),
  không có mật khẩu.
- Middleware [UseDatabaseRole](../app/Http/Middleware/UseDatabaseRole.php) chạy `EXECUTE AS USER` theo vai trò người
  đăng nhập cho mỗi request (sau bước xác thực `auth`) và `REVERT` khi xong. Đặt `DB_ROLE_SWITCH=false` trong `.env` để tắt. Lệnh `artisan`
  (migrate, seed…) không qua middleware.
- Procedure, view, trigger và bảng cùng chủ `dbo` nên nhờ **ownership chaining**, role chỉ cần `EXECUTE` / `SELECT`
  trên đối tượng mà không cần quyền ghi bảng.

### Ma trận quyền

Mỗi dòng là quyền cấp thêm cho role đó; role đứng sau có cả các dòng phía trên. Riêng `DENY` thắng mọi `GRANT`,
kể cả với admin.

| Role | Quyền | Đối tượng (`dbo.`) |
|---|---|---|
| `r_qlkho_guest` | `GRANT SELECT` | `users`, `Roles` |
| `r_qlkho_guest` | `GRANT UPDATE (remember_token, updated_at)` | `users` |
| `r_qlkho_guest` | `GRANT EXECUTE` | `sp_user_register` |
| `r_qlkho_guest` | `DENY INSERT, UPDATE, DELETE` | `StockMovements`, `StockAdjustments`, `AuditLogs`, `ImportReceipts`, `ImportReceiptDetails`, `ExportReceipts`, `ExportReceiptDetails` |
| `r_qlkho_staff` | `GRANT UPDATE (password)` | `users` |
| `r_qlkho_staff` | `GRANT SELECT` | `Categories`, `Suppliers`, `Customers`, `Products`, `ImportReceipts`, `ImportReceiptDetails`, `ExportReceipts`, `ExportReceiptDetails`, `StockMovements`, `StockAdjustments`, `vw_product_list`, `vw_import_receipts`, `vw_export_receipts`, `vw_monthly_import_export` |
| `r_qlkho_staff` | `GRANT EXECUTE` | `sp_import_save`, `sp_export_save`, `sp_receipt_delete_draft`, `fn_export_shortage_count` |
| `r_qlkho_manager` | `GRANT INSERT, UPDATE, DELETE` | `Categories`, `Suppliers`, `Customers` |
| `r_qlkho_manager` | `GRANT DELETE` | `Products` |
| `r_qlkho_manager` | `GRANT EXECUTE` | `sp_product_save`, `tx_category_merge`, `tx_import_approve`, `tx_export_approve`, `sp_receipt_cancel`, `sp_report_import_export`, `tx_stock_adjust`, `fn_opening_stock` |
| `r_qlkho_admin` | `GRANT SELECT` | `vw_user_accounts`, `AuditLogs` |
| `r_qlkho_admin` | `GRANT EXECUTE` | `sp_user_save`, `tx_user_remove` |

## 5. Demo phân quyền trong SSMS

Chạy trên database đã `migrate:fresh --seed`. Msg 229 = SQL Server từ chối quyền.

```sql
USE QLKho2;

-- Nhân viên kho
EXECUTE AS USER = 'qlkho_staff';
UPDATE dbo.Products SET Quantity = 999;           -- Msg 229: bị từ chối
EXEC dbo.tx_import_approve 1, 2, NULL;            -- Msg 229: staff không được duyệt
SELECT TOP 5 * FROM dbo.vw_product_list;          -- được
REVERT;

-- Quản trị viên: kế thừa mọi quyền nhưng vẫn chịu DENY
EXECUTE AS USER = 'qlkho_admin';
DELETE FROM dbo.AuditLogs;                        -- Msg 229: không xóa được nhật ký
SELECT TOP 5 * FROM dbo.vw_user_accounts;         -- được
REVERT;
```
