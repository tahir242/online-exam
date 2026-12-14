<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** Invigilator home: assigned examinations for today and the coming week. */
class InvigilatorController extends Controller
{
    public function index(Request $request): View
    {
        $base = MonitoringController::monitorable($request->user());

        return view('invigilator.dashboard', [
            'running' => (clone $base)->running()->with('centers:id,name')->withCount([
                'attempts as writing_count' => fn ($q) => $q->where('status', 'in_progress'),
                'attempts as flagged_count' => fn ($q) => $q->where('flagged', true),
                'registrations as registered_count' => fn ($q) => $q->where('status', 'approved'),
            ])->get(),
            'upcoming' => (clone $base)->upcoming()->with('centers:id,name')->orderBy('starts_at')->take(20)->get(),
        ]);
    }
}
