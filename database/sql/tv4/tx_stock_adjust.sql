CREATE OR ALTER PROCEDURE dbo.tx_stock_adjust
    @product_id BIGINT,
    @new_quantity INT,              -- số lượng thực tế đếm được
    @reason NVARCHAR(255),
    @user_id BIGINT,
    @adjustment_id BIGINT OUTPUT
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @code NVARCHAR(30), @old INT, @lock INT;

    IF dbo.fn_user_has_role(@user_id, N'admin,manager') = 0
        THROW 50000, N'Bạn không có quyền kiểm kê', 1;

    BEGIN TRY
        BEGIN TRAN;

        -- Khóa sản phẩm: tồn không đổi được nữa cho đến COMMIT
        SELECT @old = Quantity
        FROM dbo.Products WITH (UPDLOCK, HOLDLOCK)
        WHERE Id = @product_id;

        IF @old IS NULL
            THROW 50000, N'Sản phẩm không tồn tại', 1;

        IF @new_quantity = @old
            THROW 50000, N'Số lượng thực tế trùng với tồn hiện tại', 1;

        -- Xếp hàng việc cấp mã đến COMMIT: hai người kiểm kê cùng lúc không nhận trùng mã
        EXEC @lock = sys.sp_getapplock @Resource = N'receipt_code_KK', @LockMode = 'Exclusive',
            @LockOwner = 'Transaction', @LockTimeout = 10000;
        IF @lock < 0
            THROW 50000, N'Hệ thống đang bận cấp mã phiếu, vui lòng thử lại', 1;

        SET @code = dbo.fn_next_receipt_code(N'KK');

        INSERT INTO dbo.StockAdjustments (Code, FK_Product, OldQuantity, NewQuantity, Reason, FK_CreatedBy, CreatedAt)
        VALUES (@code, @product_id, @old, @new_quantity, @reason, @user_id, SYSDATETIME());

        SET @adjustment_id = SCOPE_IDENTITY();

        -- trg_products_update chặn tồn âm
        UPDATE dbo.Products
        SET Quantity = @new_quantity, UpdatedAt = SYSDATETIME()
        WHERE Id = @product_id;

        INSERT INTO dbo.StockMovements (FK_Product, Type, RefType, RefId, RefCode, Quantity, BalanceAfter, MovementDate, CreatedAt)
        VALUES (@product_id, N'adjust', N'StockAdjustment', @adjustment_id, @code, @new_quantity - @old, @new_quantity,
            CAST(SYSDATETIME() AS DATE), SYSDATETIME());

        COMMIT;
    END TRY
    BEGIN CATCH
        IF @@TRANCOUNT > 0 ROLLBACK;
        THROW;
    END CATCH
END
