<?php

namespace App\Models\Views;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Chỉ đọc, trỏ vào view dbo.vw_product_list.
 */
class ProductListItem extends Model
{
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

    public function save(array $options = [])
    {
        throw new LogicException("vw_product_list chỉ đọc");
    }

    public function delete()
    {
        throw new LogicException("vw_product_list chỉ đọc");
    }
}
