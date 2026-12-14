<?php

namespace App\Services\Transfer;

use App\Models\Exam;
use App\Models\ExamRegistration;
use App\Models\ExamRoom;
use App\Models\User;
use App\Services\Exam\RegistrationService;

/** Registers students for one examination from a list of usernames / e-mails / reference numbers. */
class RegistrationImporter extends Importer
{
    private ?Exam $exam = null;

    private array $existing = [];

    private array $rooms = [];

    private array $centers = [];

    public function __construct(private RegistrationService $registrations) {}

    public function type(): string
    {
        return 'registrations';
    }

    public function title(): string
    {
        return 'Exam registrations';
    }

    public function columns(): array
    {
        return [
            'student' => ['label' => 'Student', 'required' => true, 'example' => 'ayesha.khan', 'help' => 'Username, email or registration number', 'aliases' => ['username', 'email', 'registration_no', 'reg_no', 'roll_no']],
            'seat_no' => ['label' => 'Seat No', 'example' => 'A-12', 'aliases' => ['seat']],
            'centre' => ['label' => 'Centre', 'example' => '', 'help' => 'Centre code, if the examination has several centres', 'aliases' => ['center', 'centre_code', 'center_code']],
            'room' => ['label' => 'Room', 'example' => '', 'help' => 'Room name at the centre'],
        ];
    }

    public function optionRules(): array
    {
        return [
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'existing' => ['required', 'in:skip,update'],
        ];
    }

    public function prepare(array $options): void
    {
        $this->exam = Exam::find($options['exam_id'] ?? 0);
        $this->existing = $this->exam ? ExamRegistration::where('exam_id', $this->exam->id)->pluck('id', 'user_id')->all() : [];
        $this->centers = $this->exam ? $this->exam->centers()->get(['exam_centers.id', 'exam_centers.code'])->mapWithKeys(fn ($c) => [mb_strtolower($c->code) => $c->id])->all() : [];
        $this->rooms = $this->exam
            ? ExamRoom::whereIn('exam_center_id', array_values($this->centers))->get(['id', 'name', 'exam_center_id'])
                ->mapWithKeys(fn ($r) => [mb_strtolower($r->name).'|'.$r->exam_center_id => $r->id])->all()
            : [];
    }

    public function validateRow(array $v, array $options, array &$seen): array
    {
        if (! $this->exam) {
            return $this->fail(['The examination no longer exists.']);
        }
        $e = [];
        $key = $v['student'] ?? '';
        $user = $key === '' ? null : User::students()
            ->where(fn ($q) => $q->where('username', $key)->orWhere('email', $key)->orWhereHas('profile', fn ($p) => $p->where('registration_no', $key)))->first();
        if (! $user) {
            return $this->fail(["Student \"{$key}\" was not found."]);
        }
        if (! $user->is_active) {
            $e[] = 'The student account is inactive.';
        }
        if (isset($seen[$user->id])) {
            $e[] = 'The student is repeated in this file.';
        }
        $seen[$user->id] = true;
        $centerId = null;
        if (($v['centre'] ?? '') !== '') {
            $centerId = $this->centers[mb_strtolower($v['centre'])] ?? null;
            $centerId ?: $e[] = "Centre \"{$v['centre']}\" is not one of this examination's centres.";
        } elseif (count($this->centers) === 1) {
            $centerId = array_values($this->centers)[0];
        }
        $roomId = null;
        if (($v['room'] ?? '') !== '') {
            $roomId = $centerId ? ($this->rooms[mb_strtolower($v['room']).'|'.$centerId] ?? null) : null;
            $roomId ?: $e[] = $centerId ? "Room \"{$v['room']}\" was not found at the centre." : 'Give the centre code together with the room.';
        }
        if (mb_strlen($v['seat_no'] ?? '') > 20) {
            $e[] = 'Seat number must be at most 20 characters.';
        }
        if ($e) {
            return $this->fail($e);
        }
        $exists = isset($this->existing[$user->id]);
        if ($exists && ($options['existing'] ?? 'skip') === 'skip') {
            return ['errors' => [], 'data' => null, 'action' => 'skip'];
        }

        return $this->ok(['user_id' => $user->id, 'seat_no' => ($v['seat_no'] ?? '') ?: null, 'exam_room_id' => $roomId, 'exam_center_id' => $centerId], $exists ? 'update' : 'create');
    }

    public function persist(array $data, array $options, User $by): string
    {
        $exam = Exam::findOrFail($options['exam_id']);
        $created = $this->registrations->register($exam, User::findOrFail($data['user_id']), $by,
            ['seat_no' => $data['seat_no'], 'exam_room_id' => $data['exam_room_id'], 'exam_center_id' => $data['exam_center_id'] ?? null]);

        return $created ? 'create' : 'update';
    }
}
