<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamCenter;
use App\Models\ExamRoom;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Examination centres, their rooms (capacity, computer seats) and assigned invigilation staff. */
class ExamCenterController extends Controller
{
    public const STAFF_ROLES = ['invigilator' => 'Invigilator', 'supervisor' => 'Centre supervisor', 'technician' => 'Technician'];

    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        return view('admin.centers.index', [
            'centers' => ExamCenter::withCount(['rooms', 'staff'])
                ->withSum('rooms', 'capacity')->withSum('rooms', 'computer_seats')
                ->withCount(['exams as upcoming_exams_count' => fn ($q) => $q->where('exams.status', 'scheduled')->where('exams.ends_at', '>', now())])
                ->when($request->string('q')->trim()->value(), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('code', 'like', "{$t}%")->orWhere('city', 'like', "{$t}%")))
                ->when($request->input('status') !== 'all', fn ($q) => $q->where('is_active', $request->input('status') !== 'inactive'))
                ->orderBy('name')->get(),
        ]);
    }

    public function show(ExamCenter $center): View
    {
        $center->load(['rooms' => fn ($q) => $q->withCount('registrations'), 'staff' => fn ($q) => $q->orderBy('name')]);

        return view('admin.centers.show', [
            'center' => $center,
            'exams' => $center->exams()->with('course:id,code')->withCount(['registrations' => fn ($q) => $q->where('exam_center_id', $center->id)])
                ->where('ends_at', '>', now()->subDays(30))->orderBy('starts_at')->limit(20)->get(),
            'candidates' => User::where('is_active', true)->where('user_type', User::TYPE_STAFF)
                ->whereNotIn('id', $center->staff->pluck('id'))->orderBy('name')->get(['id', 'name', 'username'])
                ->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->username.')']),
        ]);
    }

    private function validated(Request $request, ?ExamCenter $center): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('exam_centers', 'code')->ignore($center?->id)],
            'name' => ['required', 'string', 'max:150', Rule::unique('exam_centers', 'name')->ignore($center?->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['code.regex' => 'Use capital letters, numbers, dot, dash or underscore.']);

        return $data + ['is_active' => $request->boolean('is_active')];
    }

    public function store(Request $request): RedirectResponse
    {
        $center = ExamCenter::create($this->validated($request, null));
        $this->audit->log('center.created', $center, [], $center->only(['code', 'name']));

        return redirect()->route('admin.centers.show', $center)->with('success', 'Centre created. Now add its rooms.');
    }

    public function update(Request $request, ExamCenter $center): RedirectResponse
    {
        $data = $this->validated($request, $center);
        $old = $center->only(array_keys($data));
        $center->update($data);
        [$o, $n] = AuditLogger::diff($old, $center->only(array_keys($data)));
        $this->audit->log('center.updated', $center, $o, $n);

        return redirect()->route('admin.centers.show', $center)->with('success', 'Centre saved.');
    }

    public function destroy(ExamCenter $center): RedirectResponse
    {
        if ($center->exams()->exists() || $center->registrations()->exists()) {
            return back()->with('error', 'Examinations use this centre. Deactivate it instead, so history is kept.');
        }
        $center->delete();
        $this->audit->log('center.deleted', $center, $center->only(['code', 'name']));

        return redirect()->route('admin.centers.index')->with('success', 'Centre deleted.');
    }

    // ------------------------------------------------------------------ rooms

    private function roomData(Request $request, ExamCenter $center, ?ExamRoom $room): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('exam_rooms', 'name')->where('exam_center_id', $center->id)->ignore($room?->id)],
            'code' => ['nullable', 'string', 'max:30'],
            'capacity' => ['required', 'integer', 'min:0', 'max:100000'],
            'computer_seats' => ['required', 'integer', 'min:0', 'lte:capacity'],
        ], ['computer_seats.lte' => 'Computer seats cannot exceed the room capacity.']);

        return $data + ['is_active' => $request->boolean('is_active', true)];
    }

    public function storeRoom(Request $request, ExamCenter $center): RedirectResponse
    {
        $room = $center->rooms()->create($this->roomData($request, $center, null));
        $this->audit->log('room.created', $room, [], ['center' => $center->code] + $room->only(['name', 'capacity', 'computer_seats']));

        return back()->with('success', "Room {$room->name} added.");
    }

    public function updateRoom(Request $request, ExamRoom $room): RedirectResponse
    {
        $data = $this->roomData($request, $room->center, $room);
        $old = $room->only(array_keys($data));
        $room->update($data);
        [$o, $n] = AuditLogger::diff($old, $room->only(array_keys($data)));
        $this->audit->log('room.updated', $room, $o, $n);

        return back()->with('success', "Room {$room->name} saved.");
    }

    public function destroyRoom(ExamRoom $room): RedirectResponse
    {
        if ($room->registrations()->exists() || DB::table('exam_staff')->where('exam_room_id', $room->id)->exists()) {
            return back()->with('error', 'Candidates or staff are assigned to this room. Deactivate it instead.');
        }
        $room->delete();
        $this->audit->log('room.deleted', $room, $room->only(['name']));

        return back()->with('success', 'Room deleted.');
    }

    // ------------------------------------------------------------------ staff

    public function attachStaff(Request $request, ExamCenter $center): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('user_type', User::TYPE_STAFF)->whereNull('deleted_at')],
            'role' => ['required', Rule::in(array_keys(self::STAFF_ROLES))],
        ]);
        $center->staff()->syncWithoutDetaching([$data['user_id'] => ['role' => $data['role']]]);
        $user = User::find($data['user_id']);
        if ($data['role'] === 'invigilator' && ! $user->hasRole(User::ROLE_INVIGILATOR) && $user->roles->isEmpty()) {
            $user->assignRole(User::ROLE_INVIGILATOR);
        }
        $this->audit->log('center.staff_added', $center, [], ['user' => $user->username, 'role' => $data['role']]);

        return back()->with('success', "{$user->name} assigned to {$center->name}.");
    }

    public function detachStaff(ExamCenter $center, User $user): RedirectResponse
    {
        $center->staff()->detach($user->id);
        $this->audit->log('center.staff_removed', $center, ['user' => $user->username], []);

        return back()->with('success', "{$user->name} removed from {$center->name}.");
    }

    // ------------------------------------------------------------------ overviews

    public function rooms(Request $request): View
    {
        return view('admin.centers.rooms', [
            'rooms' => ExamRoom::with('center:id,code,name,is_active')->withCount('registrations')
                ->when($request->integer('center'), fn ($q, $c) => $q->where('exam_center_id', $c))
                ->orderBy(ExamCenter::select('name')->whereColumn('exam_centers.id', 'exam_rooms.exam_center_id'))->orderBy('name')->get(),
            'centers' => ExamCenter::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function invigilators(Request $request): View
    {
        return view('admin.centers.invigilators', [
            'staff' => User::where('user_type', User::TYPE_STAFF)
                ->where(fn ($q) => $q->role(User::ROLE_INVIGILATOR)->orWhereHas('centers'))
                ->with(['centers:id,code,name'])
                ->withCount(['examDuties as upcoming_duties_count' => fn ($q) => $q->where('exam_staff.role', 'invigilator')->where('exams.status', 'scheduled')->where('exams.ends_at', '>', now())])
                ->search($request->input('q'))
                ->orderBy('name')->paginate(50)->withQueryString(),
            'upcomingExams' => Exam::scheduled()->where('ends_at', '>', now())->count(),
        ]);
    }
}
