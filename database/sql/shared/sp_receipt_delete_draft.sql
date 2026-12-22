CREATE OR ALTER PROCEDURE dbo.sp_receipt_delete_draft
    @type NVARCHAR(6),              -- 'import' hoặc 'export'
    @receipt_id BIGINT,
    @actor_id BIGINT
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @msg NVARCHAR(2048), @code NVARCHAR(30), @status NVARCHAR(20), @creator BIGINT;

    BEGIN TRY
        BEGIN TRAN;

        IF @type = N'import'
            SELECT @code = Code, @status = Status, @creator = FK_CreatedBy
            FROM dbo.ImportReceipts WITH (UPDLOCK, HOLDLOCK) WHERE Id = @receipt_id;
        ELSE IF @type = N'export'
            SELECT @code = Code, @status = Status, @creator = FK_CreatedBy
            FROM dbo.ExportReceipts WITH (UPDLOCK, HOLDLOCK) WHERE Id = @receipt_id;

        IF @code IS NULL
            THROW 50000, N'Phiếu không tồn tại', 1;

        IF @status <> N'draft'
        BEGIN
            SET @msg = CONCAT(N'Phiếu ', @code, N' không còn ở trạng thái nháp');
            THROW 50000, @msg, 1;
        END;

        IF dbo.fn_user_has_role(@actor_id, N'admin,manager') = 0 AND (@actor_id IS NULL OR @actor_id <> @creator)
            THROW 50000, N'Bạn chỉ được xóa phiếu nháp do mình tạo', 1;

        -- Chi tiết xóa theo (ON DELETE CASCADE)
        IF @type = N'import'
            DELETE FROM dbo.ImportReceipts WHERE Id = @receipt_id;
        ELSE
            DELETE FROM dbo.ExportReceipts WHERE Id = @receipt_id;

        COMMIT;
    END TRY
    BEGIN CATCH
        IF @@TRANCOUNT > 0 ROLLBACK;
        THROW;
    END CATCH
END
