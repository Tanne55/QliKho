CREATE OR ALTER PROCEDURE dbo.sp_receipt_cancel
    @type NVARCHAR(6),              -- 'import' hoặc 'export'
    @receipt_id BIGINT,
    @actor_id BIGINT
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @msg NVARCHAR(2048), @code NVARCHAR(30), @status NVARCHAR(20);

    IF dbo.fn_user_has_role(@actor_id, N'admin,manager') = 0
        THROW 50000, N'Bạn không có quyền hủy phiếu', 1;

    BEGIN TRY
        BEGIN TRAN;

        -- Tự kiểm tra trạng thái dưới khóa, không dựa riêng vào trigger
        IF @type = N'import'
            SELECT @code = Code, @status = Status FROM dbo.ImportReceipts WITH (UPDLOCK, HOLDLOCK) WHERE Id = @receipt_id;
        ELSE IF @type = N'export'
            SELECT @code = Code, @status = Status FROM dbo.ExportReceipts WITH (UPDLOCK, HOLDLOCK) WHERE Id = @receipt_id;

        IF @code IS NULL
            THROW 50000, N'Phiếu không tồn tại', 1;

        IF @status <> N'draft'
        BEGIN
            SET @msg = CONCAT(N'Phiếu ', @code, N' không còn ở trạng thái nháp');
            THROW 50000, @msg, 1;
        END;

        IF @type = N'import'
            UPDATE dbo.ImportReceipts SET Status = N'cancelled', UpdatedAt = SYSDATETIME() WHERE Id = @receipt_id;
        ELSE
            UPDATE dbo.ExportReceipts SET Status = N'cancelled', UpdatedAt = SYSDATETIME() WHERE Id = @receipt_id;

        COMMIT;
    END TRY
    BEGIN CATCH
        IF @@TRANCOUNT > 0 ROLLBACK;
        THROW;
    END CATCH
END
