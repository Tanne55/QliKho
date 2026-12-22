CREATE OR ALTER TRIGGER dbo.trg_products_update
ON dbo.Products
AFTER UPDATE
AS
BEGIN
    SET NOCOUNT ON;

    -- Một dòng âm là hủy cả câu lệnh
    IF EXISTS (SELECT 1 FROM inserted WHERE Quantity < 0)
        THROW 50000, N'Tồn kho không được âm', 1;
END
