<?php

namespace App\Models;

use App\Jobs\SendMailJob;
use App\Services\MailService;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/** A person who signs in. Student details: profile(); academic affiliations: enrollments(). */
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    public const ROLE_SUPER_ADMIN = 'super-admin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_COORDINATOR = 'coordinator';

    public const ROLE_EXAMINER = 'examiner';

    public const ROLE_INVIGILATOR = 'invigilator';

    public const ROLE_STUDENT = 'student';

    public const TYPE_STAFF = 'staff';

    public const TYPE_STUDENT = 'student';

    public const TYPES = [self::TYPE_STAFF => 'Staff', self::TYPE_STUDENT => 'Student'];

    protected $fillable = [
        'name', 'username', 'email', 'password', 'phone', 'user_type', 'avatar_path', 'is_active',
        'must_change_password', 'oidc_subject', 'oidc_issuer',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function activeEnrollments(): HasMany
    {
        return $this->enrollments()->where('status', StudentEnrollment::STATUS_ACTIVE);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(ExamRegistration::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }

    public function centers(): BelongsToMany
    {
        return $this->belongsToMany(ExamCenter::class, 'exam_center_staff')->withPivot('role')->withTimestamps();
    }

    /** Examinations this user is assigned to as invigilator or examiner. */
    public function examDuties(): BelongsToMany
    {
        return $this->belongsToMany(Exam::class, 'exam_staff')->withPivot(['role', 'exam_center_id', 'exam_room_id'])->withTimestamps();
    }

    public function scopeStudents(Builder $q): Builder
    {
        return $q->where('user_type', self::TYPE_STUDENT);
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('username', 'like', "{$term}%")
            ->orWhere('email', 'like', "{$term}%")
            ->orWhereHas('profile', fn ($p) => $p->where('registration_no', 'like', "{$term}%")));
    }

    public function isStudent(): bool
    {
        return $this->user_type === self::TYPE_STUDENT || $this->hasRole(self::ROLE_STUDENT);
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole([self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN, self::ROLE_COORDINATOR,
            self::ROLE_EXAMINER, self::ROLE_INVIGILATOR]);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(self::ROLE_SUPER_ADMIN);
    }

    /** Route name of the dashboard appropriate for this user's highest role. */
    public function homeRoute(): string
    {
        return match (true) {
            $this->hasAnyRole([self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN, self::ROLE_COORDINATOR]) => 'admin.dashboard',
            $this->hasRole(self::ROLE_EXAMINER) => 'evaluation.index',
            $this->hasRole(self::ROLE_INVIGILATOR) => 'invigilator.dashboard',
            $this->hasRole(self::ROLE_STUDENT) => 'student.dashboard',
            default => 'profile.edit',
        };
    }

    /** Password reset e-mails are delivered through PHPMailer (queued) using the editable template. */
    public function sendPasswordResetNotification($token): void
    {
        if (! $this->email) {
            return;
        }
        $mail = app(MailService::class);
        [$subject, $body] = $mail->template('password_reset', [
            'name' => $this->name,
            'link' => route('password.reset', ['token' => $token, 'email' => $this->email]),
            'expires' => config('auth.passwords.users.expire', 60),
        ]);
        SendMailJob::dispatch($this->email, $subject, $body, $this->name);
    }

    public function initials(): string
    {
        return collect(explode(' ', trim($this->name)))->filter()->take(2)
            ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    }
}
