CREATE OR ALTER TRIGGER dbo.trg_products_delete
ON dbo.Products
INSTEAD OF DELETE
AS
BEGIN
    SET NOCOUNT ON;

    -- Phải là INSTEAD OF: với AFTER, khóa ngoại NO ACTION báo lỗi 547 trước khi trigger chạy
    IF EXISTS (
        SELECT 1
        FROM deleted d
        WHERE EXISTS (SELECT 1 FROM dbo.StockMovements m WHERE m.FK_Product = d.Id)
            OR EXISTS (SELECT 1 FROM dbo.ImportReceiptDetails i WHERE i.FK_Product = d.Id)
            OR EXISTS (SELECT 1 FROM dbo.ExportReceiptDetails e WHERE e.FK_Product = d.Id)
    )
        THROW 50000, N'Sản phẩm đã phát sinh nhập/xuất kho, không thể xóa', 1;

    DELETE FROM dbo.Products WHERE Id IN (SELECT Id FROM deleted);
END
