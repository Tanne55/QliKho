CREATE OR ALTER FUNCTION dbo.fn_stock_status(@quantity INT, @min_stock INT)
RETURNS NVARCHAR(10)
AS
BEGIN
    -- 'out' = hết hàng, 'low' = dưới tồn tối thiểu, 'ok' = đủ
    RETURN CASE
        WHEN @quantity <= 0 THEN N'out'
        WHEN @quantity < @min_stock THEN N'low'
        ELSE N'ok'
    END;
END
