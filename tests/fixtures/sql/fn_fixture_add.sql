CREATE OR ALTER FUNCTION dbo.fn_fixture_add (@a INT, @b INT)
RETURNS INT
AS
BEGIN
    RETURN @a + @b;
END
