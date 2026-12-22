<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportReceiptDetail extends Model
{
    use HasFactory;
    protected $table = "ImportReceiptDetails";
    protected $primaryKey = "Id";

    public $timestamps = false;

    protected $fillable = ["FK_ImportReceipt", "FK_Product", "Quantity", "Price", "Amount"];

    protected $casts = [
        "Quantity" => "integer",
        "Price" => "float",
        "Amount" => "float",
    ];

    public function receipt() : BelongsTo{
        return $this->belongsTo(ImportReceipt::class, "FK_ImportReceipt", "Id");
    }

    public function product() : BelongsTo{
        return $this->belongsTo(Product::class, "FK_Product", "Id");
    }
}
