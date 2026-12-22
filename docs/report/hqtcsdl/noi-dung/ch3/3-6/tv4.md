### 3.6.4. Tồn kho, Báo cáo

Tình huống: quản lý kho đếm `SP0018` được 50 chiếc trong khi hệ thống ghi 52. Lần đầu gõ nhầm -1, lần sau nhập đúng, rồi xem báo cáo của tháng.

**Bước 1. Nhập số âm.** Ở trang thẻ kho (`StockController@show`), người dùng nhập số lượng thực tế, lý do và bấm Kiểm kê. `StockController@adjust` chỉ kiểm tra đây là số nguyên, không chặn số âm, rồi gọi `tx_stock_adjust`. Khi procedure cập nhật `Products`, `trg_products_update` báo “Tồn kho không được âm” và cả giao tác bị hủy. Tồn hiện tại vẫn là 52.

![Lỗi từ trg_products_update khi nhập số kiểm kê âm](img/web_ton_kho_loi.png)

**Bước 2. Nhập số đúng.** Với số 50, `tx_stock_adjust` chạy thành công. Thông báo “52 → 50” lấy từ phiếu kiểm kê vừa tạo, tìm theo tham số `@adjustment_id OUTPUT`. Dòng đầu của thẻ kho là phiếu `KK00001`, giảm 2, tồn sau là 50.

![Thẻ kho của SP0018 sau khi kiểm kê](img/web_ton_kho_kiem_ke.png)

**Bước 3. Xem báo cáo.** Ở trang báo cáo Nhập - Xuất - Tồn, người dùng chọn từ 01/12/2026 đến 22/12/2026 và danh mục Laptop. `ReportController@importExport` gọi `sp_report_import_export`; tồn đầu kỳ của từng sản phẩm được tính bằng `fn_opening_stock`.

![Báo cáo Nhập - Xuất - Tồn của danh mục Laptop](img/web_ton_kho_bao_cao.png)

Số liệu của `SP0018` khớp với thẻ kho ở bước 2: tồn đầu 55, xuất 5, tồn cuối 50. Số 5 gồm 3 chiếc của phiếu xuất `PX00263` và 2 chiếc giảm do kiểm kê, vì procedure cộng mọi dòng thẻ kho có số lượng âm vào cột Xuất.
