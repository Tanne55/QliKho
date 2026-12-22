CREATE OR ALTER PROCEDURE dbo.sp_fixture_fail
AS
BEGIN
    SET NOCOUNT ON;
    THROW 50000, N'Lỗi thử có dấu', 1;
END
