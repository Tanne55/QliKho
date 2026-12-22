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
        Schema::create('Products', function (Blueprint $table) {
            $table->id("Id");
            $table->string("Code", 30)->unique();
            $table->string("Name", 200);
            $table->string("Unit", 30);
            $table->decimal("ImportPrice", 15, 2)->default(0);
            $table->decimal("SalePrice", 15, 2)->default(0);
            $table->integer("Quantity")->default(0);
            $table->unsignedInteger("MinStock")->default(0);
            $table->text("Description")->nullable();
            $table->unsignedBigInteger("FK_Category");
            $table->timestamp("CreatedAt")->nullable();
            $table->timestamp("UpdatedAt")->nullable();
            $table->foreign("FK_Category")->references("Id")->on("Categories")->noActionOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('Products');
    }
};
