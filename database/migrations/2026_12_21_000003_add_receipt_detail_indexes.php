<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // [bảng chi tiết => cột khóa ngoại tới phiếu]
    private const TABLES = [
        "ImportReceiptDetails" => "FK_ImportReceipt",
        "ExportReceiptDetails" => "FK_ExportReceipt",
    ];

    /**
     * Thiếu index, mọi WHERE FK_…Receipt = … quét cả bảng và chờ dòng chưa commit của phiếu khác,
     * hai người lưu / duyệt cùng lúc bị deadlock. INCLUDE để SUM và cập nhật tồn chỉ đọc index.
     */
    public function up()
    {
        foreach (self::TABLES as $table => $key) {
            DB::statement("CREATE INDEX IX_{$table}_{$key} ON dbo.{$table} ({$key}) INCLUDE (FK_Product, Quantity, Amount)");
        }
    }

    public function down()
    {
        foreach (self::TABLES as $table => $key) {
            DB::statement("DROP INDEX IF EXISTS IX_{$table}_{$key} ON dbo.{$table}");
        }
    }
};
