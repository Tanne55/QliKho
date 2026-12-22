<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('AuditLogs', function (Blueprint $table) {
            $table->id("Id");
            // Không khai khóa ngoại: xóa tài khoản thì nhật ký vẫn giữ mã người thực hiện
            $table->unsignedBigInteger("FK_Actor")->nullable()->index();
            $table->string("Action", 30);
            $table->string("TableName", 50);
            $table->unsignedBigInteger("RecordId");
            $table->text("OldValue")->nullable();
            $table->text("NewValue")->nullable();
            $table->dateTime("CreatedAt")->useCurrent();
        });
    }

    public function down()
    {
        Schema::dropIfExists('AuditLogs');
    }
};
