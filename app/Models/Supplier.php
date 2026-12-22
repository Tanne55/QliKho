<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use HasFactory;
    protected $table = "Suppliers";
    protected $primaryKey = "Id";

    const CREATED_AT = "CreatedAt";
    const UPDATED_AT = "UpdatedAt";

    protected $fillable = ["Code", "Name", "Phone", "Email", "Address"];

    public function importReceipts() : HasMany{
        return $this->hasMany(ImportReceipt::class, "FK_Supplier", "Id");
    }
}
