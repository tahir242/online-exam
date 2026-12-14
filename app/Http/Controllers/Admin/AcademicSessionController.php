<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Academic sessions (years, terms or intakes). Exactly one may be marked as current. */
class AcademicSessionController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        return view('admin.academic.sessions', [
            'sessions' => AcademicSession::withCount(['enrollments', 'groups', 'exams'])->orderByDesc('starts_on')->orderByDesc('id')->get(),
            'editing' => $request->integer('edit') ? AcademicSession::findOrFail($request->integer('edit')) : new AcademicSession(['status' => 'planned']),
        ]);
    }

    private function validated(Request $request, ?AcademicSession $session): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('academic_sessions', 'name')->ignore($session?->id)],
            'code' => ['nullable', 'string', 'max:30'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'status' => ['required', Rule::in(array_keys(AcademicSession::STATUSES))],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $session = AcademicSession::create($this->validated($request, null));
        $this->audit->log('session.created', $session, [], $session->only(['name', 'status']));

        return redirect()->route('admin.sessions.index')->with('success', "Session {$session->name} created.");
    }

    public function update(Request $request, AcademicSession $session): RedirectResponse
    {
        $data = $this->validated($request, $session);
        $old = $session->only(array_keys($data));
        $session->update($data);
        [$o, $n] = AuditLogger::diff($old, $session->only(array_keys($data)));
        $this->audit->log('session.updated', $session, $o, $n);

        return redirect()->route('admin.sessions.index')->with('success', "Session {$session->name} saved.");
    }

    public function makeCurrent(AcademicSession $session): RedirectResponse
    {
        DB::transaction(function () use ($session) {
            AcademicSession::where('is_current', true)->update(['is_current' => false]);
            $session->forceFill(['is_current' => true, 'status' => $session->status === 'planned' ? 'active' : $session->status])->save();
        });
        $this->audit->log('session.made_current', $session);

        return back()->with('success', "{$session->name} is now the current session. New enrollments default to it.");
    }

    public function destroy(AcademicSession $session): RedirectResponse
    {
        if ($session->enrollments()->exists() || $session->exams()->exists() || $session->groups()->exists()) {
            return back()->with('error', 'This session has enrollments, groups or examinations. Close it instead.');
        }
        $session->delete();
        $this->audit->log('session.deleted', $session, $session->only('name'));

        return redirect()->route('admin.sessions.index')->with('success', 'Session deleted.');
    }
}
