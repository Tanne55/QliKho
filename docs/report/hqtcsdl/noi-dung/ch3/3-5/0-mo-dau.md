## 3.5. Xây dựng giao tác

Giao tác là một nhóm lệnh được thực hiện như một khối: hoặc tất cả được lưu (`COMMIT`), hoặc tất cả bị hủy (`ROLLBACK`). Ví dụ, duyệt phiếu xuất phải trừ tồn, ghi thẻ kho và đổi trạng thái phiếu. Nếu chỉ trừ tồn rồi dừng giữa chừng, số tồn sẽ không khớp với thẻ kho.

Giao tác có bốn tính chất, gọi tắt là ACID:

- **Tính nguyên tử (Atomicity):** mọi lệnh cùng thành công hoặc cùng bị hủy.
- **Tính nhất quán (Consistency):** trước và sau giao tác, dữ liệu đều thỏa mãn các ràng buộc và quy tắc, ví dụ tồn kho không âm.
- **Tính cô lập (Isolation):** các giao tác chạy cùng lúc không làm sai kết quả của nhau. Trong bài, nhóm dùng khóa để bảo đảm điều này.
- **Tính bền vững (Durability):** đã `COMMIT` thì dữ liệu còn nguyên kể cả khi máy chủ mất điện, vì thay đổi đã được ghi vào nhật ký giao tác.

Trong báo cáo này, “giao tác” (tên bắt đầu bằng `tx_`) là procedure thực hiện một nghiệp vụ gồm nhiều thao tác phải cùng thành công hoặc cùng hủy. Một số procedure `sp_` cũng dùng `BEGIN TRAN`, nhưng chỉ để lưu, hủy hoặc xóa phiếu nháp, chưa ảnh hưởng tồn kho.

Cả năm giao tác viết theo cùng một khung (phần trong ngoặc vuông là tùy chọn):

```sql
CREATE [OR ALTER] PROCEDURE ten_schema.tx_ten_giao_tac
    @tham_so kieu_du_lieu
AS
BEGIN
    SET NOCOUNT ON;
    -- kiểm tra không cần khóa, ví dụ quyền của người gọi

    BEGIN TRY
        BEGIN TRAN;
        -- đọc và khóa các dòng sẽ dùng: WITH (UPDLOCK, HOLDLOCK)
        -- kiểm tra điều kiện, THROW nếu không đạt
        -- các lệnh INSERT, UPDATE, DELETE
        COMMIT;
    END TRY
    BEGIN CATCH
        IF @@TRANCOUNT > 0 ROLLBACK;
        THROW;
    END CATCH
END;
```

Các thành phần dùng chung:

| Thành phần | Tác dụng |
|---|---|
| `UPDLOCK` | Đọc và giữ khóa cập nhật trên dòng đến hết giao tác. Giao tác khác cũng đọc bằng `UPDLOCK` hoặc muốn sửa dòng đó thì phải chờ |
| `HOLDLOCK` | Giữ khóa đến hết giao tác và khóa cả khoảng giữa các dòng đã đọc, nên giao tác khác không chèn được dòng mới vào khoảng đó |
| `THROW 50000, ...` | Báo lỗi nghiệp vụ; trong khối `TRY`, lệnh chạy chuyển ngay sang `CATCH` |
| `@@TRANCOUNT > 0` | Chỉ `ROLLBACK` khi còn giao tác đang mở |
| `THROW;` | Báo lại đúng lỗi ban đầu cho nơi gọi, sau khi đã hủy giao tác |

| Giao tác | Người làm | Mục đích |
|---|---|---|
| `tx_category_merge` | TV1 | Chuyển sản phẩm sang danh mục khác rồi xóa danh mục cũ |
| `tx_import_approve` | TV2 | Duyệt phiếu nhập, cộng tồn, ghi thẻ kho |
| `tx_export_approve` | TV3 | Duyệt phiếu xuất, kiểm tra và trừ tồn, ghi thẻ kho |
| `tx_stock_adjust` | TV4 | Lập phiếu kiểm kê, sửa tồn, ghi thẻ kho |
| `tx_user_remove` | TV5 | Xóa tài khoản, hoặc khóa nếu đã có phiếu |
