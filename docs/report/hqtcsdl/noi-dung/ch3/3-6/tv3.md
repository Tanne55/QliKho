### 3.6.3. Phiếu xuất

Tình huống: nhân viên kho đã lập phiếu xuất `PX00291` gồm 5 chiếc `SP0011` và 18 chiếc `SP0010`, trong khi `SP0010` chỉ còn 10. Quản lý kho duyệt, gặp lỗi, sửa số lượng rồi duyệt lại.

**Bước 1. Tìm phiếu chờ duyệt.** Quản lý lọc danh sách theo trạng thái Nháp. `ExportReceiptController@index` đọc `vw_export_receipts`; view này đã ghép sẵn tên khách hàng và tên người tạo nên Controller chỉ còn thêm điều kiện lọc.

![Danh sách phiếu xuất ở trạng thái nháp](img/web_phieu_xuat_danh_sach.png)

**Bước 2. Duyệt khi thiếu hàng.** Khi mở phiếu, `ExportReceiptController@show` gọi `fn_export_shortage_count`. Hàm trả về 1, trang hiện khung vàng “1 dòng không đủ tồn, chưa thể duyệt”. Nút duyệt vẫn bấm được. Khi bấm, `ExportReceiptController@approve` gọi `StockService::approveExport`, hàm này gọi `tx_export_approve`. Giao tác bị hủy, khung đỏ cho biết sản phẩm thiếu, số còn và số cần. Phiếu vẫn là nháp.

![Lỗi từ tx_export_approve khi SP0010 không đủ tồn](img/web_phieu_xuat_loi.png){12.5cm}

**Bước 3. Sửa rồi duyệt lại.** Quản lý bấm Sửa, giảm `SP0010` xuống 6 chiếc. `ExportReceiptController@update` gọi `sp_export_save` để lưu lại chi tiết và tính lại tổng tiền. Lần duyệt này thành công: `SP0010` còn 4 chiếc, `SP0011` còn 50 chiếc.

![Phiếu xuất PX00291 sau khi sửa và duyệt](img/web_phieu_xuat_duyet.png)

Khung vàng và khung đỏ ở bước 2 có vai trò khác nhau. Khung vàng được tính lúc tải trang, giúp người dùng biết trước. Quyết định cuối cùng nằm ở `tx_export_approve`, vì procedure kiểm tra lại sau khi đã khóa sản phẩm, đúng tại thời điểm duyệt.
