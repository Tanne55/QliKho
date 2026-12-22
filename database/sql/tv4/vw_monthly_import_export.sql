CREATE OR ALTER VIEW dbo.vw_monthly_import_export
AS
-- Giá trị theo phiếu đã duyệt, số lượng theo thẻ kho (không tính kiểm kê); mỗi tháng có phát sinh một dòng
SELECT
    Month,
    SUM(ImportValue) AS ImportValue,
    SUM(ExportValue) AS ExportValue,
    SUM(ImportQuantity) AS ImportQuantity,
    SUM(ExportQuantity) AS ExportQuantity
FROM (
    SELECT CONVERT(char(7), ReceiptDate, 126) AS Month,
        TotalAmount AS ImportValue, 0 AS ExportValue, 0 AS ImportQuantity, 0 AS ExportQuantity
    FROM dbo.ImportReceipts
    WHERE Status = N'approved'
    UNION ALL
    SELECT CONVERT(char(7), ReceiptDate, 126), 0, TotalAmount, 0, 0
    FROM dbo.ExportReceipts
    WHERE Status = N'approved'
    UNION ALL
    SELECT CONVERT(char(7), MovementDate, 126), 0, 0,
        CASE WHEN Type = N'import' THEN ABS(Quantity) ELSE 0 END,
        CASE WHEN Type = N'export' THEN ABS(Quantity) ELSE 0 END
    FROM dbo.StockMovements
    WHERE Type IN (N'import', N'export')
) s
GROUP BY Month
