CREATE OR ALTER PROCEDURE dbo.sp_user_register
    @name NVARCHAR(255),
    @email NVARCHAR(255),
    @phone NVARCHAR(20),
    @password_hash NVARCHAR(255),
    @user_id BIGINT OUTPUT
AS
BEGIN
    SET NOCOUNT ON;

    IF EXISTS (SELECT 1 FROM dbo.users WHERE email = @email)
    BEGIN
        DECLARE @msg NVARCHAR(2048) = CONCAT(N'Email ', @email, N' đã được sử dụng');
        SET @msg = REPLACE(@msg, N'%', N'%%');  -- THROW coi % là ký tự đặc biệt
        THROW 50000, @msg, 1;
    END;

    -- Tự đăng ký luôn là Nhân viên kho
    INSERT INTO dbo.users (name, email, Phone, password, FK_Role, IsActive, created_at, updated_at)
    VALUES (@name, @email, @phone, @password_hash,
        (SELECT Id FROM dbo.Roles WHERE Code = 'staff'), 1, SYSDATETIME(), SYSDATETIME());

    SET @user_id = SCOPE_IDENTITY();
END
