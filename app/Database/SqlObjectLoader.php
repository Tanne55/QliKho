<?php

namespace App\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Nạp các file database/sql/**.sql (mỗi file một đối tượng, một batch CREATE OR ALTER).
 * Thứ tự nạp: function → view → procedure → trigger.
 */
class SqlObjectLoader
{
    const PREFIXES = [
        "fn_" => "FUNCTION",
        "vw_" => "VIEW",
        "sp_" => "PROCEDURE",
        "tx_" => "PROCEDURE",
        "trg_" => "TRIGGER",
    ];

    const ORDER = ["FUNCTION", "VIEW", "PROCEDURE", "TRIGGER"];

    public function __construct(private ?string $connection = null)
    {
    }

    public static function typeOf(string $name) : string
    {
        foreach (self::PREFIXES as $prefix => $type) {
            if (str_starts_with($name, $prefix)) {
                return $type;
            }
        }

        throw new InvalidArgumentException("Không xác định được loại đối tượng CSDL: {$name}");
    }

    /**
     * @return string[] tên đối tượng đã nạp, theo thứ tự
     */
    public function load(string $dir) : array
    {
        $files = self::orderedFiles($dir);

        foreach ($files as $path) {
            // Bỏ BOM, nếu không SQL Server báo lỗi cú pháp
            $sql = preg_replace('/^\xEF\xBB\xBF/', "", File::get($path));
            DB::connection($this->connection)->unprepared($sql);
        }

        return array_map(fn ($path) => basename($path, ".sql"), $files);
    }

    public function dropAll(string $dir) : void
    {
        foreach (array_reverse(self::orderedFiles($dir)) as $path) {
            $name = basename($path, ".sql");
            DB::connection($this->connection)->unprepared("DROP " . self::typeOf($name) . " IF EXISTS dbo.{$name}");
        }
    }

    /**
     * @return string[] đường dẫn các file .sql, đã sắp theo loại rồi theo tên
     */
    public static function orderedFiles(string $dir) : array
    {
        $files = [];
        foreach (File::allFiles($dir) as $file) {
            if ($file->getExtension() === "sql") {
                $files[$file->getBasename(".sql")] = $file->getPathname();
            }
        }

        $rank = fn (string $name) => [array_search(self::typeOf($name), self::ORDER), $name];
        uksort($files, fn ($a, $b) => $rank($a) <=> $rank($b));

        return array_values($files);
    }
}
