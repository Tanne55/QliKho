<?php

use App\Database\SqlObjectLoader;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up()
    {
        (new SqlObjectLoader)->load(database_path('sql'));
    }

    public function down()
    {
        (new SqlObjectLoader)->dropAll(database_path('sql'));
    }
};
