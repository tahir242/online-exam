<?php

namespace App\Services\Transfer;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\StudentEnrollment;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\UserService;
use App\Support\Permissions;
use App\Support\Spreadsheet;
use Carbon\Carbon;
use Throwable;

class UserImporter extends Importer
{
    private array $courses = [];

    private array $groups = [];

    private array $sessions = [];

    private ?int $currentSession = null;

    private array $existingRegNos = [];

    private array $existingUsernames = [];

    private array $existingEmails = [];

    public function __construct(private UserService $users) {}

    public function type(): string
    {
        return 'users';
    }

    public function title(): string
    {
        return 'Users';
    }

    public function columns(): array
    {
        return [
            'name' => ['label' => 'Name', 'required' => true, 'example' => 'Ayesha Khan', 'aliases' => ['full_name', 'student_name']],
            'username' => ['label' => 'Username', 'required' => true, 'example' => 'ayesha.khan', 'help' => 'Letters, numbers, dot, dash, underscore or @', 'aliases' => ['login', 'user_name']],
            'email' => ['label' => 'Email', 'example' => 'ayesha.khan@example.org', 'aliases' => ['e_mail', 'email_address']],
            'password' => ['label' => 'Password', 'example' => '', 'help' => 'Optional, minimum 8 characters. Leave blank to email a set-password link.'],
            'role' => ['label' => 'Role', 'example' => 'student', 'help' => 'student, examiner, invigilator, coordinator or admin'],
            'registration_no' => ['label' => 'Registration No', 'example' => 'REG-2026-001', 'help' => 'Students only. Unique.', 'aliases' => ['reg_no', 'roll_no', 'student_id', 'student_no']],
            'phone' => ['label' => 'Phone', 'example' => '03001234567', 'aliases' => ['mobile', 'contact']],
            'gender' => ['label' => 'Gender', 'example' => 'female', 'help' => 'male, female or other'],
            'date_of_birth' => ['label' => 'Date of Birth', 'example' => '2001-05-14', 'aliases' => ['dob', 'birth_date']],
            'course' => ['label' => 'Enroll in course', 'example' => '', 'help' => 'Optional. Course code; creates an enrollment for students.', 'aliases' => ['course_code', 'program']],
            'session' => ['label' => 'Session', 'example' => '', 'help' => 'Academic session name; defaults to the current session.', 'aliases' => ['academic_session', 'year']],
            'group' => ['label' => 'Group', 'example' => '', 'help' => 'Optional group name within the course.', 'aliases' => ['class', 'student_group', 'batch']],
            'active' => ['label' => 'Active', 'example' => 'yes', 'help' => 'yes / no (default yes)', 'aliases' => ['is_active', 'status']],
        ];
    }

    public function optionRules(): array
    {
        return [
            'existing' => ['required', 'in:skip,update'],
            'default_role' => ['required', 'in:'.implode(',', $this->importableRoles())],
            'send_welcome' => ['boolean'],
        ];
    }

    /** Roles the uploader may give (never super administrator); see Permissions::assignableRoles. */
    public function importableRoles(): array
    {
        $actor = $this->actor ?? auth()->user();
        $roles = $actor ? array_keys(Permissions::assignableRoles($actor)) : array_keys(Permissions::roleLabels());

        return array_values(array_diff($roles, [User::ROLE_SUPER_ADMIN]));
    }

    public function prepare(array $options): void
    {
        $this->courses = [];
        foreach (Course::get(['id', 'code', 'name']) as $c) {
            $this->courses[mb_strtolower($c->name)] = $c->id;
            if ($c->code) {
                $this->courses[mb_strtolower($c->code)] = $c->id;
            }
        }
        $this->groups = StudentGroup::get(['id', 'name', 'course_id'])->mapWithKeys(fn ($g) => [mb_strtolower($g->name).'|'.($g->course_id ?? '') => $g->id])->all();
        $this->sessions = AcademicSession::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id])->all();
        $this->currentSession = AcademicSession::current()?->id;
        $this->existingRegNos = StudentProfile::whereNotNull('registration_no')->pluck('user_id', 'registration_no')->mapWithKeys(fn ($u, $r) => [mb_strtolower($r) => $u])->all();
        $this->existingUsernames = User::withTrashed()->pluck('id', 'username')->mapWithKeys(fn ($id, $u) => [mb_strtolower($u) => $id])->all();
        $this->existingEmails = User::withTrashed()->whereNotNull('email')->pluck('id', 'email')->mapWithKeys(fn ($id, $e) => [mb_strtolower($e) => $id])->all();
    }

    public function validateRow(array $v, array $options, array &$seen): array
    {
        $e = [];
        $name = $v['name'] ?? '';
        $username = $v['username'] ?? '';
        $email = mb_strtolower($v['email'] ?? '');
        $lu = mb_strtolower($username);

        if ($name === '' || mb_strlen($name) > 150) {
            $e[] = 'Name is required (max 150 characters).';
        }
        if (! preg_match('/^[A-Za-z0-9._@-]{3,100}$/', $username)) {
            $e[] = 'Username must be 3–100 letters, numbers, dot, dash, underscore or @.';
        } elseif (isset($seen['u'][$lu])) {
            $e[] = 'Username is repeated in this file.';
        }
        $existingId = $this->existingUsernames[$lu] ?? null;
        if ($existingId && ($options['existing'] ?? 'skip') === 'skip') {
            $seen['u'][$lu] = true;

            return $e ? $this->fail($e) : ['errors' => [], 'data' => null, 'action' => 'skip'];
        }
        $existing = $existingId ? User::withTrashed()->find($existingId) : null;
        $actor = $this->actor ?? auth()->user();
        if ($existing?->isSuperAdmin() && ! $actor?->isSuperAdmin()) {
            $e[] = 'Super administrator accounts cannot be changed by import.';
        } elseif ($existing && (! $actor || ($existing->id !== $actor->id && ! Permissions::canManageUser($actor, $existing)))) {
            $e[] = 'You are not allowed to change this account (it has the same or a more senior role than yours).';
        } elseif ($existing && $existing->id === $actor->id && ($v['role'] ?? '') !== '' && ! $actor->isSuperAdmin()
            && mb_strtolower($v['role']) !== $existing->getRoleNames()->first()) {
            $e[] = 'You cannot change your own role.';
        }
        if ($email !== '') {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $e[] = 'Email is not valid.';
            } elseif (isset($seen['e'][$email])) {
                $e[] = 'Email is repeated in this file.';
            } elseif (($id = $this->existingEmails[$email] ?? null) && $id !== $existingId) {
                $e[] = 'Email already belongs to another account.';
            }
        }
        $password = $v['password'] ?? '';
        if ($password !== '' && (mb_strlen($password) < 8 || mb_strlen($password) > 100)) {
            $e[] = 'Password must be 8–100 characters.';
        }
        $role = mb_strtolower($v['role'] ?? '') ?: null;
        // An unchanged role on an existing account is always accepted; any other must be one the uploader may give.
        if ($role !== null && $role !== $existing?->getRoleNames()->first() && ! in_array($role, $this->importableRoles(), true)) {
            $e[] = 'Role must be one of: '.implode(', ', $this->importableRoles()).'.';
        }
        $gender = mb_strtolower($v['gender'] ?? '');
        $gender = ['m' => 'male', 'f' => 'female'][$gender] ?? $gender;
        if ($gender !== '' && ! in_array($gender, ['male', 'female', 'other'], true)) {
            $e[] = 'Gender must be male, female or other.';
        }
        $dob = null;
        if (($v['date_of_birth'] ?? '') !== '') {
            try {
                $dob = Carbon::parse($v['date_of_birth'])->toDateString();
                if ($dob > now()->toDateString() || $dob < '1900-01-01') {
                    $e[] = 'Date of birth is out of range.';
                }
            } catch (Throwable) {
                $e[] = 'Date of birth is not a valid date (use YYYY-MM-DD).';
            }
        }
        $isStudent = ($role ?? $options['default_role'] ?? User::ROLE_STUDENT) === User::ROLE_STUDENT;
        $regNo = $v['registration_no'] ?? '';
        if ($regNo !== '') {
            $owner = $this->existingRegNos[mb_strtolower($regNo)] ?? null;
            if (! $isStudent) {
                $e[] = 'Registration numbers are only for students.';
            } elseif (isset($seen['r'][mb_strtolower($regNo)])) {
                $e[] = 'Registration number is repeated in this file.';
            } elseif ($owner && $owner !== $existingId) {
                $e[] = 'Registration number already belongs to another student.';
            }
            $seen['r'][mb_strtolower($regNo)] = true;
        }
        $enroll = null;
        if (($v['course'] ?? '') !== '') {
            $courseId = $this->courses[mb_strtolower($v['course'])] ?? null;
            $sessionId = ($v['session'] ?? '') !== '' ? ($this->sessions[mb_strtolower($v['session'])] ?? null) : $this->currentSession;
            $groupId = ($v['group'] ?? '') !== '' ? ($this->groups[mb_strtolower($v['group']).'|'.$courseId] ?? $this->groups[mb_strtolower($v['group']).'|'] ?? null) : null;
            if (! $isStudent) {
                $e[] = 'Only students can be enrolled in a course.';
            }
            $courseId ?: $e[] = "Course \"{$v['course']}\" was not found.";
            $sessionId ?: $e[] = ($v['session'] ?? '') !== '' ? "Session \"{$v['session']}\" was not found." : 'Give a session (no academic session is marked as current).';
            if (($v['group'] ?? '') !== '' && ! $groupId) {
                $e[] = "Group \"{$v['group']}\" was not found for this course.";
            }
            $enroll = ['course_id' => $courseId, 'academic_session_id' => $sessionId, 'student_group_id' => $groupId];
        }
        foreach (['registration_no' => 50, 'phone' => 30] as $f => $max) {
            if (mb_strlen($v[$f] ?? '') > $max) {
                $e[] = ucfirst(str_replace('_', ' ', $f))." must be at most {$max} characters.";
            }
        }

        $seen['u'][$lu] = true;
        if ($email !== '') {
            $seen['e'][$email] = true;
        }
        if ($e) {
            return $this->fail($e);
        }

        $data = array_filter([
            'name' => $name, 'username' => $username, 'email' => $email ?: null, 'password' => $password ?: null,
            'phone' => ($v['phone'] ?? '') ?: null,
        ], fn ($x) => $x !== null);
        $profile = array_filter(['registration_no' => $regNo ?: null, 'gender' => $gender ?: null, 'date_of_birth' => $dob], fn ($x) => $x !== null);
        if (array_key_exists('active', $v)) {
            $data['is_active'] = Spreadsheet::bool($v['active'], true);
        }

        return $this->ok(['user' => $data, 'role' => $role, 'id' => $existingId, 'profile' => $profile, 'enroll' => $enroll], $existingId ? 'update' : 'create');
    }

    public function persist(array $data, array $options, User $by): string
    {
        if ($data['id']) {
            $user = User::withTrashed()->findOrFail($data['id']);
            $this->users->update($user, $data['user'], $data['role'], $by);
            $action = 'update';
        } else {
            $user = $this->users->create($data['user'] + ['is_active' => true], $data['role'] ?? $options['default_role'] ?? User::ROLE_STUDENT, $by,
                (bool) ($options['send_welcome'] ?? false));
            $action = 'create';
        }
        if ($user->isStudent()) {
            if (! empty($data['profile'])) {
                StudentProfile::updateOrCreate(['user_id' => $user->id], $data['profile']);
            }
            if (! empty($data['enroll'])) {
                $enrollment = StudentEnrollment::firstOrNew(['user_id' => $user->id, 'course_id' => $data['enroll']['course_id'],
                    'academic_session_id' => $data['enroll']['academic_session_id']]);
                if (! $enrollment->exists || $enrollment->status !== StudentEnrollment::STATUS_ACTIVE) {
                    $enrollment->fill(['student_group_id' => $data['enroll']['student_group_id'], 'status' => StudentEnrollment::STATUS_ACTIVE,
                        'ended_on' => null, 'enrolled_on' => $enrollment->enrolled_on ?? now()->toDateString(), 'created_by' => $enrollment->created_by ?? $by->id])->save();
                }
            }
        }

        return $action;
    }
}
