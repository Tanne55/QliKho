<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Thay RefreshDatabase: không bọc test trong transaction (procedure tự quản lý transaction).
 * migrate:fresh một lần cho mỗi tiến trình, trước mỗi test xóa sạch dữ liệu.
 */
trait TruncatesDatabase
{
    protected function setUpTruncatesDatabase() : void
    {
        // Chặn xóa nhầm CSDL thật (vd. khi config đã cache nên phpunit.xml không có tác dụng)
        if (! str_ends_with(DB::getDatabaseName(), "_test")) {
            throw new RuntimeException("Chỉ được chạy test trên CSDL *_test, đang là " . DB::getDatabaseName());
        }

        // Cờ dùng chung: static khai trong trait sẽ bị tách riêng cho từng class dùng trait
        if (! RefreshDatabaseState::$migrated) {
            Artisan::call("migrate:fresh");
            RefreshDatabaseState::$migrated = true;
        }

        $this->truncateAllTables();
    }

    private function truncateAllTables() : void
    {
        $tables = array_map(
            fn ($t) => "[{$t->schema_name}].[{$t->name}]",
            DB::select("SELECT SCHEMA_NAME(schema_id) AS schema_name, name FROM sys.tables WHERE is_ms_shipped = 0 AND name <> 'migrations'")
        );

        foreach ($tables as $table) {
            DB::unprepared("ALTER TABLE {$table} NOCHECK CONSTRAINT ALL; ALTER TABLE {$table} DISABLE TRIGGER ALL;");
        }

        foreach ($tables as $table) {
            DB::unprepared("DELETE FROM {$table}");
        }

        foreach ($tables as $table) {
            DB::unprepared("ALTER TABLE {$table} WITH CHECK CHECK CONSTRAINT ALL; ALTER TABLE {$table} ENABLE TRIGGER ALL;");
        }
    }
}
