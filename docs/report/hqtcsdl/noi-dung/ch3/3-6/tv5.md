### 3.6.5. Người dùng, Phân quyền

Tình huống: quản trị viên đổi vai trò một tài khoản, xóa hai tài khoản, thử tự đổi quyền của mình, rồi xem lại nhật ký.

Trước mỗi thao tác, middleware `UseDatabaseRole` chuyển sang database user của vai trò đang đăng nhập (ở đây là `qlkho_admin`) và ghi mã người dùng vào `SESSION_CONTEXT`. Nhờ đó `trg_users_audit` biết ai là người thực hiện.

**Bước 1. Đổi vai trò và xóa tài khoản.** Danh sách người dùng (`UserController@index`) đọc `vw_user_accounts`. Quản trị viên sửa tài khoản 10 từ nhân viên kho thành quản lý kho; `UserController@update` gọi `sp_user_save`. Tiếp theo, bấm Xóa ở tài khoản 5 và tài khoản 9; `UserController@destroy` gọi `tx_user_remove`. Tài khoản 5 chưa có phiếu nên bị xóa hẳn. Tài khoản 9 đã lập phiếu nên chỉ bị khóa; trang dựa vào giá trị `@action OUTPUT` để hiện thông báo tương ứng.

![Tài khoản 9 bị khóa thay vì bị xóa](img/web_nguoi_dung_khoa.png)

**Bước 2. Tự đổi quyền của mình.** Quản trị viên mở trang sửa của chính mình (`UserController@edit`), chọn quyền Quản lý kho và bấm Sửa. `sp_user_save` so sánh `@id` với `@actor_id`, thấy trùng nhau và vai trò bị thay đổi nên báo lỗi. Quy tắc này tránh việc quản trị viên duy nhất tự làm mất quyền và không còn ai quản lý được người dùng.

![Lỗi từ sp_user_save khi tự đổi quyền](img/web_nguoi_dung_loi.png)

**Bước 3. Xem nhật ký.** Trang Nhật ký (`AuditLogController@index`) đọc bảng `AuditLogs`, mới nhất ở trên. Dòng `role_changed` và các dòng `locked`, `unlocked` do `trg_users_audit` ghi; dòng `deleted` do `tx_user_remove` ghi. Tài khoản 9 có ba dòng vì sau lần khóa đầu, tài khoản được mở khóa rồi khóa lại để chụp ảnh.

![Nhật ký thay đổi tài khoản](img/web_nguoi_dung_nhat_ky.png)

Lần đổi quyền bị từ chối ở bước 2 không có trong nhật ký. `sp_user_save` báo lỗi trước khi chạy lệnh `UPDATE`, nên trigger không được kích hoạt.
