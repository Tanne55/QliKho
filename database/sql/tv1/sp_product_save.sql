CREATE OR ALTER PROCEDURE dbo.sp_product_save
    @id BIGINT,                     -- NULL = thêm mới
    @code NVARCHAR(30),
    @name NVARCHAR(200),
    @unit NVARCHAR(30),
    @import_price DECIMAL(15,2),
    @sale_price DECIMAL(15,2),
    @min_stock INT,
    @description NVARCHAR(MAX),
    @category_id BIGINT,
    @product_id BIGINT OUTPUT
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @msg NVARCHAR(2048);

    IF EXISTS (SELECT 1 FROM dbo.Products WHERE Code = @code AND Id IS DISTINCT FROM @id)
    BEGIN
        SET @msg = CONCAT(N'Mã sản phẩm ', @code, N' đã tồn tại');
        SET @msg = REPLACE(@msg, N'%', N'%%');  -- THROW coi % là ký tự đặc biệt
        THROW 50000, @msg, 1;
    END;

    IF @import_price < 0 OR @sale_price < 0
        THROW 50000, N'Giá không được âm', 1;

    IF NOT EXISTS (SELECT 1 FROM dbo.Categories WHERE Id = @category_id)
        THROW 50000, N'Danh mục không tồn tại', 1;

    -- Không ghi Quantity: tồn kho chỉ thay đổi qua phiếu nhập/xuất (thêm mới dùng mặc định 0)
    IF @id IS NULL
    BEGIN
        INSERT INTO dbo.Products (Code, Name, Unit, ImportPrice, SalePrice, MinStock, Description, FK_Category, CreatedAt, UpdatedAt)
        VALUES (@code, @name, @unit, @import_price, @sale_price, @min_stock, @description, @category_id, SYSDATETIME(), SYSDATETIME());

        SET @product_id = SCOPE_IDENTITY();
    END
    ELSE
    BEGIN
        UPDATE dbo.Products
        SET Code = @code,
            Name = @name,
            Unit = @unit,
            ImportPrice = @import_price,
            SalePrice = @sale_price,
            MinStock = @min_stock,
            Description = @description,
            FK_Category = @category_id,
            UpdatedAt = SYSDATETIME()
        WHERE Id = @id;

        IF @@ROWCOUNT = 0
            THROW 50000, N'Sản phẩm không tồn tại', 1;

        SET @product_id = @id;
    END
END
