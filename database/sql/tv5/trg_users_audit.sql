CREATE OR ALTER TRIGGER dbo.trg_users_audit
ON dbo.users
AFTER UPDATE
AS
BEGIN
    SET NOCOUNT ON;

    DECLARE @actor BIGINT = TRY_CAST(SESSION_CONTEXT(N'app_user_id') AS BIGINT);

    -- Mỗi dòng bị sửa, mỗi loại thay đổi ghi một dòng nhật ký (không ghi hash mật khẩu)
    INSERT INTO dbo.AuditLogs (FK_Actor, Action, TableName, RecordId, OldValue, NewValue, CreatedAt)
    SELECT @actor, c.Action, N'users', i.id, c.OldValue, c.NewValue, SYSDATETIME()
    FROM inserted i
    JOIN deleted d ON d.id = i.id
    CROSS APPLY (
        SELECT N'role_changed' AS Action,
            (SELECT d.FK_Role FOR JSON PATH, WITHOUT_ARRAY_WRAPPER, INCLUDE_NULL_VALUES) AS OldValue,
            (SELECT i.FK_Role FOR JSON PATH, WITHOUT_ARRAY_WRAPPER, INCLUDE_NULL_VALUES) AS NewValue
        WHERE i.FK_Role IS DISTINCT FROM d.FK_Role
        UNION ALL
        SELECT N'locked', NULL, NULL WHERE d.IsActive = 1 AND i.IsActive = 0
        UNION ALL
        SELECT N'unlocked', NULL, NULL WHERE d.IsActive = 0 AND i.IsActive = 1
        UNION ALL
        -- BIN2: hash phân biệt hoa thường, còn collation của DB thì không
        SELECT N'password_changed', NULL, NULL
        WHERE i.password COLLATE Latin1_General_BIN2 IS DISTINCT FROM d.password COLLATE Latin1_General_BIN2
    ) c;
END
