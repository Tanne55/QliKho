### 3.6.2. Phiếu nhập

Tình huống: nhân viên kho lập phiếu nhập bổ sung hàng sắp hết, quản lý kho duyệt. Quản lý đang mở phiếu ở hai tab trình duyệt nên bấm duyệt hai lần.

**Bước 1. Lập phiếu nháp.** Nhân viên nhập 20 chiếc `SP0028` và 15 chiếc `SP0003`, để trống đơn giá. Khi bấm “Lưu phiếu nháp”, `ImportReceiptController@store` kiểm tra dữ liệu, điền giá nhập mặc định vào chỗ trống rồi gọi `StockService::saveImport`. Hàm này gọi `sp_import_save`; procedure lấy mã phiếu từ `fn_next_receipt_code` và lưu phiếu `PN00052` ở trạng thái nháp. Tồn kho lúc này chưa thay đổi.

![Nhân viên kho lập phiếu nhập](img/web_phieu_nhap_lap.png)

**Bước 2. Duyệt phiếu.** Quản lý kho mở phiếu (`ImportReceiptController@show`) và bấm “Duyệt phiếu”. `ImportReceiptController@approve` gọi `StockService::approveImport`, hàm này gọi `tx_import_approve`. Phiếu chuyển sang “Đã duyệt” kèm tên người duyệt và giờ duyệt. Trong cùng giao tác, tồn của `SP0028` tăng từ 3 lên 23 và thẻ kho có thêm hai dòng.

![Phiếu nhập PN00052 sau khi duyệt](img/web_phieu_nhap_duyet.png)

**Bước 3. Duyệt lần hai.** Tab thứ hai được mở từ lúc phiếu còn nháp nên vẫn hiện nút “Duyệt phiếu”. Khi bấm nút này, `tx_import_approve` đọc lại trạng thái trong cơ sở dữ liệu, thấy phiếu đã duyệt và báo lỗi. Tồn không bị cộng thêm lần nữa.

![Lỗi từ tx_import_approve khi duyệt lại phiếu](img/web_phieu_nhap_loi.png)

Bước 3 cho thấy vì sao phải kiểm tra trạng thái trong procedure. Trang web chỉ ẩn nút duyệt vào lúc tải trang; từ lúc tải đến lúc bấm, phiếu có thể đã được người khác hoặc tab khác xử lý.
