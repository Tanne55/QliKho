CREATE OR ALTER TRIGGER dbo.trg_export_receipts_update
ON dbo.ExportReceipts
AFTER UPDATE
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @msg NVARCHAR(2048), @code NVARCHAR(30), @status NVARCHAR(20);

    -- Phiếu đã duyệt / đã hủy là lịch sử kho, không sửa được nữa
    SELECT TOP (1) @code = Code FROM deleted WHERE Status <> N'draft' ORDER BY Id;
    IF @code IS NOT NULL
    BEGIN
        SET @msg = CONCAT(N'Phiếu ', @code, N' không còn ở trạng thái nháp');
        THROW 50000, @msg, 1;
    END;

    SELECT TOP (1) @status = Status FROM inserted WHERE Status NOT IN (N'draft', N'approved', N'cancelled') ORDER BY Id;
    IF @status IS NOT NULL
    BEGIN
        SET @msg = CONCAT(N'Trạng thái phiếu không hợp lệ: ', @status);
        SET @msg = REPLACE(@msg, N'%', N'%%');  -- THROW coi % là ký tự đặc biệt
        THROW 50000, @msg, 1;
    END;

    IF EXISTS (SELECT 1 FROM inserted WHERE Status = N'approved' AND FK_ApprovedBy IS NULL)
        THROW 50000, N'Phiếu đã duyệt phải có người duyệt', 1;
END
