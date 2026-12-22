<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function product() : BelongsTo{
        return $this->belongsTo(Product::class, "FK_Product", "Id");
    }

    public function creator() : BelongsTo{
        return $this->belongsTo(User::class, "FK_CreatedBy", "id");
    }
}
