<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use HasFactory;
    protected $table = "Roles";
    protected $primaryKey = "Id";

    const CREATED_AT = "CreatedAt";
    const UPDATED_AT = "UpdatedAt";

    const ADMIN = "admin";
    const MANAGER = "manager";
    const STAFF = "staff";

    protected $fillable = ["Code", "Name"];

    public function users() : HasMany{
        return $this->hasMany(User::class, "FK_Role", "Id");
    }
}
