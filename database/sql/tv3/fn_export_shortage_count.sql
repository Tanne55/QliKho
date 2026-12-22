CREATE OR ALTER FUNCTION dbo.fn_export_shortage_count(@receipt_id BIGINT)
RETURNS INT
AS
BEGIN
    -- Số dòng chi tiết thiếu tồn. Xét theo tổng số lượng của sản phẩm trong phiếu:
    -- một sản phẩm nằm trên nhiều dòng có thể đủ từng dòng nhưng thiếu khi cộng lại.
    RETURN (
        SELECT COUNT(*)
        FROM (
            SELECT FK_Product, SUM(Quantity) OVER (PARTITION BY FK_Product) AS Quantity
            FROM dbo.ExportReceiptDetails
            WHERE FK_ExportReceipt = @receipt_id
        ) d
        JOIN dbo.Products p ON p.Id = d.FK_Product
        WHERE d.Quantity > p.Quantity
    );
END
