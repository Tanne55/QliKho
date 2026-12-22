# Quyết định đã đưa ra thay nhóm và các điểm còn để lại

Danh sách đầy đủ, theo thứ tự thời gian. Thư mục `docs/superpowers` không nằm trong gói nộp.
R = kế hoạch kỹ thuật (2026-12-21), G = kế hoạch nhóm (2026-12-22).

## Quyết định

| Mã | Quyết định | Lý do | Nếu sai thì |
|---|---|---|---|
| R1 | `tx_user_remove`: người đã lập phiếu kiểm kê thì bị khóa, không bị xóa | Khóa ngoại sẽ báo lỗi 547 | Bỏ một điều kiện |
| R2 | Không tạo repo GitHub, không mời thành viên | Việc ra ngoài máy, thuộc về nhóm | Nhóm làm sau |
| R3 | Dòng đồng tác giả trong commit ghi model đã viết | Đúng nguồn | Không ảnh hưởng code |
| R4 | "Sắp hết hàng" thống nhất theo `fn_stock_status` ở mọi trang | Hai trang không được báo khác nhau | Đổi lại 2 dòng |
| R5 | Các model của view dùng chung trait chỉ đọc | Tránh lặp code | Thừa một file nhỏ |
| R6 | Chỉ chạy `migrate:fresh` trên `QLKho2_test` | Giữ dữ liệu của `QLKho2` | `QLKho2` vẫn dùng dữ liệu mẫu cũ |
| R7 | `sp_receipt_cancel` tự kiểm tra trạng thái, không chỉ dựa vào trigger | Báo lỗi rõ hơn | Thừa một lần kiểm tra |
| R8 | Sinh mã phiếu có khóa `sp_getapplock` | Hai người tạo phiếu cùng lúc sẽ trùng mã | Thừa vài dòng |
| R9 | Duyệt phiếu cộng tồn theo tổng từng sản phẩm | Một sản phẩm nằm ở 2 dòng sẽ bị cộng thiếu | Không ảnh hưởng, web đã chặn dòng trùng |
| R10 | Thêm 2 index cho bảng chi tiết phiếu | Tránh quét cả bảng và chờ nhau | Thừa 2 index |
| R11 | Mã phiếu từ số 100000 không bị cắt | Công thức cũ quay về 00000 | Không đổi gì dưới 100000 |
| R12 | Dùng `OPTION (LOOP JOIN)` khi lưu chi tiết phiếu | Đo được 11 deadlock trong 15 giây, sau khi thêm còn 0 | Bỏ gợi ý |
| R13 | Không sửa gì cho 1 lần treo khi thử tải nặng | Chưa rõ nguyên nhân; SQL Server đang là bản gốc chưa cập nhật | Cài bản cập nhật (CU), hoặc đặt MAXDOP |
| R14 | Nhân đôi dấu `%` trong thông báo lỗi có ghép dữ liệu | `THROW` coi `%` là ký tự đặc biệt | Thừa một dòng mỗi chỗ |
| R15 | Đi thử web trên `QLKho2_test` | Duyệt phiếu thật sẽ đổi dữ liệu | Không |
| R16, G1 | Lệnh `db:export-objects` làm chung với phần tài liệu, review một lần | Việc nhỏ, liên quan nhau | Không |
| R17 | Sửa 5 lỗi câu chữ cùng lượt | Cùng 2 file | Không |
| R18 | Đợt sửa cuối của phần kỹ thuật chỉ gồm các mục được đánh dấu cần sửa | Các mục còn lại nằm ở danh sách dưới | Yêu cầu sửa thêm |
| R19 | Nhân viên đọc được cột mật khẩu (dạng băm) ở tầng CSDL: ghi vào "Giới hạn", không đổi | Database user theo vai trò, không theo từng người | Phải thêm login từng người |
| R20, G2, G4 | Một số việc chạy song song vì khác file | Nhanh hơn | Sửa bằng commit sau |
| G3 | Mã nhóm, mã lớp, tên để trống | Không bịa thông tin | Nhóm điền |
| G5 | Đề cương là bản nháp; 3 câu hỏi cho cô do nhóm hỏi | Cần người thật | Nhóm làm |
| G6 | Cho phép tiêu đề cấp 4 trong báo cáo | Mục 1.2.1.4 cần 2 phần | Thừa một cấp |
| G7 | Sửa thêm lỗi Word ẩn và dòng bảng bị tách trang | Ảnh hưởng bản in | Chỉ là công cụ |
| G8, G16, G21, G23, G28 | Một số câu chữ, dàn trang và dòng `.gitignore` được sửa mà không review riêng | Sửa nhỏ, có kiểm tra | Vài câu văn, dàn trang |
| G9 | Sơ đồ quan hệ vẽ bằng draw.io từ khóa ngoại thật, không chụp Database Diagrams | SSMS phải tạo thêm bảng trong `QLKho2` | Nhóm chụp lại một hình |
| G10 | Ảnh web chụp trên dữ liệu thử | Không đổi `QLKho2` | Chụp lại |
| G11 | Thử đóng gói trong thư mục riêng | Không đổi nhánh đang làm | Không |
| G12 | Chương 2 và 3 viết theo 3 cụm, mỗi cụm một database tạm (đã xóa) | Không đụng nhau | Không |
| G13 | Kết quả chạy trình bày bằng bảng, không chụp SSMS | Không làm ảnh giả giao diện | Nhóm tự chụp thêm |
| G14 | SQL chèn vào có thể `REVERT` về dbo: ghi rõ giới hạn, không đổi code | Ứng dụng không ghép SQL từ dữ liệu người dùng | Thêm login riêng quyền thấp |
| G15 | Gom các chỉnh sửa công cụ báo cáo vào một lượt | Dàn trang một lần | Không |
| G17 | Bỏ chữ "nhóm đã thử", "nhóm truy cập ngày..." | Nhóm chưa tự làm việc đó | Câu chữ |
| G18 | Công cụ chỉ cấm chép lại đối tượng thật vào khối mã | Cú pháp chung vẫn cần viết | Không |
| G19 | Không thêm `XACT_ABORT` | `CATCH` đã `ROLLBACK`; trường hợp mất kết nối giữa chừng chưa thử | Thêm một dòng ở 5 giao tác |
| G20 | Duyệt phiếu khóa cả bảng `Products` (45 dòng) | Bảng nhỏ, báo cáo mục 3.5.3 đã nêu | Thêm `FORCESEEK` |
| G22 | Tệp `_CSDL.sql` xuất bằng script thay vì bấm trong SSMS | Bớt lỗi bấm tay | Làm tay trong SSMS |
| G24 | Script xuất không dùng thư viện trong thư mục SSMS 22 | Thư mục đó không chạy được | Làm tay theo thông báo |
| G25 | Không tự thêm dữ liệu kiểm kê, nhật ký vào `QLKho2` | Dữ liệu của nhóm | Vài phút thao tác trên web |
| G26 | Không chia lại phần viết giữa các thành viên | Nhóm quyết | Xem mục cuối |
| G27 | Không giới hạn số lượng trên form phiếu | Lỗi tràn số đã được báo rõ | Xem "tổng tồn" bên dưới |

## Còn để lại (không ảnh hưởng dữ liệu)

- Hai người cùng lúc tạo tài khoản trùng email hoặc sản phẩm trùng mã: dữ liệu vẫn đúng, thông báo chỉ là câu chung.
- `CategoryController@merge`: `target_id` không phải số có thể gây lỗi 500, chỉ xảy ra khi sửa request bằng tay.
- Gõ giá dạng `1e5` ở form vẫn gây lỗi 500.
- `StockService` coi mọi phiếu không phải phiếu nhập là phiếu xuất; `@type` sai báo "Phiếu không tồn tại".
- Quy tắc thiếu tồn viết ở 2 nơi (`fn_export_shortage_count` và `tx_export_approve`), hiện khớp nhau.
- Trang phiếu xuất vẫn đếm thiếu tồn với phiếu không còn nháp, nhưng chỉ hiện cảnh báo ở phiếu nháp.
- Chú thích về thứ tự khóa ở bước duyệt hứa hơi quá; `SqlObjectLoader` không báo khi trùng tên file SQL (hiện không trùng).
- Kiểm thử còn mỏng: bộ lọc trang người dùng, mật khẩu chỉ khác hoa/thường, gợi ý `LOOP JOIN`, lệnh xuất CSV, một phép so sánh bị lặp.
- Xóa tài khoản đúng lúc người đó đang được duyệt phiếu: giao tác bị hủy với thông báo lạ, dữ liệu vẫn đúng.
- Tài khoản bị khóa vẫn sửa được phiếu nháp của mình nếu gọi thẳng procedure (đã ghi ở "Giới hạn").
- Tổng tồn kho vượt khoảng 2,1 tỷ sẽ làm trang tổng quan lỗi.
- Menu quản trị tràn khi cửa sổ hẹp hơn khoảng 1290 px; bảng nhật ký tràn ở 1100 px.
- Chạy `_DoiTuongCSDL.sql` ngay trong cửa sổ vừa bị từ chối thì đối tượng rơi vào `tempdb` (mất khi khởi động lại SQL Server).
- `dong_goi.ps1` không nhận thư mục ra là gốc ổ đĩa (`"C:\"`).
- Công cụ báo cáo: vài cách viết `CREATE OR ALTER` lạ không bị chặn; tab ở dòng tiêu đề bảng sinh thêm 2 lỗi thừa.
- Đề cương viết gọn tên mục 1.2.1.1 và 1.2.1.2 so với đề.

## Nhóm nên cân nhắc

- TV5 viết khoảng 8.600 từ, các bạn khác 3.700–5.500. Muốn đều hơn: chuyển mục 2.1 cho TV2 (sửa ở bìa và đề cương).
- Mã của TV2 và TV3 gần như đối xứng (phiếu nhập, phiếu xuất): cả hai cần tự giải thích được phần chung.
- Bìa chỉ ghi việc chung của TV1 và TV3; thêm cho TV2, TV4, TV5 hoặc bỏ của TV3.
