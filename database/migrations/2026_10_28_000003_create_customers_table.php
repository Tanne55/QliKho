<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('Customers', function (Blueprint $table) {
            $table->id("Id");
            $table->string("Code", 20)->unique();
            $table->string("Name", 150);
            $table->string("Phone", 20)->nullable();
            $table->string("Email", 100)->nullable();
            $table->string("Address")->nullable();
            $table->timestamp("CreatedAt")->nullable();
            $table->timestamp("UpdatedAt")->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('Customers');
    }
};
