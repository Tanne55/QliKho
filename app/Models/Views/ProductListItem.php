<?php

namespace App\Models\Views;

use Illuminate\Database\Eloquent\Model;

/**
 * Chỉ đọc, trỏ vào view dbo.vw_product_list.
 */
class ProductListItem extends Model
{
    use ReadOnlyView;

    protected $table = "vw_product_list";
    protected $primaryKey = "Id";

    public $timestamps = false;

    protected $casts = [
        "ImportPrice" => "float",
        "SalePrice" => "float",
        "Quantity" => "integer",
        "MinStock" => "integer",
        "FK_Category" => "integer",
        "StockValue" => "float",
    ];

    public function isLowStock() : bool
    {
        return $this->StockStatus !== "ok";
    }
}
