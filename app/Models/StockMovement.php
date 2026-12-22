<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory;
    protected $table = "StockMovements";
    protected $primaryKey = "Id";

    const CREATED_AT = "CreatedAt";
    const UPDATED_AT = null;

    const IMPORT = "import";
    const EXPORT = "export";
    const ADJUST = "adjust";

    protected $fillable = ["FK_Product", "Type", "RefType", "RefId", "RefCode", "Quantity", "BalanceAfter", "MovementDate"];

    protected $casts = [
        "Quantity" => "integer",
        "BalanceAfter" => "integer",
        "MovementDate" => "date:Y-m-d",
    ];

    public function product() : BelongsTo{
        return $this->belongsTo(Product::class, "FK_Product", "Id");
    }
}
