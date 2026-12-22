<?php

namespace App\Database;

use Illuminate\Support\Facades\DB;

/**
 * Phân quyền tầng CSDL: 4 database role lồng nhau (guest ⊂ staff ⊂ manager ⊂ admin), mỗi role một
 * database user WITHOUT LOGIN để middleware UseDatabaseRole chạy EXECUTE AS USER.
 * Procedure / view / trigger do dbo sở hữu nên role chỉ cần EXECUTE / SELECT (ownership chaining).
 */
class DbSecurity
{
    /**
     * [role => [quyền => [đối tượng, ...]]], role sau kế thừa role trước. Quyền bắt đầu bằng DENY là cấm.
     */
    const MATRIX = [
        "guest" => [
            "SELECT" => ["users", "Roles"],
            "UPDATE (remember_token, updated_at)" => ["users"],
            "EXECUTE" => ["sp_user_register"],
            // DENY lan xuống mọi role con; procedure vẫn ghi được
            "DENY INSERT, UPDATE, DELETE" => [
                "StockMovements", "StockAdjustments", "AuditLogs",
                "ImportReceipts", "ImportReceiptDetails", "ExportReceipts", "ExportReceiptDetails",
            ],
        ],
        "staff" => [
            "UPDATE (password)" => ["users"],
            "SELECT" => [
                "Categories", "Suppliers", "Customers", "Products",
                "ImportReceipts", "ImportReceiptDetails", "ExportReceipts", "ExportReceiptDetails",
                "StockMovements", "StockAdjustments",
                "vw_product_list", "vw_import_receipts", "vw_export_receipts", "vw_monthly_import_export",
            ],
            "EXECUTE" => ["sp_import_save", "sp_export_save", "sp_receipt_delete_draft", "fn_export_shortage_count"],
        ],
        "manager" => [
            "INSERT, UPDATE, DELETE" => ["Categories", "Suppliers", "Customers"],
            "DELETE" => ["Products"],
            "EXECUTE" => [
                "sp_product_save", "tx_category_merge", "tx_import_approve", "tx_export_approve",
                "sp_receipt_cancel", "sp_report_import_export", "tx_stock_adjust", "fn_opening_stock",
            ],
        ],
        "admin" => [
            "SELECT" => ["vw_user_accounts", "AuditLogs"],
            "EXECUTE" => ["sp_user_save", "tx_user_remove"],
        ],
    ];

    /**
     * Các câu lệnh cấp quyền, chạy lại nhiều lần được.
     *
     * @return string[]
     */
    public static function statements() : array
    {
        $names = array_keys(self::MATRIX);
        $statements = [];

        foreach ($names as $name) {
            $statements[] = "IF DATABASE_PRINCIPAL_ID(N'r_qlkho_{$name}') IS NULL CREATE ROLE r_qlkho_{$name};";
        }
        foreach ($names as $name) {
            $statements[] = "IF DATABASE_PRINCIPAL_ID(N'qlkho_{$name}') IS NULL CREATE USER qlkho_{$name} WITHOUT LOGIN;";
        }
        foreach (self::memberships() as [$role, $member]) {
            $statements[] = "IF IS_ROLEMEMBER(N'{$role}', N'{$member}') = 0 ALTER ROLE {$role} ADD MEMBER {$member};";
        }

        foreach (self::MATRIX as $name => $privileges) {
            foreach ($privileges as $privilege => $objects) {
                $action = str_starts_with($privilege, "DENY ") ? $privilege : "GRANT {$privilege}";
                foreach ($objects as $object) {
                    $statements[] = "{$action} ON dbo.{$object} TO r_qlkho_{$name};";
                }
            }
        }

        return $statements;
    }

    /**
     * Chỉ cấp thêm, không thu hồi: bỏ một quyền khỏi MATRIX thì phải chạy drop() rồi apply().
     */
    public static function apply() : void
    {
        self::run(self::statements());
    }

    /**
     * Gỡ thành viên trước, rồi xóa user và role từ admin về guest.
     */
    public static function drop() : void
    {
        $names = array_reverse(array_keys(self::MATRIX));
        $statements = [];

        foreach (array_reverse(self::memberships()) as [$role, $member]) {
            $statements[] = "IF IS_ROLEMEMBER(N'{$role}', N'{$member}') = 1 ALTER ROLE {$role} DROP MEMBER {$member};";
        }
        foreach ($names as $name) {
            $statements[] = "DROP USER IF EXISTS qlkho_{$name};";
        }
        foreach ($names as $name) {
            $statements[] = "DROP ROLE IF EXISTS r_qlkho_{$name};";
        }

        self::run($statements);
    }

    /**
     * @return array<int, array{string, string}> [role, thành viên]: user vào role của mình, role sau vào role trước
     */
    private static function memberships() : array
    {
        $names = array_keys(self::MATRIX);
        $pairs = array_map(fn ($name) => ["r_qlkho_{$name}", "qlkho_{$name}"], $names);

        foreach (array_slice($names, 1) as $i => $name) {
            $pairs[] = ["r_qlkho_{$names[$i]}", "r_qlkho_{$name}"];
        }

        return $pairs;
    }

    private static function run(array $statements) : void
    {
        foreach ($statements as $sql) {
            DB::unprepared($sql);
        }
    }
}
