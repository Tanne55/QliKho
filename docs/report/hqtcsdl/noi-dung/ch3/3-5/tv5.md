### 3.5.5. Giao tác tx_user_remove

**Mục đích**

Xử lý yêu cầu xóa một tài khoản. Tài khoản đã lập hoặc duyệt phiếu, đã kiểm kê thì chỉ bị khóa để giữ lịch sử kho. Tài khoản chưa có gì thì bị xóa hẳn và để lại một dòng nhật ký. Ứng dụng gọi từ `UserController@destroy`.

**Tham số**

| Tham số | Kiểu | Ý nghĩa |
|---|---|---|
| `@user_id` | `BIGINT` | Tài khoản cần xóa |
| `@actor_id` | `BIGINT` | Người thực hiện, phải là quản trị viên và khác `@user_id` |
| `@action` | `NVARCHAR(10) OUTPUT` | Trả về `locked` (đã khóa) hoặc `deleted` (đã xóa) |

**Mã lệnh**

{{sql:tv5/tx_user_remove}}

**Kết quả chạy**

Tài khoản 9 là nhân viên đã lập nhiều phiếu, tài khoản 5 chưa có phiếu nào. Dữ liệu trước khi chạy:

```sql
SELECT u.id, u.name, u.IsActive, u.ImportCount, u.ExportCount
FROM dbo.vw_user_accounts u WHERE u.id IN (5, 9);
```

| id | name | IsActive | ImportCount | ExportCount |
|---|---|---|---|---|
| 5 | Bà. Bàng Giang | 1 | 0 | 0 |
| 9 | Anh. Phùng Chính Bổng | 1 | 9 | 44 |

```sql
SELECT (SELECT COUNT(*) FROM dbo.users) AS SoTaiKhoan,
    (SELECT COUNT(*) FROM dbo.AuditLogs) AS SoDongNhatKy;
```

| SoTaiKhoan | SoDongNhatKy |
|---|---|
| 10 | 0 |

Trường hợp bị hủy: tài khoản 99 không tồn tại.

```sql
DECLARE @action NVARCHAR(10);
EXEC dbo.tx_user_remove @user_id = 99, @actor_id = 1, @action = @action OUTPUT;
```

`Msg 50000: Tài khoản không tồn tại`

Chạy lại câu đếm trên, số tài khoản và số dòng nhật ký không đổi:

| SoTaiKhoan | SoDongNhatKy |
|---|---|
| 10 | 0 |

Trường hợp thành công, gọi cho cả hai tài khoản để thấy hai cách xử lý:

```sql
EXEC sp_set_session_context N'app_user_id', 1;
DECLARE @a1 NVARCHAR(10), @a2 NVARCHAR(10);
EXEC dbo.tx_user_remove @user_id = 9, @actor_id = 1, @action = @a1 OUTPUT;
EXEC dbo.tx_user_remove @user_id = 5, @actor_id = 1, @action = @a2 OUTPUT;
SELECT @a1 AS TaiKhoan9, @a2 AS TaiKhoan5;
```

| TaiKhoan9 | TaiKhoan5 |
|---|---|
| locked | deleted |

Sau khi chạy, câu `SELECT` đầu tiên chỉ còn trả về tài khoản 9, đã bị khóa:

| id | name | IsActive | ImportCount | ExportCount |
|---|---|---|---|---|
| 9 | Anh. Phùng Chính Bổng | 0 | 9 | 44 |

Nhật ký có hai dòng:

```sql
SELECT FK_Actor, Action, RecordId, OldValue
FROM dbo.AuditLogs ORDER BY Id;
```

| FK_Actor | Action | RecordId | OldValue |
|---|---|---|---|
| 1 | locked | 9 | NULL |
| 1 | deleted | 5 | `{"email":"bvuong@example.net","name":"Bà. Bàng Giang"}` |

**Giải thích**

Hai dòng nhật ký ở trên do hai nơi ghi. Dòng `locked` do `trg_users_audit` ghi, vì khóa tài khoản là lệnh `UPDATE`. Trigger đó không chạy khi `DELETE`, nên ở nhánh xóa, procedure phải tự ghi dòng `deleted`. Việc ghi phải làm trước khi xóa: email và họ tên được đọc từ bảng `users`, xóa rồi thì không còn gì để ghi. Hai lệnh nằm trong một giao tác nên không thể có nhật ký xóa mà tài khoản còn, hoặc tài khoản mất mà không có nhật ký.

Cột `FK_Actor` của `AuditLogs` không có khóa ngoại đến `users`. Nhờ vậy, khi người thao tác sau này cũng bị xóa, nhật ký vẫn giữ mã của họ. Khi thử xóa quản trị viên 1 bằng một quản trị viên khác, tài khoản mất nhưng các dòng `FK_Actor` bằng 1 vẫn còn.

Câu kiểm tra tài khoản tồn tại dùng `UPDLOCK, HOLDLOCK` để hai quản trị viên cùng xóa một tài khoản thì làm lần lượt. Khi thử một bản sao bỏ hai gợi ý khóa và thêm lệnh chờ 2 giây trước `DELETE`, cả hai phiên đều báo `deleted` và nhật ký có hai dòng cho cùng một tài khoản. Với bản có khóa, cũng thêm lệnh chờ như vậy, phiên sau phải chờ 1,75 giây rồi nhận thông báo “Tài khoản không tồn tại”, nhật ký chỉ có một dòng.

Hai kiểm tra về quyền và về việc tự xóa chính mình đặt trước `BEGIN TRAN` vì không cần khóa dòng nào; bị từ chối ở đây thì chưa có giao tác để hủy.
