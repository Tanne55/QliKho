<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('StockAdjustments', function (Blueprint $table) {
            $table->id("Id");
            $table->string("Code", 30)->unique();
            $table->unsignedBigInteger("FK_Product");
            $table->integer("OldQuantity");
            $table->integer("NewQuantity");
            $table->string("Reason", 255);
            $table->unsignedBigInteger("FK_CreatedBy");
            $table->timestamp("CreatedAt")->nullable()->useCurrent();
            $table->foreign("FK_Product")->references("Id")->on("Products")->noActionOnDelete();
            $table->foreign("FK_CreatedBy")->references("id")->on("users")->noActionOnDelete();
        });
    }

    public function down()
    {
        Schema::dropIfExists('StockAdjustments');
    }
};
