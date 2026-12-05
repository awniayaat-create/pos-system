<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $logs = ActivityLog::query()
            ->with(['user:id,name', 'approver:id,name'])
            ->when($request->string('action')->toString(), fn ($q, $a) => $q->where('action', 'like', "{$a}%"))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('Admin/ActivityLog', ['logs' => $logs, 'filters' => $request->only('action')]);
    }
}
