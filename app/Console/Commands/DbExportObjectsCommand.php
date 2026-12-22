<?php

namespace App\Console\Commands;

use App\Database\DbSecurity;
use App\Database\SqlObjectLoader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class DbExportObjectsCommand extends Command
{
    protected $signature = "db:export-objects {path : file .sql sẽ ghi}";

    protected $description = "Gộp mọi đối tượng trong database/sql và lệnh phân quyền thành một file chạy được trong SSMS";

    public function handle() : int
    {
        $files = SqlObjectLoader::orderedFiles(database_path("sql"));
        $batches = ["SET ANSI_NULLS ON;\nSET QUOTED_IDENTIFIER ON;"];

        foreach ($files as $path) {
            $folder = basename(dirname($path));
            $owner = $folder === "shared" ? "Dùng chung" : strtoupper($folder);
            // Mỗi file có BOM riêng, chỉ giữ BOM ở đầu file xuất
            $sql = preg_replace('/^\xEF\xBB\xBF/', "", File::get($path));

            $batches[] = "-- {$owner}: " . basename($path, ".sql") . "\n" . trim($sql);
        }

        $batches[] = "-- Phân quyền\n" . implode("\n", DbSecurity::statements());

        $content = implode("\nGO\n\n", $batches) . "\nGO\n";
        // SSMS hỏi lại khi file lẫn hai kiểu xuống dòng
        $content = preg_replace('/\r?\n/', "\r\n", $content);

        // BOM để SSMS / sqlcmd đọc đúng chữ tiếng Việt
        File::put($this->argument("path"), "\xEF\xBB\xBF" . $content);

        $this->info("Đã ghi " . count($files) . " đối tượng vào " . $this->argument("path"));

        return self::SUCCESS;
    }
}
