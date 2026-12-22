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
        Schema::create('ImportReceiptDetails', function (Blueprint $table) {
            $table->id("Id");
            $table->unsignedBigInteger("FK_ImportReceipt");
            $table->unsignedBigInteger("FK_Product");
            $table->unsignedInteger("Quantity");
            $table->decimal("Price", 15, 2)->default(0);
            $table->decimal("Amount", 15, 2)->default(0);
            $table->foreign("FK_ImportReceipt")->references("Id")->on("ImportReceipts")->cascadeOnDelete();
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
        Schema::dropIfExists('ImportReceiptDetails');
    }
};
