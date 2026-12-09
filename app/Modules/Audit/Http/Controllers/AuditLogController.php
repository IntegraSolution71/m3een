<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The academy's audit log (permission audit.view). Row-level security
 * already limits the rows to this academy; there is no tenant filter here
 * to forget.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('audit.view');

        return Inertia::render('audit-log/index', [
            'entries' => $this->entries($request),
            'filters' => $request->only(['action']),
        ]);
    }

    public function api(Request $request): JsonResponse
    {
        $this->authorize('audit.view');

        return response()->json($this->entries($request));
    }

    /** @return LengthAwarePaginator<int, AuditLog> */
    private function entries(Request $request): LengthAwarePaginator
    {
        $request->validate(['action' => ['nullable', 'string', 'max:64']]);

        return AuditLog::query()
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_user_id')
            ->when($request->filled('action'), fn ($q) => $q->where('audit_logs.action', 'like', $request->string('action').'%'))
            ->orderByDesc('audit_logs.created_at')
            ->select([
                'audit_logs.id', 'audit_logs.action', 'audit_logs.entity_type', 'audit_logs.entity_id',
                'audit_logs.before', 'audit_logs.after', 'audit_logs.ip', 'audit_logs.created_at',
                'users.name as actor_name',
            ])
            ->paginate(25)
            ->withQueryString();
    }
}
