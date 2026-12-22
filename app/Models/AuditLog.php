<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory;
    protected $table = "AuditLogs";
    protected $primaryKey = "Id";

    const CREATED_AT = "CreatedAt";
    const UPDATED_AT = null;

    protected $fillable = ["FK_Actor", "Action", "TableName", "RecordId", "OldValue", "NewValue"];

    public function actor() : BelongsTo{
        return $this->belongsTo(User::class, "FK_Actor", "id");
    }
}
