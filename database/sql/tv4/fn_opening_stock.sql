CREATE OR ALTER FUNCTION dbo.fn_opening_stock(@product_id BIGINT, @date DATE)
RETURNS INT
AS
BEGIN
    -- Tồn đầu ngày @date = tổng thẻ kho trước ngày đó
    RETURN (
        SELECT ISNULL(SUM(Quantity), 0)
        FROM dbo.StockMovements
        WHERE FK_Product = @product_id AND MovementDate < @date
    );
END
