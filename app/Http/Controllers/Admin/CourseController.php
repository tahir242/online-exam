<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\StudentEnrollment;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Courses and programs: the academic catalogue. Students join them through enrollments. */
class CourseController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $editing = $request->integer('edit') ? Course::findOrFail($request->integer('edit')) : new Course(['is_active' => true, 'course_type' => 'course']);

        return view('admin.academic.courses', [
            'courses' => Course::with('program:id,code,name')
                ->withCount(['enrollments as active_enrollments_count' => fn ($q) => $q->where('status', StudentEnrollment::STATUS_ACTIVE), 'groups', 'papers', 'exams'])
                ->when($request->string('q')->trim()->value(), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('code', 'like', "{$t}%")))
                ->when($request->input('type'), fn ($q, $t) => $q->where('course_type', $t))
                ->when($request->input('status') === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->when($request->input('status') !== 'all', fn ($w) => $w->where('is_active', true)))
                ->orderBy('code')->paginate(30)->withQueryString(),
            'programs' => Course::where('course_type', 'program')->whereKeyNot($editing->id)->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()]),
            'editing' => $editing,
        ]);
    }

    public function show(Course $course): View
    {
        $course->load(['program', 'children' => fn ($q) => $q->orderBy('code')]);
        $current = AcademicSession::current();

        return view('admin.academic.course', [
            'course' => $course,
            'current' => $current,
            'bySession' => StudentEnrollment::where('course_id', $course->id)
                ->selectRaw('academic_session_id, status, COUNT(*) n')->groupBy('academic_session_id', 'status')->get()
                ->groupBy('academic_session_id'),
            'sessions' => AcademicSession::orderByDesc('starts_on')->get()->keyBy('id'),
            'groups' => $course->groups()->with('academicSession')->withCount(['enrollments' => fn ($q) => $q->where('status', StudentEnrollment::STATUS_ACTIVE)])->orderBy('name')->get(),
            'papers' => $course->papers()->withCount('questions')->orderByDesc('updated_at')->limit(10)->get(),
            'exams' => $course->exams()->latest('starts_at')->limit(10)->get(),
        ]);
    }

    private function validated(Request $request, ?Course $course): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        return $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('courses', 'code')->ignore($course?->id)],
            'name' => ['required', 'string', 'max:150'],
            'course_type' => ['required', Rule::in(array_keys(Course::TYPES))],
            'parent_id' => ['nullable', 'integer', Rule::exists('courses', 'id')->where('course_type', 'program')->whereNull('deleted_at'), Rule::notIn([$course?->id])],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ], ['code.regex' => 'Use capital letters, numbers, dot, dash or underscore.']);
    }

    public function store(Request $request): RedirectResponse
    {
        $course = Course::create($this->validated($request, null) + ['is_active' => $request->boolean('is_active')]);
        $this->audit->log('course.created', $course, [], $course->only(['code', 'name', 'course_type']));

        return redirect()->route('admin.courses.index')->with('success', "{$course->code} created.");
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $data = $this->validated($request, $course);
        $data['is_active'] = $request->boolean('is_active');
        $old = $course->only(array_keys($data));
        $course->update($data);
        [$o, $n] = AuditLogger::diff($old, $course->only(array_keys($data)));
        $this->audit->log('course.updated', $course, $o, $n);

        return redirect()->route('admin.courses.index')->with('success', "{$course->code} saved.");
    }

    public function destroy(Course $course): RedirectResponse
    {
        if ($course->enrollments()->exists() || $course->exams()->exists() || $course->papers()->exists() || $course->children()->exists()) {
            return back()->with('error', 'This course has enrollments, papers, examinations or sub-courses. Deactivate it instead, so history is kept.');
        }
        $course->groups()->delete();
        $course->delete();
        $this->audit->log('course.deleted', $course, $course->only(['code', 'name']));

        return redirect()->route('admin.courses.index')->with('success', 'Course deleted.');
    }
}
