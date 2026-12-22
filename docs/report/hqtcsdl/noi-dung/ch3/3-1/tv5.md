### 3.1.5. View vw_user_accounts

**Mục đích**

Cung cấp danh sách tài khoản kèm vai trò và số phiếu mỗi người đã lập cho trang quản lý người dùng (`UserController@index`). View không chứa cột `password` và `remember_token`, nên màn hình danh sách không thể vô tình đưa chúng ra ngoài.

**Cột trả về**

| Cột | Ý nghĩa |
|---|---|
| `id`, `name`, `email`, `Phone` | Khóa, họ tên, email, số điện thoại |
| `IsActive` | 1 là đang hoạt động, 0 là đã khóa |
| `FK_Role`, `RoleCode`, `RoleName` | Khóa, mã và tên vai trò |
| `ImportCount`, `ExportCount` | Số phiếu nhập, phiếu xuất do người này lập |
| `created_at` | Ngày tạo tài khoản |

**Mã lệnh**

{{sql:tv5/vw_user_accounts}}

**Kết quả chạy**

```sql
SELECT TOP (6) id, name, RoleCode, IsActive, ImportCount, ExportCount
FROM dbo.vw_user_accounts
ORDER BY id;
```

| id | name | RoleCode | IsActive | ImportCount | ExportCount |
|---|---|---|---|---|---|
| 1 | Quản trị viên | admin | 1 | 0 | 0 |
| 2 | Trần Quản Lý | manager | 1 | 0 | 0 |
| 3 | Nguyễn Nhân Viên | staff | 1 | 6 | 49 |
| 4 | Bà. Lã Hồ Trang | manager | 1 | 0 | 0 |
| 5 | Bác. Lương Cường Kiệt | manager | 1 | 0 | 0 |
| 6 | Cụ. Khổng Lộc | staff | 1 | 7 | 47 |

Hỏi cột mật khẩu qua view thì SQL Server báo không có cột này:

```sql
SELECT id, password FROM dbo.vw_user_accounts;
```

`Msg 207: Invalid column name 'password'.`

Đọc view bằng quyền của quản lý kho thì bị từ chối, vì chỉ role quản trị được cấp `SELECT` trên view:

```sql
EXECUTE AS USER = 'qlkho_manager';
SELECT id, name FROM dbo.vw_user_accounts;
REVERT;
```

`Msg 229: The SELECT permission was denied on the object 'vw_user_accounts', database 'QLKho2_bc2', schema 'dbo'.`

**Giải thích**

Đoạn quan trọng nhất là danh sách cột được viết rõ từng tên. Nếu viết `u.*`, cột `password` (chuỗi băm) và `remember_token` sẽ đi theo view ra mọi nơi đọc nó. Cột thêm vào bảng `users` sau này cũng sẽ lọt vào view khi view được tạo lại hoặc làm mới bằng `sp_refreshview`.

Cần nói đúng phạm vi: view chỉ giữ cho danh sách tài khoản không có mật khẩu, không thay thế phân quyền trên bảng `users`. Bảng này vẫn phải cho đọc để đăng nhập được (xem Chương 2).

Hai cột đếm phiếu dùng truy vấn con. Nếu `LEFT JOIN` cùng lúc bảng phiếu nhập và phiếu xuất rồi `COUNT`, mỗi phiếu nhập sẽ ghép với mọi phiếu xuất của người đó (tài khoản số 3 thành 6 × 49 dòng) và cả hai số đếm đều sai. Vai trò được nối bằng `LEFT JOIN` vì `users.FK_Role` cho phép `NULL`; tài khoản chưa có vai trò vẫn phải hiện ra để quản trị viên gán lại.
