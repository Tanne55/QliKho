CREATE OR ALTER VIEW dbo.vw_user_accounts
AS
-- Danh sách tài khoản, không lộ password / remember_token
SELECT
    u.id,
    u.name,
    u.email,
    u.Phone,
    u.IsActive,
    u.FK_Role,
    r.Code AS RoleCode,
    r.Name AS RoleName,
    (SELECT COUNT(*) FROM dbo.ImportReceipts i WHERE i.FK_CreatedBy = u.id) AS ImportCount,
    (SELECT COUNT(*) FROM dbo.ExportReceipts e WHERE e.FK_CreatedBy = u.id) AS ExportCount,
    u.created_at
FROM dbo.users u
LEFT JOIN dbo.Roles r ON r.Id = u.FK_Role
