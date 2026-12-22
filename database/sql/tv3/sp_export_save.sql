CREATE OR ALTER PROCEDURE dbo.sp_export_save
    @id BIGINT,                     -- NULL = tạo phiếu mới
    @customer_id BIGINT,
    @receipt_date DATE,
    @note NVARCHAR(255),
    @user_id BIGINT,                -- người thao tác: người lập khi tạo mới, người sửa khi @id có giá trị
    @details NVARCHAR(MAX),         -- JSON [{"FK_Product":1,"Quantity":10,"Price":1000}, …]
    @receipt_id BIGINT OUTPUT
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @msg NVARCHAR(2048), @code NVARCHAR(30), @status NVARCHAR(20), @creator BIGINT, @lock INT;

    BEGIN TRY
        BEGIN TRAN;

        IF @id IS NULL
        BEGIN
            IF dbo.fn_user_has_role(@user_id, N'admin,manager,staff') = 0
                THROW 50000, N'Bạn không có quyền lập phiếu', 1;

            -- Xếp hàng việc cấp mã đến COMMIT: hai người lưu cùng lúc không nhận trùng mã
            EXEC @lock = sys.sp_getapplock @Resource = N'receipt_code_PX', @LockMode = 'Exclusive',
                @LockOwner = 'Transaction', @LockTimeout = 10000;
            IF @lock < 0
                THROW 50000, N'Hệ thống đang bận cấp mã phiếu, vui lòng thử lại', 1;

            INSERT INTO dbo.ExportReceipts (Code, FK_Customer, FK_CreatedBy, Status, ReceiptDate, Note, CreatedAt, UpdatedAt)
            VALUES (dbo.fn_next_receipt_code(N'PX'), @customer_id, @user_id, N'draft', @receipt_date, @note, SYSDATETIME(), SYSDATETIME());

            SET @receipt_id = SCOPE_IDENTITY();
        END
        ELSE
        BEGIN
            SELECT @code = Code, @status = Status, @creator = FK_CreatedBy
            FROM dbo.ExportReceipts WITH (UPDLOCK, ROWLOCK)
            WHERE Id = @id;

            IF @code IS NULL
                THROW 50000, N'Phiếu không tồn tại', 1;

            IF @status <> N'draft'
            BEGIN
                SET @msg = CONCAT(N'Phiếu ', @code, N' không còn ở trạng thái nháp');
                THROW 50000, @msg, 1;
            END;

            IF dbo.fn_user_has_role(@user_id, N'admin,manager') = 0 AND (@user_id IS NULL OR @user_id <> @creator)
                THROW 50000, N'Bạn chỉ được sửa phiếu nháp do mình tạo', 1;

            UPDATE dbo.ExportReceipts
            SET FK_Customer = @customer_id, ReceiptDate = @receipt_date, Note = @note
            WHERE Id = @id;

            DELETE FROM dbo.ExportReceiptDetails WHERE FK_ExportReceipt = @id;

            SET @receipt_id = @id;
        END

        -- LOOP JOIN: OPENJSON luôn bị ước lượng 50 dòng, kiểm tra khóa ngoại sẽ quét cả ExportReceipts
        -- và chờ phiếu đang lưu / duyệt của người khác (deadlock)
        INSERT INTO dbo.ExportReceiptDetails (FK_ExportReceipt, FK_Product, Quantity, Price, Amount)
        SELECT @receipt_id, FK_Product, Quantity, Price, Quantity * Price
        FROM OPENJSON(@details)
            WITH (FK_Product BIGINT '$.FK_Product', Quantity INT '$.Quantity', Price DECIMAL(15,2) '$.Price')
        OPTION (LOOP JOIN);

        IF @@ROWCOUNT = 0
            THROW 50000, N'Phiếu phải có ít nhất 1 sản phẩm', 1;

        -- Xét Amount thay cho Price (cùng dấu khi Quantity > 0): index của bảng chi tiết có Amount, không có Price,
        -- đọc Price phải quét cả bảng và chờ phiếu của người khác
        IF EXISTS (SELECT 1 FROM dbo.ExportReceiptDetails WHERE FK_ExportReceipt = @receipt_id AND (Quantity <= 0 OR Amount < 0))
            THROW 50000, N'Số lượng phải lớn hơn 0 và đơn giá không được âm', 1;

        UPDATE dbo.ExportReceipts
        SET TotalAmount = (SELECT ISNULL(SUM(Amount), 0) FROM dbo.ExportReceiptDetails WHERE FK_ExportReceipt = @receipt_id),
            UpdatedAt = SYSDATETIME()
        WHERE Id = @receipt_id;

        COMMIT;
    END TRY
    BEGIN CATCH
        IF @@TRANCOUNT > 0 ROLLBACK;
        THROW;
    END CATCH
END
