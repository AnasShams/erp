<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = AuditLog::with('user')
            ->when($request->type, fn ($q, $t) => $q->where('auditable_type', $t))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $types = AuditLog::select('auditable_type')->distinct()->orderBy('auditable_type')->pluck('auditable_type');

        return view('admin.audit', compact('logs', 'types'));
    }
}
