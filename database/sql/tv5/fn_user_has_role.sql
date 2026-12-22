CREATE OR ALTER FUNCTION dbo.fn_user_has_role(@user_id BIGINT, @codes NVARCHAR(100))
RETURNS BIT
AS
BEGIN
    -- 1 khi user còn hoạt động và có một trong các vai trò trong @codes (vd. 'admin,manager')
    RETURN CASE WHEN EXISTS (
        SELECT 1
        FROM dbo.users u
        JOIN dbo.Roles r ON r.Id = u.FK_Role
        WHERE u.id = @user_id
            AND u.IsActive = 1
            AND r.Code IN (SELECT value FROM STRING_SPLIT(@codes, ','))
    ) THEN 1 ELSE 0 END;
END
