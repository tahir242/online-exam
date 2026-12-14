<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\StudentEnrollment;
use App\Models\StudentGroup;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Groups, batches or sections of students within a course and session. */
class StudentGroupController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $current = AcademicSession::current();

        return view('admin.academic.groups', [
            'groups' => StudentGroup::with(['course:id,code,name', 'academicSession:id,name'])
                ->withCount(['enrollments' => fn ($q) => $q->where('status', StudentEnrollment::STATUS_ACTIVE)])
                ->when($request->integer('course'), fn ($q, $c) => $q->where('course_id', $c))
                ->when($request->integer('session'), fn ($q, $s) => $q->where('academic_session_id', $s))
                ->orderBy('name')->paginate(40)->withQueryString(),
            'editing' => $request->integer('edit') ? StudentGroup::findOrFail($request->integer('edit'))
                : new StudentGroup(['is_active' => true, 'course_id' => $request->integer('course') ?: null, 'academic_session_id' => $current?->id]),
            'courses' => Course::where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()]),
            'sessions' => AcademicSession::orderByDesc('starts_on')->pluck('name', 'id'),
        ]);
    }

    private function validated(Request $request, ?StudentGroup $group): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:30'],
            'course_id' => ['nullable', 'integer', Rule::exists('courses', 'id')->whereNull('deleted_at')],
            'academic_session_id' => ['nullable', 'integer', 'exists:academic_sessions,id'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $exists = StudentGroup::where('name', $data['name'])->where('course_id', $data['course_id'] ?? null)
            ->where('academic_session_id', $data['academic_session_id'] ?? null)->whereKeyNot($group?->id)->exists();
        if ($exists) {
            back()->withErrors(['name' => 'A group with this name already exists for this course and session.'])->withInput()->throwResponse();
        }

        return $data + ['is_active' => $request->boolean('is_active')];
    }

    public function store(Request $request): RedirectResponse
    {
        $group = StudentGroup::create($this->validated($request, null));
        $this->audit->log('group.created', $group, [], $group->only(['name', 'course_id', 'academic_session_id']));

        return redirect()->route('admin.groups.index', array_filter(['course' => $group->course_id]))->with('success', "Group {$group->name} created.");
    }

    public function update(Request $request, StudentGroup $group): RedirectResponse
    {
        $data = $this->validated($request, $group);
        $old = $group->only(array_keys($data));
        $group->update($data);
        [$o, $n] = AuditLogger::diff($old, $group->only(array_keys($data)));
        $this->audit->log('group.updated', $group, $o, $n);

        return redirect()->route('admin.groups.index', array_filter(['course' => $group->course_id]))->with('success', "Group {$group->name} saved.");
    }

    public function destroy(StudentGroup $group): RedirectResponse
    {
        if ($group->enrollments()->exists()) {
            return back()->with('error', 'Students are enrolled in this group. Move them or deactivate the group instead.');
        }
        $group->delete();
        $this->audit->log('group.deleted', $group, $group->only('name'));

        return back()->with('success', 'Group deleted.');
    }
}
