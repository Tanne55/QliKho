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
        Schema::create('StockMovements', function (Blueprint $table) {
            $table->id("Id");
            $table->unsignedBigInteger("FK_Product");
            $table->string("Type", 20);
            $table->string("RefType", 30);
            $table->unsignedBigInteger("RefId");
            $table->string("RefCode", 30);
            $table->integer("Quantity");
            $table->integer("BalanceAfter");
            $table->date("MovementDate");
            $table->timestamp("CreatedAt")->nullable();
            $table->index(["FK_Product", "MovementDate"]);
            $table->foreign("FK_Product")->references("Id")->on("Products")->noActionOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('StockMovements');
    }
};
