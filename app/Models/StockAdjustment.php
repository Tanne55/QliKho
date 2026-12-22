<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockAdjustment extends Model
{
    use HasFactory;
    protected $table = "StockAdjustments";
    protected $primaryKey = "Id";

    const CREATED_AT = "CreatedAt";
    const UPDATED_AT = null;

    protected $fillable = ["Code", "FK_Product", "OldQuantity", "NewQuantity", "Reason", "FK_CreatedBy"];

    protected $casts = [
        "OldQuantity" => "integer",
        "NewQuantity" => "integer",
    ];
}
