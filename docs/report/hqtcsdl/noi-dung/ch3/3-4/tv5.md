### 3.4.5. Trigger trg_users_audit

**Mục đích**

Ghi vào bảng `AuditLogs` mỗi khi tài khoản bị đổi vai trò, bị khóa, được mở khóa hoặc đổi mật khẩu: ai làm, làm gì, với tài khoản nào, vào lúc nào. Quản trị viên xem lại ở trang Nhật ký (`AuditLogController@index`).

**Bảng và sự kiện**

- Bảng: `users`.
- Sự kiện: `AFTER UPDATE`. Trên web, trigger ghi nhật ký khi sửa người dùng (`UserController@update`), khóa tài khoản (`UserController@destroy`) và đổi mật khẩu (`AuthController@updatePassword`).
- Bảng ảo: so sánh từng cặp dòng `deleted` (cũ) và `inserted` (mới) có cùng `id`.

**Mã lệnh**

{{sql:tv5/trg_users_audit}}

**Kết quả chạy**

Trigger này chỉ ghi lại, không từ chối lệnh nào. Vì vậy hai trường hợp dưới đây là thay đổi phải ghi nhật ký và thay đổi không cần ghi. Hai tài khoản dùng để thử là nhân viên kho đang hoạt động, nhật ký chưa có dòng nào:

```sql
SELECT id, FK_Role, IsActive,
    (SELECT COUNT(*) FROM dbo.AuditLogs) AS SoDongNhatKy
FROM dbo.users WHERE id IN (8, 9);
```

| id | FK_Role | IsActive | SoDongNhatKy |
|---|---|---|---|
| 8 | 3 | 1 | 0 |
| 9 | 3 | 1 | 0 |

Trường hợp có ghi: quản trị viên (tài khoản 1) đổi vai trò và khóa hai tài khoản bằng một câu lệnh.

```sql
BEGIN TRAN;
EXEC sp_set_session_context N'app_user_id', 1;

UPDATE dbo.users SET FK_Role = 2, IsActive = 0
WHERE id IN (8, 9);

SELECT FK_Actor, Action, RecordId, OldValue, NewValue
FROM dbo.AuditLogs ORDER BY Id;

ROLLBACK;
```

| FK_Actor | Action | RecordId | OldValue | NewValue |
|---|---|---|---|---|
| 1 | role_changed | 9 | `{"FK_Role":3}` | `{"FK_Role":2}` |
| 1 | locked | 9 | NULL | NULL |
| 1 | role_changed | 8 | `{"FK_Role":3}` | `{"FK_Role":2}` |
| 1 | locked | 8 | NULL | NULL |

Một câu lệnh sửa 2 tài khoản, mỗi tài khoản có 2 thay đổi, nên nhật ký có 4 dòng.

Trường hợp không ghi: đổi số điện thoại và đặt `IsActive = 1` cho hai tài khoản vốn đang mở.

```sql
BEGIN TRAN;

UPDATE dbo.users SET Phone = N'0900000000', IsActive = 1
WHERE id IN (8, 9);

SELECT id, Phone, IsActive,
    (SELECT COUNT(*) FROM dbo.AuditLogs) AS SoDongNhatKy
FROM dbo.users WHERE id IN (8, 9);

ROLLBACK;
```

| id | Phone | IsActive | SoDongNhatKy |
|---|---|---|---|
| 8 | 0900000000 | 1 | 0 |
| 9 | 0900000000 | 1 | 0 |

Số điện thoại đã đổi nhưng nhật ký vẫn trống.

**Giải thích**

Cả trigger là một câu `INSERT ... SELECT` ghép `inserted` với `deleted` theo `id`, rồi dùng `CROSS APPLY` để sinh ra không, một hoặc nhiều dòng nhật ký cho mỗi tài khoản. Mỗi nhánh `UNION ALL` là một loại thay đổi, có điều kiện riêng. Nhờ xử lý cả tập dòng, sửa bao nhiêu tài khoản cùng lúc cũng không sót.

Điều kiện phải so sánh giá trị cũ với giá trị mới. Hàm `UPDATE(IsActive)` không đủ, vì nó đúng cả khi cột được gán lại giá trị cũ, như trường hợp thứ hai ở trên. `sp_user_save` luôn gán lại mọi cột nên nếu dùng hàm này, mỗi lần sửa tên cũng bị coi là có đổi trạng thái.

Hai phép so sánh cần cách viết riêng:

- `FK_Role` có thể là `NULL`. `IS DISTINCT FROM` nhận ra thay đổi từ có vai trò sang `NULL`; với `<>`, so sánh có `NULL` không bao giờ đúng nên việc gỡ vai trò sẽ không được ghi.
- `password` là chuỗi băm có phân biệt chữ hoa, chữ thường, còn collation của cơ sở dữ liệu là loại không phân biệt (`CI`). So sánh bằng `Latin1_General_BIN2` để hai chuỗi chỉ khác kiểu chữ vẫn bị coi là khác. Nhật ký chỉ ghi là mật khẩu đã đổi, không ghi chuỗi băm.

Trigger không có tham số nên lấy người thao tác từ `SESSION_CONTEXT`. Middleware `UseDatabaseRole` ghi mã người đăng nhập vào đó ở đầu mỗi request. Nếu ai đó sửa thẳng trong SSMS mà không đặt giá trị này thì `FK_Actor` là `NULL`.

Trigger dùng `AFTER` để chỉ ghi khi câu lệnh đã qua kiểm tra ràng buộc. Dòng nhật ký nằm cùng giao tác với lệnh sửa: lệnh sửa bị hủy thì nhật ký cũng không còn.
