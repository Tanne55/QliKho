CREATE OR ALTER FUNCTION dbo.fn_next_receipt_code(@prefix NCHAR(2))
RETURNS NVARCHAR(30)
AS
BEGIN
    -- 'PN' phiếu nhập, 'PX' phiếu xuất, 'KK' phiếu kiểm kê; loại khác trả NULL.
    -- Theo số lớn nhất trong Code, không theo Id vì DELETE không reset identity.
    DECLARE @n INT;

    IF @prefix = N'PN'
        SELECT @n = MAX(TRY_CAST(SUBSTRING(Code, 3, 10) AS INT)) FROM dbo.ImportReceipts;
    ELSE IF @prefix = N'PX'
        SELECT @n = MAX(TRY_CAST(SUBSTRING(Code, 3, 10) AS INT)) FROM dbo.ExportReceipts;
    ELSE IF @prefix = N'KK'
        SELECT @n = MAX(TRY_CAST(SUBSTRING(Code, 3, 10) AS INT)) FROM dbo.StockAdjustments;
    ELSE
        RETURN NULL;

    SET @n = ISNULL(@n, 0) + 1;

    -- Đệm đủ 5 chữ số; từ 100000 giữ nguyên số (RIGHT sẽ cắt mất chữ số đầu)
    RETURN @prefix + CASE
        WHEN @n < 100000 THEN RIGHT('00000' + CAST(@n AS NVARCHAR(10)), 5)
        ELSE CAST(@n AS NVARCHAR(10))
    END;
END
