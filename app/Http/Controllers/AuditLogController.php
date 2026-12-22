<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;

class AuditLogController extends Controller
{
    public function index()
    {
        return view('audit-logs.index', [
            'logs' => AuditLog::with('actor')->orderByDesc('CreatedAt')->orderByDesc('Id')->paginate(20),
        ]);
    }
}
