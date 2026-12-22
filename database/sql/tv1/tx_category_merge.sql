CREATE OR ALTER PROCEDURE dbo.tx_category_merge
    @from_id BIGINT,
    @to_id BIGINT,
    @moved INT OUTPUT       -- số sản phẩm đã chuyển
AS
BEGIN
    SET NOCOUNT ON;

    IF @from_id = @to_id
        THROW 50000, N'Không thể gộp danh mục vào chính nó', 1;

    BEGIN TRY
        BEGIN TRAN;

        -- Giữ khóa hai danh mục đến COMMIT để không bị xóa / gộp đồng thời
        IF (SELECT COUNT(*) FROM dbo.Categories WITH (UPDLOCK, HOLDLOCK) WHERE Id IN (@from_id, @to_id)) < 2
            THROW 50000, N'Danh mục không tồn tại', 1;

        UPDATE dbo.Products
        SET FK_Category = @to_id, UpdatedAt = SYSDATETIME()
        WHERE FK_Category = @from_id;

        SET @moved = @@ROWCOUNT;

        DELETE FROM dbo.Categories WHERE Id = @from_id;

        COMMIT;
    END TRY
    BEGIN CATCH
        IF @@TRANCOUNT > 0 ROLLBACK;
        THROW;
    END CATCH
END
