### 3.2.5. Procedure sp_user_save

**Mục đích**

Thêm hoặc sửa tài khoản người dùng. Chỉ quản trị viên được thực hiện; procedure chặn email trùng và không cho quản trị viên tự khóa hoặc đổi vai trò của chính mình. Ứng dụng gọi từ `UserController@store` và `UserController@update`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@id` | `BIGINT` | `NULL` là thêm mới, có giá trị là sửa tài khoản đó |
| `@name` | `NVARCHAR(255)` | Họ tên |
| `@email` | `NVARCHAR(255)` | Email đăng nhập, không được trùng |
| `@phone` | `NVARCHAR(20)` | Số điện thoại |
| `@password_hash` | `NVARCHAR(255)` | Mật khẩu đã băm ở ứng dụng; `NULL` khi sửa là giữ mật khẩu cũ |
| `@role_id` | `BIGINT` | Vai trò |
| `@is_active` | `BIT` | 1 hoạt động, 0 khóa |
| `@actor_id` | `BIGINT` | Người đang thực hiện thao tác |
| `@user_id` | `BIGINT OUTPUT` | Trả về khóa của tài khoản |

**Mã lệnh**

{{sql:tv5/sp_user_save}}

**Kết quả chạy**

Tài khoản mã 8 trước khi sửa:

```sql
SELECT id, name, Phone, RoleCode, IsActive FROM dbo.vw_user_accounts WHERE id = 8;
```

| id | name | Phone | RoleCode | IsActive |
|---|---|---|---|---|
| 8 | Nông Quốc Lộ | 0936584278 | staff | 1 |

Quản trị viên (mã 1) đổi số điện thoại, chuyển người này thành quản lý kho và giữ nguyên mật khẩu:

```sql
DECLARE @user_id BIGINT;
EXEC dbo.sp_user_save
    @id = 8, @name = N'Nông Quốc Lộ', @email = N'thoa.thach@example.org', @phone = N'0912000008',
    @password_hash = NULL, @role_id = 2, @is_active = 1, @actor_id = 1,
    @user_id = @user_id OUTPUT;
SELECT @user_id AS user_id;
```

Đọc lại bằng câu truy vấn trên:

| id | name | Phone | RoleCode | IsActive |
|---|---|---|---|---|
| 8 | Nông Quốc Lộ | 0912000008 | manager | 1 |

Quản trị viên tự khóa tài khoản của mình thì bị từ chối:

```sql
DECLARE @user_id BIGINT;
EXEC dbo.sp_user_save
    @id = 1, @name = N'Quản trị viên', @email = N'admin@qlkho.test', @phone = NULL,
    @password_hash = NULL, @role_id = 1, @is_active = 0, @actor_id = 1,
    @user_id = @user_id OUTPUT;
```

`Msg 50000: Không thể tự khóa hoặc đổi quyền của chính mình`

Tài khoản mã 1 vẫn là `admin` với `IsActive` bằng 1.

**Giải thích**

Chỗ đáng giải thích là điều kiện tự bảo vệ: khi `@id = @actor_id`, procedure chỉ từ chối nếu thao tác khóa tài khoản (`@is_active = 0`) hoặc làm vai trò khác với vai trò đang lưu (`FK_Role IS DISTINCT FROM @role_id`). Quản trị viên vẫn sửa được tên, số điện thoại của mình. Nếu thiếu đoạn này, người quản trị duy nhất có thể tự khóa hoặc tự hạ quyền, và không còn ai vào được trang quản lý người dùng để sửa lại.

Phép kiểm tra quyền đứng đầu procedure dùng `fn_user_has_role` (mục 3.3.5). Khi sửa, `password = COALESCE(@password_hash, password)` giữ mật khẩu cũ nếu ô mật khẩu trên form để trống; nếu gán thẳng tham số thì câu `UPDATE` báo lỗi 515 vì cột `password` không cho `NULL`, và không sửa được hồ sơ khi để trống ô mật khẩu. Đổi vai trò như ví dụ trên còn làm trigger `trg_users_audit` tự ghi một dòng `role_changed` vào nhật ký (mục 3.4).
