<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * File nộp bài "code tạo các đối tượng" (php artisan db:export-objects).
 */
class ExportObjectsTest extends TestCase
{
    public function test_export_file() : void
    {
        $path = storage_path('framework/testing/doi-tuong.sql');
        File::ensureDirectoryExists(dirname($path));

        try {
            $this->artisan('db:export-objects', ['path' => $path])->assertExitCode(0);
            $sql = File::get($path);
        } finally {
            File::delete($path);
        }

        // BOM: thiếu nó, SSMS / sqlcmd đọc chữ tiếng Việt thành ký tự lạ
        $this->assertSame("\xEF\xBB\xBF", substr($sql, 0, 3));
        $this->assertStringStartsWith("SET ANSI_NULLS ON;\r\nSET QUOTED_IDENTIFIER ON;\r\nGO\r\n", substr($sql, 3));
        $this->assertSame(28, substr_count($sql, 'CREATE OR ALTER'));
        $this->assertSame(25, preg_match_all('/^-- TV[1-5]: \w+\r\nCREATE OR ALTER/m', $sql));
        $this->assertSame(3, preg_match_all('/^-- Dùng chung: \w+\r\nCREATE OR ALTER/m', $sql));
        // SET + 28 đối tượng + phân quyền, mỗi batch một GO
        $this->assertSame(30, preg_match_all('/^GO\r$/m', $sql));
        $this->assertLessThan(strpos($sql, 'dbo.vw_product_list'), strpos($sql, 'CREATE OR ALTER FUNCTION dbo.fn_stock_status'));
        $this->assertStringContainsString("N'Tồn kho không được âm'", $sql);
        $this->assertStringContainsString('GRANT EXECUTE ON dbo.tx_import_approve TO r_qlkho_manager;', $sql);
    }
}
