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
        Schema::create('ExportReceipts', function (Blueprint $table) {
            $table->id("Id");
            $table->string("Code", 30)->unique();
            $table->unsignedBigInteger("FK_Customer");
            $table->unsignedBigInteger("FK_CreatedBy");
            $table->unsignedBigInteger("FK_ApprovedBy")->nullable();
            $table->string("Status", 20)->default("draft")->index();
            $table->date("ReceiptDate");
            $table->timestamp("ApprovedAt")->nullable();
            $table->decimal("TotalAmount", 15, 2)->default(0);
            $table->string("Note")->nullable();
            $table->timestamp("CreatedAt")->nullable();
            $table->timestamp("UpdatedAt")->nullable();
            $table->foreign("FK_Customer")->references("Id")->on("Customers")->noActionOnDelete();
            $table->foreign("FK_CreatedBy")->references("id")->on("users")->noActionOnDelete();
            $table->foreign("FK_ApprovedBy")->references("id")->on("users")->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('ExportReceipts');
    }
};
