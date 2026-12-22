### 3.6.1. Danh mục, Sản phẩm

Tình huống: quản lý kho lỡ tạo danh mục `Tablet` trong khi đã có `Máy tính bảng`, đã thêm hai sản phẩm vào đó, nay cần gộp lại. Sau đó người này thử xóa một sản phẩm đã có phiếu.

**Bước 1. Thêm sản phẩm.** Danh mục `Tablet` được tạo ở `CategoryController@store` bằng lệnh `INSERT` thông thường. Hai sản phẩm `SP0044`, `SP0045` được lưu ở `ProductController@store`, hàm này gọi `sp_product_save`. Sau khi lưu, trang danh sách (`ProductController@index`) đọc `vw_product_list`. Cột Tồn in đỏ ở những dòng mà `fn_stock_status` xếp loại là hết hàng hoặc sắp hết.

![Danh sách sản phẩm sau khi thêm SP0044 và SP0045](img/web_san_pham_them.png)

**Bước 2. Chọn danh mục đích.** Trang chi tiết danh mục (`CategoryController@show`) liệt kê sản phẩm của `Tablet` và có phần Gộp danh mục ở cuối. Người dùng chọn `Máy tính bảng`.

![Chọn danh mục đích để gộp danh mục Tablet](img/web_san_pham_gop.png)

**Bước 3. Gộp.** Nút “Gộp vào danh mục đã chọn” gửi đến `CategoryController@merge`, hàm này gọi `tx_category_merge`. Số 2 trong thông báo là giá trị của tham số `@moved OUTPUT`. Danh mục `Máy tính bảng` nay có 6 sản phẩm, `Tablet` đã bị xóa trong cùng giao tác.

![Kết quả sau khi gộp danh mục](img/web_san_pham_gop_xong.png)

**Bước 4. Xóa sản phẩm đã có phiếu.** Người dùng bấm Xóa ở `SP0043`. `ProductController@destroy` chỉ gửi lệnh `DELETE`, không tự kiểm tra gì. `trg_products_delete` chạy thay cho lệnh này, thấy sản phẩm đã có thẻ kho nên báo lỗi. Trang hiện đúng thông báo của trigger và sản phẩm vẫn còn trong danh sách.

![Lỗi từ trg_products_delete khi xóa SP0043](img/web_san_pham_loi_xoa.png)

Lệnh `DELETE` ở bước 4 không đi qua lớp `Procedure`, nên `Handler` nhận lỗi truy vấn thay vì `BusinessException`. `Handler` vẫn dùng cùng hàm tách thông báo (`Procedure::businessMessage`), vì vậy lỗi của trigger và lỗi của procedure hiện giống nhau.
