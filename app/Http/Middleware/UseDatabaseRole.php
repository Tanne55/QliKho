<?php

namespace App\Http\Middleware;

use App\Models\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Chạy mọi truy vấn của request dưới database user của vai trò đang đăng nhập (xem DbSecurity),
 * và ghi id người dùng vào SESSION_CONTEXT cho trg_users_audit.
 */
class UseDatabaseRole
{
    const GUEST = "qlkho_guest";

    // Whitelist: chỉ các hằng này được ghép vào EXECUTE AS
    const DB_USERS = [
        Role::ADMIN => "qlkho_admin",
        Role::MANAGER => "qlkho_manager",
        Role::STAFF => "qlkho_staff",
    ];

    public function handle(Request $request, Closure $next)
    {
        if (!config("qlkho.db_role_switch")) {
            $this->setAppUser(Auth::id());
            return $next($request);
        }

        // Chưa biết là ai: đọc tài khoản và vai trò với quyền thấp nhất
        $this->executeAs(self::GUEST);
        try {
            $user = Auth::user();
            $this->setAppUser($user?->id);
            $dbUser = $user ? (self::DB_USERS[$user->role?->Code] ?? null) : self::GUEST;
        } finally {
            $this->revert();
        }

        if ($dbUser === null) {
            Auth::logout();
            return redirect()->route("login")->with("error", "Tài khoản chưa được phân quyền");
        }

        $this->executeAs($dbUser);
        try {
            return $next($request);
        } finally {
            $this->revert();
        }
    }

    private function setAppUser(?int $id) : void
    {
        // Qua biến BIGINT: truyền thẳng tham số NULL thì procedure báo lỗi kiểu dữ liệu
        DB::statement("DECLARE @id BIGINT = ?; EXEC sp_set_session_context N'app_user_id', @id;", [$id]);
    }

    /**
     * Không tham số hóa được: EXECUTE AS trong câu lệnh có tham số hết hiệu lực khi câu lệnh đó kết thúc.
     */
    private function executeAs(string $dbUser) : void
    {
        DB::unprepared("EXECUTE AS USER = N'{$dbUser}'");
    }

    /**
     * Không trả lại được dbo thì bỏ kết nối; không ném lỗi để khỏi che lỗi gốc của request.
     */
    private function revert() : void
    {
        try {
            DB::unprepared("REVERT");
        } catch (Throwable $e) {
            DB::disconnect();
            report($e);
        }
    }
}
