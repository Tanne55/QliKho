<?php

namespace App\Models\Views;

use Illuminate\Database\Eloquent\Model;

/**
 * Chỉ đọc, trỏ vào view dbo.vw_import_receipts.
 */
class ImportReceiptListItem extends Model
{
    use ReadOnlyView;

    protected $table = "vw_import_receipts";
    protected $primaryKey = "Id";

    public $timestamps = false;

    protected $casts = [
        "ReceiptDate" => "date",
        "ApprovedAt" => "datetime",
        "CreatedAt" => "datetime",
        "TotalAmount" => "float",
        "FK_Supplier" => "integer",
        "FK_CreatedBy" => "integer",
        "FK_ApprovedBy" => "integer",
        "ItemCount" => "integer",
    ];
}
