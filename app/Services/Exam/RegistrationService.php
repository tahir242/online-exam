<?php

namespace App\Services\Exam;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamRegistration;
use App\Models\ExamRoom;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Examination registrations: which student may sit which examination, and where (centre, room, seat).
 * A registration is linked to the student's enrollment in the examination's course when one exists.
 */
class RegistrationService
{
    public function __construct(private AuditLogger $audit) {}

    private function assertOpen(Exam $exam): void
    {
        if (in_array($exam->status, ['cancelled', 'archived'], true)) {
            throw new ExamRuleException('Registrations cannot be changed for a cancelled or archived examination.');
        }
    }

    /** The student's active enrollment that matches the examination's course (and session, when set). */
    public function matchingEnrollment(Exam $exam, User $student): ?StudentEnrollment
    {
        if (! $exam->course_id) {
            return null;
        }

        return StudentEnrollment::where('user_id', $student->id)->where('course_id', $exam->course_id)->active()
            ->when($exam->academic_session_id, fn ($q) => $q->where('academic_session_id', $exam->academic_session_id))
            ->latest('enrolled_on')->first();
    }

    /** Validate and normalise centre/room/seat against the examination's venues. */
    public function placement(Exam $exam, array $p): array
    {
        $centerIds = $exam->centers()->pluck('exam_centers.id')->all();
        $out = [];
        if (! empty($p['exam_room_id'])) {
            $room = ExamRoom::find($p['exam_room_id']);
            if (! $room || ! in_array($room->exam_center_id, $centerIds, true)) {
                throw new ExamRuleException('The room is not at one of this examination\'s centres.');
            }
            $out['exam_room_id'] = $room->id;
            $out['exam_center_id'] = $room->exam_center_id;
        } elseif (! empty($p['exam_center_id'])) {
            if (! in_array((int) $p['exam_center_id'], $centerIds, true)) {
                throw new ExamRuleException('The centre is not one of this examination\'s centres.');
            }
            $out['exam_center_id'] = (int) $p['exam_center_id'];
        } elseif (count($centerIds) === 1) {
            $out['exam_center_id'] = $centerIds[0];
        }
        if (array_key_exists('seat_no', $p) && $p['seat_no'] !== null && $p['seat_no'] !== '') {
            $out['seat_no'] = mb_substr(trim((string) $p['seat_no']), 0, 20);
        }

        return $out;
    }

    /**
     * Candidates seated in a room while this examination runs, across every live examination whose
     * window overlaps it (a room holds one set of candidates at a time, whichever paper they sit).
     */
    public function roomBookings(Exam $exam, int $roomId, ?int $exceptRegistration = null)
    {
        return ExamRegistration::where('exam_room_id', $roomId)->where('status', '!=', 'cancelled')
            ->when($exceptRegistration, fn ($q) => $q->whereKeyNot($exceptRegistration))
            ->whereHas('exam', fn ($q) => $q->whereNotIn('status', ['cancelled', 'archived'])
                ->where('starts_at', '<', $exam->ends_at)->where('ends_at', '>', $exam->starts_at));
    }

    /** Seats a room has for one sitting (computer seats are the binding limit when set). */
    private function roomLimit(ExamRoom $room): int
    {
        return $room->computer_seats > 0 ? (int) $room->computer_seats : (int) $room->capacity;
    }

    /**
     * Refuses seating a candidate in a room that is full at this time, or on a seat already taken
     * then. Call inside a transaction: the room row is locked so two placements cannot both take the last seat.
     */
    public function assertRoomHasSpace(Exam $exam, int $roomId, ?string $seat, ?int $exceptRegistration = null): void
    {
        $room = ExamRoom::whereKey($roomId)->lockForUpdate()->firstOrFail();
        $taken = $this->roomBookings($exam, $room->id, $exceptRegistration)->with('exam:id,title')->get(['id', 'exam_id', 'seat_no']);
        if ($seat !== null && $seat !== '' && ($holder = $taken->firstWhere('seat_no', $seat))) {
            throw new ExamRuleException("Seat {$seat} in {$room->name} is already taken at this time"
                .($holder->exam_id !== $exam->id ? " (by a candidate of \"{$holder->exam->title}\")." : '.'));
        }
        if ($taken->count() >= $this->roomLimit($room)) {
            $others = $taken->where('exam_id', '!=', $exam->id)->count();
            throw new ExamRuleException("{$room->name} is full at this time: all {$this->roomLimit($room)} seats are taken"
                .($others ? ", {$others} of them by other examinations held there then." : '.'));
        }
    }

    /** Register a student (or update their placement). Returns true when a new registration was created. */
    public function register(Exam $exam, User $student, User $by, array $placement = []): bool
    {
        // Its own transaction (nested in the caller's, if any), so the row locks below are held.
        return DB::transaction(fn () => $this->registerLocked($exam, $student, $by, $placement));
    }

    private function registerLocked(Exam $exam, User $student, User $by, array $placement): bool
    {
        $this->assertOpen($exam);
        if (! $student->isStudent()) {
            throw new ExamRuleException("{$student->name} is not a student account.");
        }
        $place = $this->placement($exam, $placement);
        $status = $exam->registration_requires_approval ? 'pending' : 'approved';
        $reg = ExamRegistration::where('exam_id', $exam->id)->where('user_id', $student->id)->lockForUpdate()->first();
        if (! empty($place['exam_room_id'])) {
            $this->assertRoomHasSpace($exam, $place['exam_room_id'], $place['seat_no'] ?? null, $reg?->id);
        }
        if ($reg) {
            $data = array_filter($place, fn ($v) => $v !== null);
            if ($reg->status === 'cancelled') {
                $data += ['status' => $status, 'cancelled_at' => null, 'cancel_reason' => null];
            }
            $reg->student_enrollment_id ??= $this->matchingEnrollment($exam, $student)?->id;
            $reg->fill($data)->save();

            return false;
        }
        $reg = ExamRegistration::create($place + [
            'exam_id' => $exam->id, 'user_id' => $student->id, 'status' => $status,
            'student_enrollment_id' => $this->matchingEnrollment($exam, $student)?->id,
            'registered_by' => $by->id,
            'approved_by' => $status === 'approved' ? $by->id : null, 'approved_at' => $status === 'approved' ? now() : null,
        ]);
        $this->audit->log('registration.created', $reg, [], ['exam_id' => $exam->id, 'user_id' => $student->id, 'status' => $status], null, $by->id);

        return true;
    }

    /**
     * Register every active student actively enrolled in a course (optionally limited to a session and group).
     *
     * @return array{created: int, existing: int}
     */
    public function bulk(Exam $exam, User $by, int $courseId, ?int $sessionId, ?int $groupId, ?int $centerId = null): array
    {
        $this->assertOpen($exam);
        $q = User::students()->where('is_active', true)->whereHas('enrollments', fn ($e) => $e->active()->where('course_id', $courseId)
            ->when($sessionId, fn ($w) => $w->where('academic_session_id', $sessionId))
            ->when($groupId, fn ($w) => $w->where('student_group_id', $groupId)));
        $counts = ['created' => 0, 'existing' => 0];
        $q->orderBy('id')->chunkById(500, function ($students) use ($exam, $by, $centerId, &$counts) {
            DB::transaction(function () use ($students, $exam, $by, $centerId, &$counts) {
                foreach ($students as $s) {
                    $this->register($exam, $s, $by, ['exam_center_id' => $centerId]) ? $counts['created']++ : $counts['existing']++;
                }
            });
        });
        $this->audit->log('registration.bulk', $exam, [], $counts + array_filter(compact('courseId', 'sessionId', 'groupId', 'centerId')), null, $by->id);

        return $counts;
    }

    /**
     * Seat candidates who have no room yet: fill each centre's active rooms in order, up to capacity
     * (computer seats for online-delivered examinations are the binding limit when set).
     *
     * @return array{seated: int, unseated: int}
     */
    public function allocateSeats(Exam $exam, User $by): array
    {
        $this->assertOpen($exam);
        $seated = 0;
        $unseated = 0;
        DB::transaction(function () use ($exam, &$seated, &$unseated) {
            $centers = $exam->centers()->with(['rooms' => fn ($q) => $q->where('is_active', true)->orderBy('name')])->get();
            $waiting = ExamRegistration::where('exam_id', $exam->id)->where('status', '!=', 'cancelled')->whereNull('exam_room_id')
                ->join('users', 'users.id', '=', 'exam_registrations.user_id')->orderBy('users.name')
                ->select('exam_registrations.*')->lockForUpdate()->get();
            foreach ($centers as $center) {
                $queue = $waiting->filter(fn ($r) => $r->exam_center_id === $center->id || ($r->exam_center_id === null && $centers->count() === 1))->values();
                foreach ($center->rooms as $room) {
                    // Seats used by any examination in this room at the same time count as taken.
                    ExamRoom::whereKey($room->id)->lockForUpdate()->first();
                    $taken = $this->roomBookings($exam, $room->id)->pluck('seat_no')->all();
                    $free = max(0, $this->roomLimit($room) - count($taken));
                    $n = 0;
                    while ($free > 0 && $queue->isNotEmpty()) {
                        do {
                            $seat = ($room->code ?: mb_substr($room->name, 0, 8)).'-'.str_pad((string) ++$n, 3, '0', STR_PAD_LEFT);
                        } while (in_array($seat, $taken, true));
                        $reg = $queue->shift();
                        $reg->forceFill(['exam_center_id' => $center->id, 'exam_room_id' => $room->id, 'seat_no' => $seat])->save();
                        $waiting = $waiting->reject(fn ($r) => $r->id === $reg->id);
                        $seated++;
                        $free--;
                    }
                }
            }
            $unseated = $waiting->count();
        });
        $this->audit->log('registration.seats_allocated', $exam, [], compact('seated', 'unseated'), null, $by->id);

        return compact('seated', 'unseated');
    }

    public function approve(ExamRegistration $reg, User $by): void
    {
        if ($reg->status !== 'pending') {
            throw new ExamRuleException('Only pending registrations can be approved.');
        }
        $reg->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]);
        $this->audit->log('registration.approved', $reg, ['status' => 'pending'], ['status' => 'approved'], null, $by->id);
    }

    public function cancel(ExamRegistration $reg, User $by, ?string $reason): void
    {
        if ($reg->status === 'cancelled') {
            return;
        }
        if (ExamAttempt::where('exam_id', $reg->exam_id)->where('user_id', $reg->user_id)->exists()) {
            throw new ExamRuleException('The candidate has already started this examination; the registration cannot be cancelled.');
        }
        $old = $reg->status;
        $reg->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason]);
        $this->audit->log('registration.cancelled', $reg, ['status' => $old], ['status' => 'cancelled'], $reason, $by->id);
    }

    public function restore(ExamRegistration $reg, User $by): void
    {
        $this->assertOpen($reg->exam);
        if ($reg->status !== 'cancelled') {
            return;
        }
        $status = $reg->exam->registration_requires_approval ? 'pending' : 'approved';
        $reg->update(['status' => $status, 'cancelled_at' => null, 'cancel_reason' => null]
            + ($status === 'approved' ? ['approved_by' => $by->id, 'approved_at' => now()] : []));
        $this->audit->log('registration.restored', $reg, ['status' => 'cancelled'], ['status' => $status], null, $by->id);
    }
}
