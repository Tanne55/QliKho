CREATE OR ALTER PROCEDURE dbo.tx_user_remove
    @user_id BIGINT,
    @actor_id BIGINT,
    @action NVARCHAR(10) OUTPUT     -- 'locked' hoặc 'deleted'
AS
BEGIN
    SET NOCOUNT ON;

    IF dbo.fn_user_has_role(@actor_id, N'admin') = 0
        THROW 50000, N'Bạn không có quyền quản lý người dùng', 1;

    IF @user_id = @actor_id
        THROW 50000, N'Không thể xóa chính mình', 1;

    BEGIN TRY
        BEGIN TRAN;

        -- Khóa tài khoản đến COMMIT: hai admin cùng xóa thì người sau nhận thông báo, không ghi nhật ký hai lần
        IF NOT EXISTS (SELECT 1 FROM dbo.users WITH (UPDLOCK, HOLDLOCK) WHERE id = @user_id)
            THROW 50000, N'Tài khoản không tồn tại', 1;

        -- Đã có phiếu (lập hoặc duyệt) thì chỉ khóa, giữ lịch sử kho
        IF EXISTS (SELECT 1 FROM dbo.ImportReceipts WHERE FK_CreatedBy = @user_id OR FK_ApprovedBy = @user_id)
            OR EXISTS (SELECT 1 FROM dbo.ExportReceipts WHERE FK_CreatedBy = @user_id OR FK_ApprovedBy = @user_id)
            OR EXISTS (SELECT 1 FROM dbo.StockAdjustments WHERE FK_CreatedBy = @user_id)
        BEGIN
            UPDATE dbo.users SET IsActive = 0, updated_at = SYSDATETIME() WHERE id = @user_id;
            SET @action = N'locked';
        END
        ELSE
        BEGIN
            INSERT INTO dbo.AuditLogs (FK_Actor, Action, TableName, RecordId, OldValue, CreatedAt)
            SELECT @actor_id, N'deleted', N'users', u.id,
                (SELECT u.email, u.name FOR JSON PATH, WITHOUT_ARRAY_WRAPPER), SYSDATETIME()
            FROM dbo.users u
            WHERE u.id = @user_id;

            DELETE FROM dbo.users WHERE id = @user_id;
            SET @action = N'deleted';
        END

        COMMIT;
    END TRY
    BEGIN CATCH
        IF @@TRANCOUNT > 0 ROLLBACK;
        THROW;
    END CATCH
END
