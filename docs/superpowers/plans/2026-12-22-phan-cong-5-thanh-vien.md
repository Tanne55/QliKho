# BTL Hệ quản trị CSDL – Quản lý kho: phân công 5 thành viên – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Nhóm 5 người hoàn thành BTL môn Hệ quản trị CSDL trên dự án QLKho2: ứng dụng chạy SQL Server có phân quyền, 25 đối tượng CSDL, báo cáo Word/PDF đúng cấu trúc đề và bộ tệp nộp đúng tên.

**Architecture:** Mỗi người sở hữu trọn một mảng nghiệp vụ: 5 đối tượng SQL (1 View, 1 Procedure, 1 Function, 1 Trigger, 1 Giao tác), phần web gọi chúng, test và phần báo cáo tương ứng. Chi tiết kỹ thuật (tên, tham số, thông báo lỗi, test) nằm trong kế hoạch kỹ thuật, ký hiệu **KT-n** = Task n của [2026-12-21-db-objects-phan-quyen.md](2026-12-21-db-objects-phan-quyen.md); kế hoạch này quyết định ai làm, thứ tự, báo cáo và nộp bài. Báo cáo viết bằng các file Markdown nhỏ, mỗi file một chủ, rồi ghép ra Word bằng script để 5 người không giẫm chân nhau.

**Tech Stack:** Laravel 9.52, PHP 8.0 + `pdo_sqlsrv` 5.11.1, SQL Server 2022, SSMS, Git/GitHub, draw.io, Python 3 + `python-docx`, Microsoft Word.

**Spec:** `C:\Users\ngtan\Downloads\YeuCauBTL_2026_K66.pdf` – Task 1 chép vào `docs/YeuCauBTL_2026_K66.pdf`.

## Global Constraints

- “View, Store Procedure, Function, Trigger, Transaction trong SQL server (Mỗi nhóm ít nhất tạo 5 đối tượng khác nhau)”. Ảnh chụp trên lớp lại ghi mỗi **thành viên** 5 đối tượng, cả nhóm khoảng 25. Làm 25 thì đạt cả hai cách hiểu.
- “Ứng dụng mô hình phân quyền (bảo mật)”.
- “Thứ 5, tuần 7 báo cáo đề cương.”
- Báo cáo có đúng 3 chương và các mục 1.1 → 3.6 như đề; lỗi gõ trong đề sửa lại khi viết (“procudure” → “procedure”, “Ứngng dụng” → “Ứng dụng”).
- Sản phẩm nộp: code chương trình ứng dụng, code CSDL, code tạo các đối tượng, báo cáo bản Word và PDF. Tên tệp: `<Mã nhóm_Mã lớp_Tên tệp>`.
- Cả 5 máy dùng **SQL Server 2022**: trigger của TV5 dùng `IS DISTINCT FROM`, bản cũ hơn không có.
- Global Constraints của kế hoạch kỹ thuật áp dụng cho mọi file SQL.
- Nội dung báo cáo lấy từ hệ thống thật (ảnh SSMS, ảnh web, mã nguồn thật). Báo cáo cũ `BaoCao_QLKho2.docx` viết cho MySQL: chỉ mượn ý, không chép phần CSDL.

## Review Focus

1. **Giảng viên chạy file đối tượng trên máy khác:** chữ tiếng Việt trong thông báo lỗi biến thành `?` nếu file thiếu BOM. Mong đợi: thông báo đúng dấu. (Task 9, Step 4)
2. **Máy thành viên/giảng viên dùng instance có tên** (`localhost\SQLEXPRESS`), không phải cổng 1433. Mong đợi: chỉ sửa `.env` là chạy. (Task 1, Step 5)
3. **Gói nộp lọt file riêng tư:** `.env`, session, `vendor`. Mong đợi: script đóng gói dừng và báo lỗi. (Task 10, Step 1)
4. **Mã SQL trong báo cáo lệch mã thật** do sửa SQL sau khi viết báo cáo. Mong đợi: báo cáo luôn lấy mã từ `database/sql`. (Task 2, Step 1)
5. **Hai nhánh đều xanh nhưng gộp lại thì hỏng** (cùng sửa `StockService`, `routes/web.php`). Mong đợi: phát hiện trước khi vào `main`. (Quy trình Git, mục 3)

## Bảng phân công

| | TV1 – Nhóm trưởng | TV2 | TV3 | TV4 | TV5 |
|---|---|---|---|---|---|
| **Mảng** | Danh mục, Sản phẩm | Phiếu nhập | Phiếu xuất | Tồn kho, Báo cáo | Người dùng, Phân quyền |
| **View** | `vw_product_list` | `vw_import_receipts` | `vw_export_receipts` | `vw_monthly_import_export` | `vw_user_accounts` |
| **Procedure** | `sp_product_save` | `sp_import_save` | `sp_export_save` | `sp_report_import_export` | `sp_user_save` |
| **Function** | `fn_stock_status` | `fn_next_receipt_code` | `fn_export_shortage_count` | `fn_opening_stock` | `fn_user_has_role` |
| **Trigger** | `trg_products_delete` | `trg_import_receipts_update` | `trg_export_receipts_update` | `trg_products_update` | `trg_users_audit` |
| **Giao tác** | `tx_category_merge` | `tx_import_approve` | `tx_export_approve` | `tx_stock_adjust` | `tx_user_remove` |
| **Task kỹ thuật** | KT-0, KT-1, KT-3 | KT-4 (+2 procedure phụ) | KT-5 | KT-6 | KT-2, KT-7 |
| **Việc chung** | Repo, gộp code, đóng gói | Kiểm thử kịch bản demo | Công cụ ghép báo cáo, dàn trang | Xuất script CSDL và đối tượng, KT-8 | Kiểm tra bảo mật cuối |
| **Báo cáo riêng** | 1.1, 1.2.1.2 | 1.2.1.1 | 1.2.1.3 | 1.2.1.4 | Chương 2 |
| **Biên tập mục** | 3.1, 3.6 | 3.2 | 3.5 | 3.3 | 3.4 |
| **Báo cáo chung** | Mỗi người tự viết 5 đối tượng của mình ở 3.1–3.5 và luồng ứng dụng của mình ở 3.6 | | | | |

Khối lượng được cân như sau: TV2 nhiều SQL nhất (7 file) nên việc chung nhẹ; TV3 dùng lại khuôn của TV2 nên nhận công cụ báo cáo; TV5 làm cả phân quyền và Chương 2 nên không có việc chung nặng.

## Thứ tự và phụ thuộc

Mốc duy nhất đề cho là thứ 5 tuần 7. Nhóm trưởng gắn ngày cho các đợt còn lại khi biết hạn nộp.

| Đợt | Ai làm gì | Xong khi |
|---|---|---|
| **0. Đề cương** | TV1: Task 1 · TV3: Task 2 · cả nhóm: Task 3 | Nộp đề cương thứ 5 tuần 7 |
| **1. Nền** | Task 4: TV1 (KT-1), rồi TV5 và TV2 đưa sớm 2 hàm dùng chung | `main` có loader và 2 hàm |
| **2. Song song** | Task 5: TV1, TV2, TV4, TV5 làm cùng lúc; TV3 vẽ 1.2.1.3 và viết SQL, chờ TV2 gộp rồi mới sửa `StockService` | 25 đối tượng trong `main`, test xanh |
| **3. Phân quyền** | TV5: Task 6 · 4 người còn lại: Task 7 (Chương 1) | Mỗi vai trò chỉ làm được đúng việc của mình |
| **4. Báo cáo** | Cả nhóm: Task 8 · TV4: Task 9 | Báo cáo đủ 3 chương |
| **5. Nộp** | TV1 chủ trì: Task 10 | Gói nộp chạy được trên máy sạch |

**File nhiều người cùng sửa** (nguyên nhân xung đột chính):

| File | Người sửa | Quy tắc |
|---|---|---|
| `routes/web.php` | TV1, TV4, TV5 | Mỗi người chỉ thêm đúng 1 dòng route của mình |
| `app/Services/StockService.php` | TV2 → TV3 | TV2 gộp trước, TV3 mới bắt đầu sửa |
| `StockController.php` | TV1 (`index`), TV4 (`adjust`) | Không đụng hàm của nhau |
| `ReportController.php` | TV1 (`inventory`), TV4 (`importExport`, `stockCard`) | Không đụng hàm của nhau |

## Quy trình Git

1. Nhánh: `tv1/san-pham`, `tv2/phieu-nhap`, `tv3/phieu-xuat`, `tv4/ton-kho`, `tv5/nguoi-dung`. Không commit thẳng vào `main`.
2. Người duyệt PR xoay vòng: TV1 → TV2 → TV3 → TV4 → TV5 → TV1. Người duyệt phải tự giải thích được đối tượng SQL trong PR; đây cũng là cách ôn vấn đáp.
3. Trước khi gộp: `git merge origin/main` vào nhánh, chạy `php artisan db:objects`, rồi `php artisan test`. Dán dòng “Tests: … passed” vào PR. Gộp xong chạy lại trên `main`; đỏ thì người vừa gộp sửa ngay.
4. Commit bằng tài khoản Git của chính mình, vì lịch sử commit là bằng chứng đóng góp.

## Cấu trúc file báo cáo

| File | Trách nhiệm |
|---|---|
| `docs/report/hqtcsdl/thong-tin-nhom.json` | `ma_nhom`, `ma_lop`, `thanh_vien: [{ma_sv, ho_ten, phan_viec}]` × 5 |
| `docs/report/hqtcsdl/de-cuong.md` | Đề cương tuần 7 |
| `docs/report/hqtcsdl/noi-dung/ch1/{1-1,1-2-1-1,1-2-1-2,1-2-1-3,1-2-1-4}.md` | Chương 1 |
| `docs/report/hqtcsdl/noi-dung/ch2/{2-1,2-2}.md` | Chương 2 |
| `docs/report/hqtcsdl/noi-dung/ch3/{3-1..3-5}/{0-mo-dau,tv1..tv5}.md` | 1 file mở đầu + 5 file đối tượng mỗi mục |
| `docs/report/hqtcsdl/noi-dung/ch3/3-6/{0-mo-dau,tv1..tv5}.md` | Ứng dụng các đối tượng |
| `docs/report/hqtcsdl/img/*.png`, `img/nguon/*.drawio` | Hình và file nguồn để sửa lại |
| `docs/report/scripts/docx_kit.py`, `build_hqtcsdl.py`, `test_build_hqtcsdl.py` | Ghép báo cáo |

---

### Task 1: Repo và môi trường 5 máy (TV1 chủ trì, cả nhóm làm)

**Files:** Create `docs/YeuCauBTL_2026_K66.pdf`, `docs/report/hqtcsdl/thong-tin-nhom.json`; Modify `README.md`

- [ ] **Step 1 (TV1):** Làm KT-0. Kiểm tra `git status --ignored` có `.env` và `vendor` trong phần bị bỏ qua, rồi commit.
- [ ] **Step 2 (TV1):** Tạo repo GitHub **private**, đẩy `main`, mời 4 thành viên. Bật yêu cầu PR trước khi gộp vào `main` nếu gói GitHub cho phép.
- [ ] **Step 3 (TV1):** Chép PDF đề vào `docs/`; điền `thong-tin-nhom.json`.
- [ ] **Step 4 (cả nhóm):** Cài SQL Server 2022, SSMS và driver theo README, tạo 2 database, rồi chạy `composer install`, chép `.env.example` thành `.env`, `php artisan key:generate`, `php artisan migrate:fresh --seed`.
- [ ] **Step 5 (cả nhóm):** `php artisan test` → `9 passed` trên cả 5 máy. Ai dùng instance có tên thì đặt `DB_HOST=localhost\SQLEXPRESS` và để trống `DB_PORT`; TV1 ghi cách này vào README sau khi có ít nhất một máy xác nhận chạy được.

---

### Task 2: Công cụ ghép báo cáo (TV3)

**Files:** Create `docs/report/scripts/docx_kit.py`, `build_hqtcsdl.py`, `test_build_hqtcsdl.py`

**Interfaces:**
- Produces:
  - `docx_kit.py`: lớp `Kit(img_dir)` chứa các hàm định dạng chép từ `build_report.py` (`setup_styles`, `para`, `bullets`, `h1`–`h3`, `caption`, `figure`, `table`, `code`, `header_footer`), thay biến toàn cục `doc`/`IMG` bằng thuộc tính của `Kit`. Không sửa `build_report.py`.
  - Lệnh `python docs/report/scripts/build_hqtcsdl.py [--de-cuong] [--nop] <thư mục ra>` tạo `<ma_nhom>_<ma_lop>_BaoCao.docx` (hoặc `…_DeCuong.docx`), gồm bìa, mục lục, nội dung theo thứ tự tên file.
  - Cú pháp Markdown: `#`/`##`/`###`, đoạn văn có `**đậm**` và `` `mã` ``, `- ` gạch đầu dòng, bảng `|`, `![chú thích](img/ten.png)`, và `{{sql:tv1/vw_product_list}}` = chèn nguyên văn `database/sql/tv1/vw_product_list.sql`. Cú pháp khác → báo lỗi kèm tên file và số dòng.
  - Không có `--nop`: thiếu hình/SQL thì chèn khung “[CHƯA CÓ: tên file]”. Có `--nop`: dừng, liệt kê mọi hình/SQL/thông tin nhóm còn thiếu.

- [ ] **Step 1: Viết test thất bại** (`unittest`, dữ liệu trong thư mục tạm):
  - `test_sql_include_is_verbatim`: file SQL chứa `N'Tồn kho không được âm'` → docx có đúng chuỗi đó; sửa file SQL rồi ghép lại → docx đổi theo.
  - `test_headings_follow_spec`: danh sách heading có đủ và đúng thứ tự `1.1`, `1.2`, `1.2.1.1`, `1.2.1.2`, `1.2.1.3`, `1.2.1.4`, `2.1`, `2.2`, `3.1`, …, `3.6`.
  - `test_nop_fails_on_missing`: thiếu `img/a.png` và `ma_nhom` rỗng → mã thoát 1, thông báo nêu cả hai.
  - `test_output_name`: `ma_nhom="N01"`, `ma_lop="K66A"` → `N01_K66A_BaoCao.docx`.
- [ ] **Step 2:** `python -m unittest discover -s docs/report/scripts -p "test_*.py"` → FAIL.
- [ ] **Step 3:** Viết `docx_kit.py` và `build_hqtcsdl.py`; tạo sẵn cây file nội dung, mỗi file chỉ có tiêu đề mục.
- [ ] **Step 4:** Chạy lại test → OK. Ghép bản nháp rồi chạy `word_finalize.ps1` → PDF mở được, mục lục có đủ 3 chương.
- [ ] **Step 5:** Commit `feat(report): công cụ ghép báo cáo HQTCSDL từ Markdown`.

---

### Task 3: Đề cương – nộp thứ 5 tuần 7 (cả nhóm, TV1 tổng hợp)

**Files:** Create `docs/report/hqtcsdl/de-cuong.md`

- [ ] **Step 1:** Viết đề cương 2–4 trang gồm đúng 6 phần: (1) tên đề tài “Xây dựng ứng dụng quản lý kho hàng trên SQL Server”, kế thừa sản phẩm Công nghệ web; (2) phạm vi chức năng theo 3 vai trò; (3) danh sách bảng dữ liệu; (4) mô hình phân quyền dự kiến; (5) bảng 25 đối tượng, mỗi đối tượng 1 dòng mục đích; (6) phân công và tiến độ. Mỗi người viết 5 dòng của mình ở phần 5.
- [ ] **Step 2:** `python docs/report/scripts/build_hqtcsdl.py --de-cuong --nop nop/` → có file `…_DeCuong.docx`.
- [ ] **Step 3:** Báo cáo đề cương và hỏi giảng viên 3 điểm: số đối tượng tính theo nhóm hay theo thành viên; phân quyền bằng `EXECUTE AS USER` với user `WITHOUT LOGIN` có được chấp nhận hay cần login SQL Server riêng; hạn nộp cuối. Ghi trả lời vào cuối `de-cuong.md`. Nếu cô yêu cầu login riêng, TV5 bổ sung vào KT-7 trước khi bắt đầu Task 6.

---

### Task 4: Nền dùng chung (TV1 → TV5, TV2)

- [ ] **Step 1 (TV1):** Làm trọn KT-1, gộp vào `main`.
- [ ] **Step 2 (TV5):** Gộp sớm `fn_user_has_role.sql` cùng test `test_fn_user_has_role` (KT-2), vì TV2, TV3, TV4 đều gọi hàm này.
- [ ] **Step 3 (TV2):** Gộp sớm `fn_next_receipt_code.sql` (KT-4), vì TV3 và TV4 cần mã `PX`, `KK`. Test lúc này: bảng rỗng → `'PN00001'`, `'PX00001'`, `'KK00001'`; `'XX'` → `null`. Phần “lưu 1 phiếu → `PN00002`” viết cùng KT-4.
- [ ] **Step 4 (cả nhóm):** Kéo `main`, chạy `php artisan migrate`, `php artisan db:objects`, `php artisan test` → xanh trên cả 5 máy.

---

### Task 5: 25 đối tượng và phần web (song song)

- [ ] **TV1:** KT-3 trên `tv1/san-pham`.
- [ ] **TV2:** KT-4 trên `tv2/phieu-nhap` – **gộp đầu tiên**, vì TV3 chờ `StockService`, `sp_receipt_cancel`, `sp_receipt_delete_draft`.
- [ ] **TV3:** KT-5 trên `tv3/phieu-xuat`: viết 5 file SQL ngay, sửa `StockService` sau khi TV2 gộp.
- [ ] **TV4:** KT-6 trên `tv4/ton-kho`. Không phải chờ TV2/TV3: `StockService` hiện tại đã có `saveImport`/`approveImport`/`saveExport`/`approveExport` cùng chữ ký để tạo dữ liệu test.
- [ ] **TV5:** KT-2 (phần còn lại) trên `tv5/nguoi-dung`.
- [ ] **Mỗi người, trước khi mở PR:** chạy từng đối tượng của mình trong SSMS, mỗi đối tượng một ca thành công và một ca bị chặn (view: một ca truy vấn có lọc). Chụp ngay vào `img/tvN_<tên đối tượng>.png` để dùng ở Task 8.
- [ ] **TV1, khi 5 nhánh đã gộp:** `php artisan migrate:fresh --seed`, `php artisan test` trên `main` → xanh.

---

### Task 6: Phân quyền tầng CSDL (TV5)

- [ ] **Step 1:** Làm trọn KT-7.
- [ ] **Step 2:** Mời TV1–TV4, mỗi người mở mảng của mình trên web bằng cả 3 tài khoản mẫu. Trang nào lỗi 500 là thiếu `GRANT`: TV5 thêm vào `DbSecurity::MATRIX` và thêm trang đó vào `test_all_pages_render_with_db_roles`.
- [ ] **Step 3:** Chụp ảnh SSMS cho Chương 2: `qlkho_staff` bị từ chối `UPDATE Products` (Msg 229), chạy được `sp_import_save`, bị từ chối `tx_import_approve`; `qlkho_manager` không đọc được `vw_user_accounts`.

---

### Task 7: Chương 1 – Phân tích và thiết kế

Biểu đồ vẽ bằng draw.io, xuất PNG vào `img/` và lưu nguồn vào `img/nguon/`. Mỗi hình có 1 đoạn giải thích.

- [ ] **TV1 – 1.1 Mô tả chung:** bối cảnh cửa hàng một kho, 3 tác nhân, phạm vi chức năng, và những gì không làm (nhiều kho, chuyển kho). **1.2.1.2 Ca sử dụng:** `uc_tong_quan.png` vẽ lại từ hình cũ, thêm 3 ca mới “Kiểm kê tồn kho”, “Gộp danh mục”, “Xem nhật ký”; kèm bảng đặc tả ca “Duyệt phiếu xuất”.
- [ ] **TV2 – 1.2.1.1 Swimlane:** `swimlane_nhap.png`, `swimlane_xuat.png` (có nhánh không đủ tồn → rollback), `swimlane_kiem_ke.png`. Các làn: Nhân viên kho, Quản lý kho, Hệ thống (ứng dụng), SQL Server.
- [ ] **TV3 – 1.2.1.3 Luồng giao diện:** `luong_giao_dien.png` từ đăng nhập đến từng màn hình, tô màu theo vai trò được vào; kèm 4 ảnh màn hình: tổng quan, form phiếu xuất, chi tiết phiếu, tồn kho.
- [ ] **TV4 – 1.2.1.4 CSDL quan hệ:** `erd.png` chụp từ Database Diagrams của SSMS trên `QLKho2`, gồm 11 bảng nghiệp vụ (`Roles, users, Categories, Suppliers, Customers, Products, ImportReceipts, ImportReceiptDetails, ExportReceipts, ExportReceiptDetails, StockMovements`) và 2 bảng mới (`StockAdjustments, AuditLogs`). Mô tả thuộc tính: mỗi bảng 1 bảng gồm cột, kiểu, NULL, khóa/ràng buộc, ý nghĩa; lấy kiểu từ `INFORMATION_SCHEMA.COLUMNS`, không chép báo cáo cũ (kiểu MySQL).
- [ ] **Kiểm tra (TV3):** ghép báo cáo không có `--nop` → Chương 1 không còn khung “[CHƯA CÓ]”.

---

### Task 8: Chương 2 và Chương 3

- [ ] **TV5 – 2.1 Tổng quan mô hình phân quyền:** DAC, MAC, RBAC, ABAC; bảng so sánh (ai quyết định quyền, ưu, nhược, ví dụ); lý do chọn RBAC; các khái niệm của SQL Server dùng trong bài: login, user, database role, `GRANT`/`DENY`/`REVOKE`, ownership chaining, `EXECUTE AS`. Có trích nguồn.
- [ ] **TV5 – 2.2 Thiết kế cho hệ thống:** ma trận chức năng × vai trò; `db_roles.png` (4 role lồng nhau); ma trận quyền trên đối tượng CSDL (từ KT-7); hai lớp chặn: middleware ứng dụng và SQL Server; ảnh chứng minh của Task 6.
- [ ] **Mỗi người – 5 file `ch3/3-1..3-5/tvN.md`,** mỗi file đúng 5 phần: Mục đích · Tham số hoặc cột trả về (bảng) · Mã lệnh (`{{sql:tvN/<tên>}}`) · Kết quả chạy (ảnh Task 5) · Giải thích đoạn quan trọng nhất.
  - Ở 3.4, nêu vì sao chọn `AFTER` hay `INSTEAD OF` và trigger xử lý nhiều dòng ra sao.
  - Ở 3.5, nêu lỗi nào làm `ROLLBACK` và dữ liệu trước/sau.
- [ ] **TV3 – bổ sung 3.5:** thử 2 cửa sổ SSMS cùng duyệt 2 phiếu xuất tranh nhau một sản phẩm (tồn 10, mỗi phiếu 7). Chạy `tx_export_approve` trong một `BEGIN TRAN` chưa `COMMIT` ở cửa sổ 1; cửa sổ 2 phải chờ. `COMMIT` cửa sổ 1 → cửa sổ 2 báo “không đủ tồn (còn 3, cần 7)”. Chụp cả hai bước.
- [ ] **Mỗi người – `ch3/3-6/tvN.md`:** 1 luồng web hoàn chỉnh của mình, gồm ảnh màn hình, tên `Controller@hàm`, đối tượng được gọi và thông báo lỗi SQL hiện trên web. TV1 viết `0-mo-dau.md` có bảng 25 đối tượng → màn hình → `Controller@hàm`.
- [ ] **Biên tập:** người phụ trách mục (bảng phân công) viết `0-mo-dau.md` (khái niệm, cú pháp chung, bảng 5 đối tượng), thống nhất văn phong 5 phần và soát lỗi.
- [ ] **TV3:** `python docs/report/scripts/build_hqtcsdl.py --nop nop/` → mã thoát 0; chạy `word_finalize.ps1`; đọc toàn bộ PDF, kiểm tra mục lục, số hình, mã SQL không tràn lề.

---

### Task 9: Code CSDL và code tạo đối tượng (TV4)

**Files:** Create `app/Console/Commands/DbExportObjectsCommand.php`, `tests/Feature/Database/ExportObjectsTest.php`; Modify `app/Database/SqlObjectLoader.php`; và KT-8

**Interfaces:**
- Consumes: `SqlObjectLoader`, `DbSecurity::statements(): array` (KT-1, KT-7).
- Produces: `SqlObjectLoader::orderedFiles(string $dir): array` (đường dẫn theo thứ tự nạp; `load` dùng lại hàm này). Lệnh `php artisan db:export-objects {path}` ghi một file UTF-8 **có BOM**: đầu file `SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON;`, mỗi đối tượng một batch kết thúc bằng `GO`, trước mỗi đối tượng một dòng `-- TVn: <tên>` (thư mục `shared` ghi `-- Dùng chung: <tên>`), cuối file là các câu phân quyền.

- [ ] **Step 1: Viết test thất bại** `ExportObjectsTest::test_export_file`: 3 byte đầu là `EF BB BF`; có đúng 28 lần `CREATE OR ALTER`; `fn_stock_status` đứng trước `vw_product_list`; chứa `N'Tồn kho không được âm'` và `GRANT EXECUTE ON dbo.tx_import_approve TO r_qlkho_manager;`.
- [ ] **Step 2:** `php artisan test --filter=ExportObjectsTest` → FAIL; viết lệnh; chạy lại → PASS; commit.
- [ ] **Step 3:** Chuẩn bị dữ liệu nộp: `php artisan migrate:fresh --seed`, rồi trên web làm 1 lần kiểm kê và 1 lần khóa tài khoản để `StockAdjustments` và `AuditLogs` có dữ liệu. SSMS → Generate Scripts → chỉ chọn **Tables**; Types of data = *Schema and data*, Script Triggers = *False*, Script USE DATABASE = *False*, lưu Unicode → `<MaNhom>_<MaLop>_CSDL.sql`.
- [ ] **Step 4:** Thử như máy giảng viên: tạo database trống `QLKho2_nop` (collation `Vietnamese_100_CI_AS`), trong SSMS chạy file CSDL rồi file đối tượng → không lỗi. Trỏ `.env` sang `QLKho2_nop`, đăng nhập 3 vai trò và duyệt 1 phiếu xuất thiếu tồn → thông báo đúng dấu tiếng Việt. Trả `.env` về như cũ, xóa `QLKho2_nop`.
- [ ] **Step 5:** Làm KT-8.

---

### Task 10: Đóng gói và tổng duyệt (TV1 chủ trì)

**Files:** Create `tools/dong_goi.ps1`; Modify `.gitattributes`, `.gitignore` (thêm `/nop`)

Bộ nộp, `<P>` = `<MaNhom>_<MaLop>`:

| Yêu cầu trong đề | Tệp |
|---|---|
| Code chương trình ứng dụng | `<P>_CodeUngDung.zip` |
| Code CSDL | `<P>_CSDL.sql` |
| Code tạo các đối tượng | `<P>_DoiTuongCSDL.sql` |
| Báo cáo Word, PDF | `<P>_BaoCao.docx`, `<P>_BaoCao.pdf` |

- [ ] **Step 1:** `tools/dong_goi.ps1` đọc `thong-tin-nhom.json`; dừng nếu `git status --porcelain` khác rỗng; tạo zip bằng `git archive HEAD`; chạy `db:export-objects`; kiểm tra zip **không** có `.env`, `vendor/`, `storage/framework/sessions/<file>` và **có** `composer.lock`, `.env.example`; cuối cùng báo tệp nào trong 5 tệp còn thiếu (mã thoát 1). Trong `.gitattributes` thêm `export-ignore` cho `docs/superpowers` và `docs/report/BaoCao_QLKho2.*`. Thử: trên nhánh tạm không push, `git add -f` một file giả `tam/.env` (nội dung `X=1`, **không** dùng `.env` thật) rồi commit, chạy script → phải báo lỗi; xóa nhánh tạm.
- [ ] **Step 2:** Một người giải nén gói nộp vào thư mục mới, làm đúng README từ đầu → web chạy, `php artisan test` xanh.
- [ ] **Step 3 (TV5):** Kiểm tra bảo mật cuối: chạy `DbRoleSecurityTest`; dùng tài khoản staff gõ thẳng `/users`, `/reports` → 403.
- [ ] **Step 4 (TV2 chủ trì):** Tập demo theo một kịch bản liền mạch, mỗi người nói phần mình: TV5 đăng nhập staff và cho thấy SQL Server từ chối → TV1 thêm sản phẩm, thử xóa sản phẩm đã phát sinh → TV2 lập và duyệt phiếu nhập → TV3 duyệt phiếu xuất thiếu tồn, dữ liệu rollback → TV4 kiểm kê và xem báo cáo nhập – xuất – tồn → TV5 mở nhật ký.
- [ ] **Step 5 (cả nhóm):** Hỏi chéo: mỗi người giải thích được một đối tượng của người khác, và trả lời được các câu: khác nhau giữa function và procedure; vì sao trigger xóa sản phẩm là `INSTEAD OF`; ownership chaining là gì; `UPDLOCK` để làm gì.
- [ ] **Step 6:** Chạy `tools/dong_goi.ps1` lần cuối → đủ 5 tệp; nộp.

---

## Đối chiếu yêu cầu đề

| Yêu cầu | Task | Người chịu trách nhiệm |
|---|---|---|
| Ứng dụng quản lý, kế thừa Công nghệ web | 1, 5 | Cả nhóm |
| Mô hình phân quyền | 6 | TV5 |
| View, Procedure, Function, Trigger, Transaction | 4, 5 | Mỗi người 5 |
| Đề cương thứ 5 tuần 7 | 3 | TV1 |
| Chương 1 (1.1 → 1.2.1.4) | 7 | TV1, TV2, TV3, TV4 |
| Chương 2 (2.1, 2.2) | 8 | TV5 |
| Chương 3 (3.1 → 3.6) | 8 | Cả nhóm |
| Code ứng dụng, code CSDL, code đối tượng | 9, 10 | TV4, TV1 |
| Báo cáo Word, PDF | 8 | TV3 |
| Tên tệp `<Mã nhóm_Mã lớp_Tên tệp>` | 2, 9, 10 | TV3, TV4, TV1 |
