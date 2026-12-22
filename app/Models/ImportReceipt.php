<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportReceipt extends Model
{
    use HasFactory;
    protected $table = "ImportReceipts";
    protected $primaryKey = "Id";

    const CREATED_AT = "CreatedAt";
    const UPDATED_AT = "UpdatedAt";

    protected $fillable = ["Code", "FK_Supplier", "FK_CreatedBy", "FK_ApprovedBy", "Status", "ReceiptDate", "ApprovedAt", "TotalAmount", "Note"];

    protected $casts = [
        "ReceiptDate" => "date:Y-m-d",
        "ApprovedAt" => "datetime:Y-m-d H:i",
        "TotalAmount" => "float",
    ];

    public function supplier() : BelongsTo{
        return $this->belongsTo(Supplier::class, "FK_Supplier", "Id");
    }

    public function creator() : BelongsTo{
        return $this->belongsTo(User::class, "FK_CreatedBy", "id");
    }

    public function approver() : BelongsTo{
        return $this->belongsTo(User::class, "FK_ApprovedBy", "id");
    }

    public function details() : HasMany{
        return $this->hasMany(ImportReceiptDetail::class, "FK_ImportReceipt", "Id");
    }
}
