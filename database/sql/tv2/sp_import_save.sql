CREATE OR ALTER PROCEDURE dbo.sp_import_save
    @id BIGINT,                     -- NULL = tạo phiếu mới
    @supplier_id BIGINT,
    @receipt_date DATE,
    @note NVARCHAR(255),
    @user_id BIGINT,                -- người lập (chỉ dùng khi tạo mới)
    @details NVARCHAR(MAX),         -- JSON [{"FK_Product":1,"Quantity":10,"Price":1000}, …]
    @receipt_id BIGINT OUTPUT
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @msg NVARCHAR(2048), @code NVARCHAR(30), @status NVARCHAR(20), @lock INT;

    BEGIN TRY
        BEGIN TRAN;

        IF @id IS NULL
        BEGIN
            -- Xếp hàng việc cấp mã đến COMMIT: hai người lưu cùng lúc không nhận trùng mã
            EXEC @lock = sys.sp_getapplock @Resource = N'receipt_code_PN', @LockMode = 'Exclusive',
                @LockOwner = 'Transaction', @LockTimeout = 10000;
            IF @lock < 0
                THROW 50000, N'Hệ thống đang bận cấp mã phiếu, vui lòng thử lại', 1;

            INSERT INTO dbo.ImportReceipts (Code, FK_Supplier, FK_CreatedBy, Status, ReceiptDate, Note, CreatedAt, UpdatedAt)
            VALUES (dbo.fn_next_receipt_code(N'PN'), @supplier_id, @user_id, N'draft', @receipt_date, @note, SYSDATETIME(), SYSDATETIME());

            SET @receipt_id = SCOPE_IDENTITY();
        END
        ELSE
        BEGIN
            SELECT @code = Code, @status = Status
            FROM dbo.ImportReceipts WITH (UPDLOCK, ROWLOCK)
            WHERE Id = @id;

            IF @code IS NULL
                THROW 50000, N'Phiếu không tồn tại', 1;

            IF @status <> N'draft'
            BEGIN
                SET @msg = CONCAT(N'Phiếu ', @code, N' không còn ở trạng thái nháp');
                THROW 50000, @msg, 1;
            END;

            UPDATE dbo.ImportReceipts
            SET FK_Supplier = @supplier_id, ReceiptDate = @receipt_date, Note = @note
            WHERE Id = @id;

            DELETE FROM dbo.ImportReceiptDetails WHERE FK_ImportReceipt = @id;

            SET @receipt_id = @id;
        END

        -- LOOP JOIN: OPENJSON luôn bị ước lượng 50 dòng, kiểm tra khóa ngoại sẽ quét cả ImportReceipts
        -- và chờ phiếu đang lưu / duyệt của người khác (deadlock)
        INSERT INTO dbo.ImportReceiptDetails (FK_ImportReceipt, FK_Product, Quantity, Price, Amount)
        SELECT @receipt_id, FK_Product, Quantity, Price, Quantity * Price
        FROM OPENJSON(@details)
            WITH (FK_Product BIGINT '$.FK_Product', Quantity INT '$.Quantity', Price DECIMAL(15,2) '$.Price')
        OPTION (LOOP JOIN);

        UPDATE dbo.ImportReceipts
        SET TotalAmount = (SELECT ISNULL(SUM(Amount), 0) FROM dbo.ImportReceiptDetails WHERE FK_ImportReceipt = @receipt_id),
            UpdatedAt = SYSDATETIME()
        WHERE Id = @receipt_id;

        COMMIT;
    END TRY
    BEGIN CATCH
        IF @@TRANCOUNT > 0 ROLLBACK;
        THROW;
    END CATCH
END
