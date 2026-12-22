<?php

namespace App\Models\Views;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Chỉ đọc, trỏ vào view dbo.vw_user_accounts.
 */
class UserAccount extends Model
{
    protected $table = "vw_user_accounts";
    protected $primaryKey = "id";

    public $timestamps = false;

    protected $casts = [
        "FK_Role" => "integer",
        "IsActive" => "boolean",
        "ImportCount" => "integer",
        "ExportCount" => "integer",
        "created_at" => "datetime",
    ];

    public function save(array $options = [])
    {
        throw new LogicException("vw_user_accounts chỉ đọc");
    }

    public function delete()
    {
        throw new LogicException("vw_user_accounts chỉ đọc");
    }
}
