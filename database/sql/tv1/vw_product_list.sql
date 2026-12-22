CREATE OR ALTER VIEW dbo.vw_product_list
AS
SELECT
    p.Id,
    p.Code,
    p.Name,
    p.Unit,
    p.ImportPrice,
    p.SalePrice,
    p.Quantity,
    p.MinStock,
    p.FK_Category,
    c.Name AS CategoryName,
    p.Quantity * p.ImportPrice AS StockValue,
    dbo.fn_stock_status(p.Quantity, p.MinStock) AS StockStatus
FROM dbo.Products p
JOIN dbo.Categories c ON c.Id = p.FK_Category
