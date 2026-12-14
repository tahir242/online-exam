<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $logs = AuditLog::with('user:id,name,username')
            ->when($request->input('event'), fn ($q, $e) => $q->where('event', 'like', $e.'%'))
            ->when($request->input('user'), fn ($q, $u) => $q->whereIn('user_id', User::where('username', $u)->orWhere('name', 'like', "%$u%")->pluck('id')))
            ->when($request->input('from'), fn ($q, $d) => $q->where('created_at', '>=', Format::parseLocal($d.' 00:00')))
            ->when($request->input('to'), fn ($q, $d) => $q->where('created_at', '<=', Format::parseLocal($d.' 23:59:59')))
            ->latest('id')->paginate(50)->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'events' => AuditLog::query()->selectRaw("SUBSTRING_INDEX(event, '.', 1) as prefix")->distinct()->orderBy('prefix')->pluck('prefix'),
        ]);
    }
}
