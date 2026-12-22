CREATE OR ALTER VIEW dbo.vw_export_receipts
AS
SELECT
    r.Id,
    r.Code,
    r.Status,
    r.ReceiptDate,
    r.TotalAmount,
    r.Note,
    r.FK_Customer,
    k.Name AS CustomerName,
    r.FK_CreatedBy,
    c.name AS CreatorName,
    r.FK_ApprovedBy,
    a.name AS ApproverName,
    r.ApprovedAt,
    (SELECT COUNT(*) FROM dbo.ExportReceiptDetails d WHERE d.FK_ExportReceipt = r.Id) AS ItemCount,
    r.CreatedAt
FROM dbo.ExportReceipts r
JOIN dbo.Customers k ON k.Id = r.FK_Customer
JOIN dbo.users c ON c.id = r.FK_CreatedBy
LEFT JOIN dbo.users a ON a.id = r.FK_ApprovedBy
