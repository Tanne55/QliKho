<?php

namespace App\Console\Commands;

use App\Database\SqlObjectLoader;
use Illuminate\Console\Command;

class DbObjectsCommand extends Command
{
    protected $signature = "db:objects";

    protected $description = "Nạp lại view / function / procedure / trigger trong database/sql và cấp lại quyền";

    public function handle() : int
    {
        $names = (new SqlObjectLoader)->load(database_path("sql"));

        foreach ($names as $name) {
            $this->line($name);
        }
        $this->info("Đã nạp " . count($names) . " đối tượng.");

        $security = "App\\Database\\DbSecurity";
        if (class_exists($security)) {
            $security::apply();
            $this->info("Đã cấp quyền.");
        }

        return self::SUCCESS;
    }
}
