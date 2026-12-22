<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;
    protected $table = "Products";
    protected $primaryKey = "Id";

    const CREATED_AT = "CreatedAt";
    const UPDATED_AT = "UpdatedAt";

    protected $fillable = ["Code", "Name", "Unit", "ImportPrice", "SalePrice", "Quantity", "MinStock", "Description", "FK_Category"];

    protected $casts = [
        "ImportPrice" => "float",
        "SalePrice" => "float",
        "Quantity" => "integer",
        "MinStock" => "integer",
    ];

    public function category() : BelongsTo{
        return $this->belongsTo(Category::class, "FK_Category", "Id");
    }

    public function movements() : HasMany{
        return $this->hasMany(StockMovement::class, "FK_Product", "Id");
    }

    public function isLowStock() : bool{
        // Cùng quy tắc với fn_stock_status (StockStatus <> 'ok'): hết hàng hoặc dưới tồn tối thiểu
        return $this->Quantity <= 0 || $this->Quantity < $this->MinStock;
    }
}
