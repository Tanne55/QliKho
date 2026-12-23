## 3.6. Ứng dụng đối tượng dữ liệu

Mục này cho thấy 25 đối tượng ở các mục 3.1 đến 3.5 được dùng ở đâu trên ứng dụng web. Ứng dụng viết bằng Laravel; mỗi thao tác trên màn hình gửi một request đến một hàm của Controller, viết là `Controller@hàm`.

Các đối tượng được dùng theo bốn cách:

- **View:** Laravel đọc như một bảng, qua lớp model hoặc `DB::table`.
- **Procedure và giao tác:** gọi bằng lớp `App\Database\Procedure`, lớp này ghép lệnh `EXEC` có tham số và lấy lại giá trị `OUTPUT`.
- **Function:** gọi từ Controller qua cùng lớp trên, hoặc được view, procedure dùng bên trong.
- **Trigger:** không nơi nào gọi; tự chạy khi có lệnh ghi vào bảng.

Thông báo lỗi của SQL Server đến người dùng như sau. Procedure hoặc trigger báo lỗi bằng `THROW 50000`. Lớp `Procedure` nhận ra mã 50000, bỏ phần tiền tố của driver rồi chuyển thành `BusinessException`. Lệnh không đi qua lớp `Procedure` (xóa sản phẩm) thì `Handler` tự tách thông báo. Lớp `Handler` đưa người dùng về trang trước và hiện nguyên văn thông báo trong khung màu đỏ. Lỗi 23000 (vi phạm khóa ngoại hoặc trùng khóa) thì hiện một câu chung là dữ liệu đang được sử dụng ở nơi khác. Lỗi 22003 (tràn số, ví dụ thành tiền quá lớn) khi gửi form thì hiện câu “Số lượng hoặc đơn giá quá lớn”.

Bảng dưới đây liệt kê nơi dùng của từng đối tượng. Dòng nào ghi “qua” nghĩa là web không gọi trực tiếp mà đi qua đối tượng khác.

| Đối tượng | Người làm | Màn hình | Controller@hàm |
|---|---|---|---|
| `vw_product_list` | tên TV1 | Sản phẩm, Tồn kho, Tổng quan, Báo cáo tồn kho | `ProductController@index`, `StockController@index`, `DashboardController@index`, `ReportController@inventory` |
| `fn_stock_status` | tên TV1 | Như dòng trên | Qua `vw_product_list` |
| `sp_product_save` | tên TV1 | Thêm, sửa sản phẩm | `ProductController@store`, `ProductController@update` |
| `trg_products_delete` | tên TV1 | Xóa sản phẩm | Chạy khi `ProductController@destroy` |
| `tx_category_merge` | tên TV1 | Chi tiết danh mục, phần Gộp danh mục | `CategoryController@merge` |
| `vw_import_receipts` | tên TV2 | Danh sách phiếu nhập | `ImportReceiptController@index` |
| `fn_next_receipt_code` | tên TV2 | Tạo phiếu nhập, phiếu xuất, kiểm kê | Qua `sp_import_save`, `sp_export_save`, `tx_stock_adjust` |
| `sp_import_save` | tên TV2 | Tạo, sửa phiếu nhập | `ImportReceiptController@store`, `ImportReceiptController@update` |
| `trg_import_receipts_update` | tên TV2 | Tạo, sửa, duyệt, hủy phiếu nhập | Chạy khi `ImportReceiptController@store`, `@update`, `@approve`, `@cancel` |
| `tx_import_approve` | tên TV2 | Chi tiết phiếu nhập, nút Duyệt phiếu | `ImportReceiptController@approve` |
| `vw_export_receipts` | tên TV3 | Danh sách phiếu xuất | `ExportReceiptController@index` |
| `fn_export_shortage_count` | tên TV3 | Chi tiết phiếu xuất, dòng cảnh báo thiếu tồn | `ExportReceiptController@show`; qua `tx_export_approve` |
| `sp_export_save` | tên TV3 | Tạo, sửa phiếu xuất | `ExportReceiptController@store`, `ExportReceiptController@update` |
| `trg_export_receipts_update` | tên TV3 | Tạo, sửa, duyệt, hủy phiếu xuất | Chạy khi `ExportReceiptController@store`, `@update`, `@approve`, `@cancel` |
| `tx_export_approve` | tên TV3 | Chi tiết phiếu xuất, nút Duyệt phiếu | `ExportReceiptController@approve` |
| `vw_monthly_import_export` | tên TV4 | Tổng quan, nhập xuất theo tháng | `DashboardController@index` |
| `fn_opening_stock` | tên TV4 | Báo cáo Thẻ kho, Nhập - Xuất - Tồn | `ReportController@stockCard`; qua `sp_report_import_export` |
| `sp_report_import_export` | tên TV4 | Báo cáo Nhập - Xuất - Tồn | `ReportController@importExport` |
| `trg_products_update` | tên TV4 | Duyệt phiếu, kiểm kê, sửa sản phẩm, gộp danh mục | Chạy khi `ImportReceiptController@approve`, `ExportReceiptController@approve`, `StockController@adjust`, `ProductController@update`, `CategoryController@merge` |
| `tx_stock_adjust` | tên TV4 | Thẻ kho của sản phẩm, nút Kiểm kê | `StockController@adjust` |
| `vw_user_accounts` | tên TV5 | Danh sách người dùng | `UserController@index` |
| `fn_user_has_role` | tên TV5 | Lưu, duyệt, hủy, xóa phiếu; kiểm kê; quản lý người dùng | Qua `sp_import_save`, `sp_export_save`, `tx_import_approve`, `tx_export_approve`, `sp_receipt_cancel`, `sp_receipt_delete_draft`, `tx_stock_adjust`, `sp_user_save`, `tx_user_remove` |
| `sp_user_save` | tên TV5 | Thêm, sửa người dùng | `UserController@store`, `UserController@update` |
| `trg_users_audit` | tên TV5 | Sửa, khóa người dùng; đổi mật khẩu; xem ở Nhật ký | Chạy khi `UserController@update`, `UserController@destroy`, `AuthController@updatePassword` |
| `tx_user_remove` | tên TV5 | Danh sách người dùng, nút Xóa | `UserController@destroy` |

Các mục sau đi theo một luồng thao tác của từng phần. Ảnh chụp từ ứng dụng thật, chạy trên cơ sở dữ liệu riêng đã nêu ở mục 3.4. Dữ liệu mẫu là ngẫu nhiên và được nạp lại trước khi chụp, nên số tồn, mã phiếu và họ tên khác với ví dụ ở mục 3.4 và 3.5.
