<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Database\LostConnectionException;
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
        $switch = config("qlkho.db_role_switch");

        // Chưa biết là ai: đọc tài khoản và vai trò với quyền thấp nhất
        [$userId, $active, $dbUser] = $switch ? $this->runAs(self::GUEST, fn () => $this->account()) : $this->account();

        if (!$active) {
            return $this->forceLogout($request, "Tài khoản đã bị khóa, vui lòng liên hệ quản trị viên");
        }

        if (!$switch) {
            $this->setAppUser($userId);
            return $next($request);
        }

        if ($dbUser === null) {
            return $this->forceLogout($request, "Tài khoản chưa được phân quyền");
        }

        return $this->runAs($dbUser, function () use ($request, $next, $userId) {
            // Đặt ở đây, không đặt ở bước đọc tài khoản: SESSION_CONTEXT mất nếu kết nối phải mở lại giữa hai bước
            $this->setAppUser($userId);
            return $next($request);
        });
    }

    /**
     * @return array{?int, bool, ?string} [id người dùng, còn hoạt động, database user (null = không có vai trò hợp lệ)]
     */
    private function account() : array
    {
        $user = Auth::user();

        if (!$user) {
            return [null, true, self::GUEST];
        }

        // Đọc lại từ CSDL: user trong guard có thể được nạp trước khi tài khoản bị khóa
        $active = (bool) User::whereKey($user->id)->value("IsActive");

        return [$user->id, $active, self::DB_USERS[$user->role?->Code] ?? null];
    }

    /**
     * Lối ra chung cho tài khoản bị khóa hoặc không còn vai trò.
     */
    private function forceLogout(Request $request, string $message)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route("login")->with("error", $message);
    }

    /**
     * Chạy $callback dưới database user rồi trả lại dbo.
     */
    private function runAs(string $dbUser, Closure $callback)
    {
        $this->executeAs($dbUser);

        // Kết nối mở lại sẽ là dbo: mất kết nối giữa chừng thì báo lỗi, không để Laravel tự nối lại rồi chạy tiếp
        DB::connection()->setReconnector(function () {
            throw new LostConnectionException("Mất kết nối CSDL khi đang chạy dưới database user theo vai trò");
        });

        try {
            return $callback();
        } finally {
            // Như DatabaseManager; trả lại trước REVERT để REVERT và request sau nối lại được
            DB::connection()->setReconnector(fn ($connection) => DB::reconnect($connection->getNameWithReadWriteType()));
            $this->revert();
        }
    }

    private function setAppUser(?int $id) : void
    {
        // Qua biến BIGINT: truyền thẳng tham số NULL thì procedure báo lỗi kiểu dữ liệu
        DB::statement("DECLARE @id BIGINT = ?; EXEC sp_set_session_context N'app_user_id', @id;", [$id]);
    }

    /**
     * Ghép chuỗi được vì tên chỉ lấy từ GUEST và DB_USERS. Không đặt trong EXEC('...'): EXECUTE AS ở đó
     * hết hiệu lực ngay khi chuỗi chạy xong.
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
