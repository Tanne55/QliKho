<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory;
    protected $table = "Customers";
    protected $primaryKey = "Id";

    const CREATED_AT = "CreatedAt";
    const UPDATED_AT = "UpdatedAt";

    protected $fillable = ["Code", "Name", "Phone", "Email", "Address"];

    public function exportReceipts() : HasMany{
        return $this->hasMany(ExportReceipt::class, "FK_Customer", "Id");
    }
}
