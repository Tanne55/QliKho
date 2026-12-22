CREATE OR ALTER PROCEDURE dbo.sp_user_save
    @id BIGINT,                     -- NULL = thêm mới
    @name NVARCHAR(255),
    @email NVARCHAR(255),
    @phone NVARCHAR(20),
    @password_hash NVARCHAR(255),   -- NULL khi sửa = giữ mật khẩu cũ
    @role_id BIGINT,
    @is_active BIT,
    @actor_id BIGINT,
    @user_id BIGINT OUTPUT
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @msg NVARCHAR(2048);

    IF dbo.fn_user_has_role(@actor_id, N'admin') = 0
        THROW 50000, N'Bạn không có quyền quản lý người dùng', 1;

    IF @id = @actor_id
        AND EXISTS (SELECT 1 FROM dbo.users WHERE id = @id AND (@is_active = 0 OR FK_Role IS DISTINCT FROM @role_id))
        THROW 50000, N'Không thể tự khóa hoặc đổi quyền của chính mình', 1;

    IF EXISTS (SELECT 1 FROM dbo.users WHERE email = @email AND id IS DISTINCT FROM @id)
    BEGIN
        SET @msg = CONCAT(N'Email ', @email, N' đã được sử dụng');
        SET @msg = REPLACE(@msg, N'%', N'%%');  -- THROW coi % là ký tự đặc biệt
        THROW 50000, @msg, 1;
    END;

    IF @id IS NULL
    BEGIN
        INSERT INTO dbo.users (name, email, Phone, password, FK_Role, IsActive, created_at, updated_at)
        VALUES (@name, @email, @phone, @password_hash, @role_id, @is_active, SYSDATETIME(), SYSDATETIME());

        SET @user_id = SCOPE_IDENTITY();
    END
    ELSE
    BEGIN
        UPDATE dbo.users
        SET name = @name,
            email = @email,
            Phone = @phone,
            password = COALESCE(@password_hash, password),
            FK_Role = @role_id,
            IsActive = @is_active,
            updated_at = SYSDATETIME()
        WHERE id = @id;

        IF @@ROWCOUNT = 0
            THROW 50000, N'Tài khoản không tồn tại', 1;

        SET @user_id = @id;
    END
END
