<?php

use App\Database\DbSecurity;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up()
    {
        DbSecurity::apply();
    }

    public function down()
    {
        DbSecurity::drop();
    }
};
