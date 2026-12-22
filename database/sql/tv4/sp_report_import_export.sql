CREATE OR ALTER PROCEDURE dbo.sp_report_import_export
    @from DATE,
    @to DATE,
    @category_id BIGINT             -- NULL = mọi danh mục
AS
BEGIN
    SET NOCOUNT ON;

    -- from sau to (web chỉ truyền to, from mặc định đầu tháng này): kỳ rỗng, tồn đầu = tồn cuối tại to
    IF @from > @to
        SET @from = DATEADD(day, 1, @to);

    SELECT
        p.Code AS ProductCode,
        p.Name AS ProductName,
        p.Unit,
        c.Name AS CategoryName,
        dbo.fn_opening_stock(p.Id, @from) AS Opening,
        SUM(CASE WHEN m.MovementDate >= @from AND m.Quantity > 0 THEN m.Quantity ELSE 0 END) AS QtyIn,
        SUM(CASE WHEN m.MovementDate >= @from AND m.Quantity < 0 THEN -m.Quantity ELSE 0 END) AS QtyOut,
        dbo.fn_opening_stock(p.Id, DATEADD(day, 1, @to)) AS Closing,
        dbo.fn_opening_stock(p.Id, DATEADD(day, 1, @to)) * p.ImportPrice AS ClosingValue
    FROM dbo.StockMovements m
    JOIN dbo.Products p ON p.Id = m.FK_Product
    JOIN dbo.Categories c ON c.Id = p.FK_Category
    WHERE m.MovementDate <= @to
        AND (@category_id IS NULL OR p.FK_Category = @category_id)
    GROUP BY p.Id, p.Code, p.Name, p.Unit, p.ImportPrice, c.Name
    ORDER BY p.Code;
END
