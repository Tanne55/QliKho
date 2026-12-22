<?php

namespace Tests\Unit;

use App\Database\DbSecurity;
use PHPUnit\Framework\TestCase;

/**
 * Ma trận quyền → câu lệnh SQL (không chạm CSDL).
 */
class DbSecurityTest extends TestCase
{
    public function test_statements_contain_key_grants() : void
    {
        $this->assertContains('GRANT EXECUTE ON dbo.tx_import_approve TO r_qlkho_manager;', DbSecurity::statements());
        $this->assertContains(
            "IF IS_ROLEMEMBER(N'r_qlkho_staff', N'r_qlkho_manager') = 0 ALTER ROLE r_qlkho_staff ADD MEMBER r_qlkho_manager;",
            DbSecurity::statements()
        );
    }

    public function test_principals_are_created_before_use() : void
    {
        $statements = DbSecurity::statements();
        $kinds = array_map(fn ($sql) => match (true) {
            str_contains($sql, 'CREATE ROLE') => 1,
            str_contains($sql, 'CREATE USER') => 2,
            str_contains($sql, 'ADD MEMBER') => 3,
            default => 4,
        }, $statements);

        $sorted = $kinds;
        sort($sorted);
        $this->assertSame($sorted, $kinds);
        $this->assertSame("IF DATABASE_PRINCIPAL_ID(N'r_qlkho_guest') IS NULL CREATE ROLE r_qlkho_guest;", $statements[0]);
        $this->assertContains("IF DATABASE_PRINCIPAL_ID(N'qlkho_staff') IS NULL CREATE USER qlkho_staff WITHOUT LOGIN;", $statements);
    }

    public function test_stock_tables_denied_for_guest_tree() : void
    {
        $statements = DbSecurity::statements();

        $this->assertContains('DENY INSERT, UPDATE, DELETE ON dbo.StockMovements TO r_qlkho_guest;', $statements);
        // Tồn kho chỉ đổi qua procedure
        $this->assertEmpty(preg_grep('/^GRANT .*(INSERT|UPDATE).* ON dbo\.Products /', $statements));
    }

    public function test_every_procedure_in_sql_dir_is_granted() : void
    {
        $files = glob(dirname(__DIR__, 2) . '/database/sql/*/{sp,tx}_*.sql', GLOB_BRACE);
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $name = basename($file, '.sql');
            $this->assertNotEmpty(
                preg_grep("/^GRANT EXECUTE ON dbo\.{$name} TO /", DbSecurity::statements()),
                "Chưa cấp quyền EXECUTE cho {$name}"
            );
        }
    }
}
