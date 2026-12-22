CREATE OR ALTER VIEW dbo.vw_import_receipts
AS
SELECT
    r.Id,
    r.Code,
    r.Status,
    r.ReceiptDate,
    r.TotalAmount,
    r.Note,
    r.FK_Supplier,
    s.Name AS SupplierName,
    r.FK_CreatedBy,
    c.name AS CreatorName,
    r.FK_ApprovedBy,
    a.name AS ApproverName,
    r.ApprovedAt,
    (SELECT COUNT(*) FROM dbo.ImportReceiptDetails d WHERE d.FK_ImportReceipt = r.Id) AS ItemCount,
    r.CreatedAt
FROM dbo.ImportReceipts r
JOIN dbo.Suppliers s ON s.Id = r.FK_Supplier
JOIN dbo.users c ON c.id = r.FK_CreatedBy
LEFT JOIN dbo.users a ON a.id = r.FK_ApprovedBy
