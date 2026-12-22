CREATE OR ALTER PROCEDURE dbo.tx_import_approve
    @receipt_id BIGINT,
    @approver_id BIGINT,
    @approved_at DATETIME2          -- NULL = hiện tại
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @msg NVARCHAR(2048), @code NVARCHAR(30), @status NVARCHAR(20), @date DATE, @locked BIGINT;

    IF dbo.fn_user_has_role(@approver_id, N'admin,manager') = 0
        THROW 50000, N'Bạn không có quyền duyệt phiếu', 1;

    BEGIN TRY
        BEGIN TRAN;

        -- Thứ tự khóa cố định (phiếu trước, sản phẩm sau theo Id) để tránh deadlock
        SELECT @code = Code, @status = Status, @date = ReceiptDate
        FROM dbo.ImportReceipts WITH (UPDLOCK, HOLDLOCK)
        WHERE Id = @receipt_id;

        IF @code IS NULL
            THROW 50000, N'Phiếu không tồn tại', 1;

        IF @status <> N'draft'
        BEGIN
            SET @msg = CONCAT(N'Phiếu ', @code, N' không còn ở trạng thái nháp');
            THROW 50000, @msg, 1;
        END;

        SELECT @locked = Id
        FROM dbo.Products WITH (UPDLOCK, HOLDLOCK)
        WHERE Id IN (SELECT FK_Product FROM dbo.ImportReceiptDetails WHERE FK_ImportReceipt = @receipt_id)
        ORDER BY Id;

        -- Gộp theo sản phẩm: UPDATE ... JOIN chỉ cộng mỗi dòng Products một lần
        UPDATE p
        SET p.Quantity = p.Quantity + d.Quantity, p.UpdatedAt = SYSDATETIME()
        FROM dbo.Products p
        JOIN (
            SELECT FK_Product, SUM(Quantity) AS Quantity
            FROM dbo.ImportReceiptDetails
            WHERE FK_ImportReceipt = @receipt_id
            GROUP BY FK_Product
        ) d ON d.FK_Product = p.Id;

        -- BalanceAfter = tồn cuối trừ phần của các dòng sau cùng sản phẩm trong phiếu
        INSERT INTO dbo.StockMovements (FK_Product, Type, RefType, RefId, RefCode, Quantity, BalanceAfter, MovementDate, CreatedAt)
        SELECT d.FK_Product, N'import', N'ImportReceipt', @receipt_id, @code, d.Quantity,
            p.Quantity - ISNULL(SUM(d.Quantity) OVER (
                PARTITION BY d.FK_Product ORDER BY d.Id ROWS BETWEEN 1 FOLLOWING AND UNBOUNDED FOLLOWING), 0),
            @date, SYSDATETIME()
        FROM dbo.ImportReceiptDetails d
        JOIN dbo.Products p ON p.Id = d.FK_Product
        WHERE d.FK_ImportReceipt = @receipt_id
        ORDER BY d.Id;

        UPDATE dbo.ImportReceipts
        SET Status = N'approved', FK_ApprovedBy = @approver_id,
            ApprovedAt = ISNULL(@approved_at, SYSDATETIME()), UpdatedAt = SYSDATETIME()
        WHERE Id = @receipt_id;

        COMMIT;
    END TRY
    BEGIN CATCH
        IF @@TRANCOUNT > 0 ROLLBACK;
        THROW;
    END CATCH
END
