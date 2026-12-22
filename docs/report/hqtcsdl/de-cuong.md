# ĐỀ CƯƠNG BÀI TẬP LỚN

## 1. Tên đề tài

**Xây dựng ứng dụng quản lý kho hàng trên SQL Server.**

Nhóm kế thừa sản phẩm môn Công nghệ web là ứng dụng quản lý kho viết bằng Laravel và chuyển sang dùng SQL Server 2022. Các xử lý nghiệp vụ chính và việc phân quyền được đưa vào cơ sở dữ liệu bằng view, procedure, function, trigger, giao tác và database role.

## 2. Phạm vi chức năng theo vai trò

Ứng dụng có 3 vai trò: Quản trị viên (`admin`), Quản lý kho (`manager`) và Nhân viên kho (`staff`). Người tự đăng ký tài khoản luôn là Nhân viên kho. Phiếu nhập, phiếu xuất được lập ở trạng thái nháp và chỉ làm thay đổi tồn kho khi được duyệt.

| Chức năng | Quản trị viên | Quản lý kho | Nhân viên kho |
|---|---|---|---|
| Đăng nhập, đăng xuất, đổi mật khẩu | Có | Có | Có |
| Xem tổng quan, tồn kho, thẻ kho | Có | Có | Có |
| Xem sản phẩm, danh mục, nhà cung cấp, khách hàng | Có | Có | Có |
| Lập phiếu nhập, phiếu xuất nháp | Có | Có | Có |
| Sửa, xóa phiếu nháp | Mọi phiếu | Mọi phiếu | Phiếu tự lập |
| Duyệt, hủy phiếu nhập, phiếu xuất | Có | Có | Không |
| Thêm, sửa, xóa sản phẩm, danh mục, nhà cung cấp, khách hàng; gộp danh mục | Có | Có | Không |
| Kiểm kê tồn kho | Có | Có | Không |
| Xem báo cáo, xuất CSV, in | Có | Có | Không |
| Quản lý người dùng, xem nhật ký tài khoản | Có | Không | Không |

## 3. Danh sách bảng dữ liệu

Cơ sở dữ liệu `QLKho2` gồm 13 bảng nghiệp vụ dưới đây (không kể các bảng phụ do Laravel tạo).

| Bảng | Nội dung lưu trữ |
|---|---|
| `Roles` | Vai trò người dùng |
| `users` | Tài khoản: họ tên, email, mật khẩu đã băm, vai trò, trạng thái |
| `Categories` | Danh mục sản phẩm |
| `Products` | Sản phẩm: mã, tên, đơn vị tính, danh mục, giá nhập, giá bán, tồn hiện tại, tồn tối thiểu |
| `Suppliers` | Nhà cung cấp |
| `Customers` | Khách hàng |
| `ImportReceipts` | Đầu phiếu nhập: nhà cung cấp, người lập/duyệt, trạng thái |
| `ImportReceiptDetails` | Chi tiết phiếu nhập: sản phẩm, số lượng, đơn giá, thành tiền |
| `ExportReceipts` | Đầu phiếu xuất: khách hàng, người lập/duyệt, trạng thái |
| `ExportReceiptDetails` | Chi tiết phiếu xuất: sản phẩm, số lượng, đơn giá, thành tiền |
| `StockMovements` | Thẻ kho: mỗi lần tồn thay đổi và số dư sau đó |
| `StockAdjustments` | Phiếu kiểm kê: sản phẩm, tồn trước kiểm kê, số đếm thực tế, lý do, người lập |
| `AuditLogs` | Nhật ký thay đổi tài khoản |

## 4. Mô hình phân quyền dự kiến

Nhóm dùng mô hình phân quyền theo vai trò (RBAC), kiểm soát ở 2 tầng:

- Tầng ứng dụng: middleware `role:` của Laravel chặn đường dẫn không thuộc vai trò; riêng phiếu nháp còn kiểm tra người lập.
- Tầng cơ sở dữ liệu: 4 database role lồng nhau, role sau kế thừa quyền của role trước. Mỗi role có một database user `WITHOUT LOGIN`; mỗi request chạy `EXECUTE AS USER` theo vai trò người đăng nhập rồi `REVERT`.

Ngoài 3 vai trò trên, role `r_qlkho_guest` dùng cho người chưa đăng nhập (đăng nhập, tự đăng ký) và là role nền của 3 role còn lại.

| Database role | Database user | Quyền được cấp thêm |
|---|---|---|
| `r_qlkho_guest` | `qlkho_guest` | Đọc tài khoản, vai trò để đăng nhập; tự đăng ký |
| `r_qlkho_staff` | `qlkho_staff` | Đọc dữ liệu kho; lập, sửa, xóa phiếu nháp; đổi mật khẩu |
| `r_qlkho_manager` | `qlkho_manager` | Quản lý sản phẩm, danh mục, nhà cung cấp, khách hàng; duyệt, hủy phiếu; kiểm kê; báo cáo |
| `r_qlkho_admin` | `qlkho_admin` | Quản lý người dùng; đọc nhật ký |

Cả 4 database role, kể cả `r_qlkho_admin`, bị cấm (`DENY`) `INSERT`, `UPDATE`, `DELETE` trực tiếp trên các bảng phiếu, bảng chi tiết phiếu, thẻ kho, phiếu kiểm kê và nhật ký; dữ liệu ở các bảng này chỉ thay đổi thông qua procedure và trigger. Quyền trong cơ sở dữ liệu chủ yếu là `EXECUTE` trên procedure và `SELECT` trên bảng, view; riêng quản lý kho và quản trị viên được ghi trực tiếp vào danh mục, nhà cung cấp, khách hàng và được xóa sản phẩm.

## 5. Danh sách 25 đối tượng cơ sở dữ liệu

Mỗi thành viên làm 5 đối tượng: 1 view, 1 procedure, 1 function, 1 trigger và 1 giao tác. Giao tác (tên bắt đầu bằng `tx_`) là procedure thực hiện một nghiệp vụ gồm nhiều thao tác phải cùng thành công hoặc cùng hủy; ví dụ duyệt phiếu xuất vừa trừ tồn, vừa ghi thẻ kho, vừa đổi trạng thái phiếu. Một số procedure `sp_` cũng dùng `BEGIN TRAN`, nhưng chỉ để lưu, hủy hoặc xóa phiếu nháp, chưa ảnh hưởng tồn kho. Cột TV là số thứ tự thành viên.

| TV | Loại đối tượng | Tên đối tượng | Mục đích |
|---|---|---|---|
| 1 | View | `vw_product_list` | Sản phẩm, danh mục, trạng thái tồn |
| 1 | Procedure | `sp_product_save` | Thêm, sửa sản phẩm, kiểm tra dữ liệu |
| 1 | Function | `fn_stock_status` | Xếp loại: hết hàng, sắp hết, đủ |
| 1 | Trigger | `trg_products_delete` | Không xóa sản phẩm có phiếu, thẻ kho |
| 1 | Giao tác | `tx_category_merge` | Gộp hai danh mục sản phẩm |
| 2 | View | `vw_import_receipts` | Danh sách phiếu nhập kèm tên |
| 2 | Procedure | `sp_import_save` | Lưu phiếu nhập nháp và chi tiết |
| 2 | Function | `fn_next_receipt_code` | Sinh mã phiếu kế tiếp |
| 2 | Trigger | `trg_import_receipts_update` | Chặn sửa phiếu nhập đã duyệt, đã hủy |
| 2 | Giao tác | `tx_import_approve` | Duyệt phiếu nhập, cộng tồn kho |
| 3 | View | `vw_export_receipts` | Danh sách phiếu xuất kèm tên |
| 3 | Procedure | `sp_export_save` | Lưu phiếu xuất nháp và chi tiết |
| 3 | Function | `fn_export_shortage_count` | Đếm số dòng phiếu xuất thiếu tồn |
| 3 | Trigger | `trg_export_receipts_update` | Chặn sửa phiếu xuất đã duyệt, đã hủy |
| 3 | Giao tác | `tx_export_approve` | Duyệt phiếu xuất, trừ tồn kho |
| 4 | View | `vw_monthly_import_export` | Tổng nhập, xuất theo tháng |
| 4 | Procedure | `sp_report_import_export` | Báo cáo Nhập – Xuất – Tồn theo kỳ |
| 4 | Function | `fn_opening_stock` | Tính tồn đầu của một ngày |
| 4 | Trigger | `trg_products_update` | Không cho tồn kho bị âm |
| 4 | Giao tác | `tx_stock_adjust` | Kiểm kê, chỉnh tồn, ghi thẻ kho |
| 5 | View | `vw_user_accounts` | Danh sách tài khoản, ẩn mật khẩu |
| 5 | Procedure | `sp_user_save` | Thêm, sửa tài khoản |
| 5 | Function | `fn_user_has_role` | Kiểm tra vai trò của tài khoản |
| 5 | Trigger | `trg_users_audit` | Nhật ký đổi vai trò, khóa, mật khẩu |
| 5 | Giao tác | `tx_user_remove` | Xóa hoặc khóa tài khoản |

Ngoài 25 đối tượng trên, nhóm viết thêm 3 procedure dùng chung: `sp_receipt_cancel` (hủy phiếu nháp), `sp_receipt_delete_draft` (xóa phiếu nháp) và `sp_user_register` (đăng ký tài khoản).

## 6. Phân công và tiến độ

Mỗi người phụ trách trọn một mảng: SQL, phần web, kiểm thử và báo cáo.

Báo cáo gồm 3 chương. Chương 1, Tóm tắt phân tích và thiết kế hệ thống: 1.1 Mô tả chung bài toán quản lý; 1.2 Phân tích và thiết kế hệ thống, trong đó 1.2.1.1 Biểu đồ swimlane/hoạt động của các luồng nghiệp vụ chính, 1.2.1.2 Biểu đồ ca sử dụng, 1.2.1.3 Biểu đồ luồng giao diện, 1.2.1.4 Thiết kế CSDL quan hệ. Chương 2, Thiết kế phân quyền ứng dụng: 2.1 Tổng quan về các mô hình phân quyền; 2.2 Thiết kế phân quyền cho hệ thống. Chương 3, Thiết kế các đối tượng dữ liệu ứng dụng: 3.1 Xây dựng view; 3.2 Xây dựng procedure; 3.3 Xây dựng function; 3.4 Xây dựng trigger; 3.5 Xây dựng giao tác; 3.6 Ứng dụng đối tượng dữ liệu.

| Thành viên | Mảng phụ trách | Việc chung | Phần báo cáo |
|---|---|---|---|
| Thành viên 1 (nhóm trưởng) | Danh mục, Sản phẩm | Quản lý mã nguồn, gộp code, đóng gói | 1.1, 1.2.1.2; biên tập 3.1, 3.6 |
| Thành viên 2 | Phiếu nhập | Kiểm thử kịch bản demo | 1.2.1.1; biên tập 3.2 |
| Thành viên 3 | Phiếu xuất | Công cụ ghép và dàn trang báo cáo | 1.2.1.3; biên tập 3.5 |
| Thành viên 4 | Tồn kho, Báo cáo | Xuất script cơ sở dữ liệu và đối tượng | 1.2.1.4; biên tập 3.3 |
| Thành viên 5 | Người dùng, Phân quyền | Kiểm tra bảo mật lần cuối | Chương 2; biên tập 3.4 |

Ở mục 3.1 đến 3.6, mỗi người tự viết phần đối tượng và luồng ứng dụng của mình. Các đợt thực hiện theo thứ tự sau; ngày cụ thể của đợt 1 đến đợt 5 sẽ được chốt khi có hạn nộp bài.

| Đợt thực hiện | Công việc | Kết quả |
|---|---|---|
| 0. Đề cương | Chốt đề tài, phạm vi, phân công | Báo cáo đề cương thứ 5, tuần 7 |
| 1. Nền | Nạp đối tượng SQL, 2 function chung | Mã chung cho cả nhóm |
| 2. Đối tượng | 5 người viết song song, nối vào web | 25 đối tượng chạy, kiểm thử đạt |
| 3. Phân quyền | Cài database role; phân tích, thiết kế | Mỗi vai trò chỉ làm đúng việc mình |
| 4. Báo cáo | Viết 3 chương, chụp minh họa | Báo cáo đủ nội dung |
| 5. Nộp bài | Đóng gói mã nguồn, script, báo cáo Word và PDF | Gói nộp chạy được trên máy sạch |

## Câu hỏi xin ý kiến giảng viên

**Câu 1.** Số đối tượng tối thiểu được tính theo nhóm hay theo từng thành viên?

Trả lời: ……………………………………………………………

**Câu 2.** Phân quyền bằng `EXECUTE AS USER` với user `WITHOUT LOGIN` có được chấp nhận không, hay cần tạo login SQL Server riêng cho từng vai trò?

Trả lời: ……………………………………………………………

**Câu 3.** Hạn nộp bài cuối cùng là ngày nào?

Trả lời: ……………………………………………………………
