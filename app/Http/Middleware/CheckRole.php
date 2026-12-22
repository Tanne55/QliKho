<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckRole
{
    /**
     * Dùng: ->middleware('role:admin,manager'). Không đủ quyền thì hiện trang errors/403.
     */
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();

        if (!$user || !$user->hasRole(...$roles)) {
            abort(403, 'Bạn không có quyền thực hiện chức năng này');
        }

        return $next($request);
    }
}
