<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory;
    protected $table = "Categories";
    protected $primaryKey = "Id";

    const CREATED_AT = "CreatedAt";
    const UPDATED_AT = "UpdatedAt";

    protected $fillable = ["Name", "Description"];

    public function products() : HasMany{
        return $this->hasMany(Product::class, "FK_Category", "Id");
    }
}
