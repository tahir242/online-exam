<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Exam extends Model
{
    use SoftDeletes;

    public const RESULT_POLICIES = [
        'instant' => 'Instant – publish automatically when evaluation is complete',
        'manual' => 'Manual – an administrator publishes results',
        'scheduled' => 'Scheduled – publish automatically at a date and time',
        'after_verification' => 'After verification – results must be verified and approved first',
    ];

    public const VIOLATION_ACTIONS = [
        'record' => 'Record only',
        'flag' => 'Flag for invigilator attention',
        'auto_submit' => 'Submit the exam automatically',
    ];

    protected $fillable = ['title', 'code', 'paper_id', 'course_id', 'academic_session_id', 'mode',
        'starts_at', 'ends_at', 'duration_minutes', 'timing_mode', 'instructions', 'max_attempts', 'passing_marks',
        'negative_marking', 'floor_score_at_zero', 'registration_requires_approval', 'result_policy',
        'result_publish_at', 'allow_answer_review', 'require_fullscreen', 'camera_monitoring', 'camera_detect_objects', 'camera_detect_looking_away', 'camera_evidence', 'camera_counts_as_violation', 'camera_max_alerts', 'violation_warning_threshold',
        'max_violations', 'violation_action', 'status', 'created_by'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'result_publish_at' => 'datetime',
        'negative_marking' => 'boolean', 'floor_score_at_zero' => 'boolean', 'allow_answer_review' => 'boolean',
        'registration_requires_approval' => 'boolean', 'require_fullscreen' => 'boolean',
        'camera_monitoring' => 'boolean', 'camera_detect_objects' => 'boolean', 'camera_detect_looking_away' => 'boolean', 'camera_evidence' => 'boolean', 'camera_counts_as_violation' => 'boolean', 'camera_max_alerts' => 'integer', 'passing_marks' => 'decimal:2'];

    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class)->withTrashed();
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /** Examination centers (venues) where this exam is held. */
    public function centers(): BelongsToMany
    {
        return $this->belongsToMany(ExamCenter::class, 'exam_venues')->withTimestamps();
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(ExamRegistration::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(ExamIncident::class);
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'exam_staff')->withPivot(['role', 'exam_center_id', 'exam_room_id'])->withTimestamps();
    }

    public function invigilators(): BelongsToMany
    {
        return $this->staff()->wherePivot('role', 'invigilator');
    }

    public function examiners(): BelongsToMany
    {
        return $this->staff()->wherePivot('role', 'examiner');
    }

    /**
     * A working camera is required when camera alerts affect the attempt (counted as violations or an
     * alert limit). Candidates then start only after the camera test sees them, and while the camera is
     * off the examination screen is covered until it is back. Camera off itself never counts.
     */
    public function cameraRequired(): bool
    {
        return $this->camera_monitoring && ($this->camera_counts_as_violation || (int) $this->camera_max_alerts > 0);
    }

    /** Derived run-state from the schedule and server time. */
    public function state(?CarbonInterface $now = null): string
    {
        $now ??= now();

        return match (true) {
            $this->status === 'cancelled' => 'cancelled',
            $this->status === 'draft' => 'draft',
            $now->lt($this->starts_at) => 'upcoming',
            $now->lt($this->ends_at) => 'running',
            default => 'completed',
        };
    }

    public function isRunning(): bool
    {
        return $this->state() === 'running';
    }

    public function scopeScheduled(Builder $q): Builder
    {
        return $q->where('status', 'scheduled');
    }

    public function scopeRunning(Builder $q): Builder
    {
        return $q->scheduled()->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }

    public function scopeUpcoming(Builder $q): Builder
    {
        return $q->scheduled()->where('starts_at', '>', now());
    }

    public function scopeCompleted(Builder $q): Builder
    {
        return $q->scheduled()->where('ends_at', '<=', now());
    }

    /**
     * Whether this examination's paper may still be in front of a candidate: this or any other
     * examination using the same paper (another sitting, a draft re-sit) has not closed yet, or a
     * candidate is still writing (for example after extra time beyond the window).
     * While true, answer keys must not reach any student.
     */
    public function paperStillInUse(): bool
    {
        $sittings = self::where('paper_id', $this->paper_id)->where('status', '!=', 'cancelled');

        return (clone $sittings)->where('ends_at', '>', now())->exists()
            || ExamAttempt::whereIn('exam_id', (clone $sittings)->select('id'))
                ->where('status', 'in_progress')->where('deadline_at', '>', now())->exists();
    }

    /** Students may review answers with the key only when allowed and no candidate can still sit the paper. */
    public function answerReviewOpen(): bool
    {
        return $this->allow_answer_review && ! $this->paperStillInUse();
    }

    public function isInvigilatedBy(User $user): bool
    {
        return $this->staff()->where('users.id', $user->id)->wherePivot('role', 'invigilator')->exists();
    }

    public function isExaminedBy(User $user): bool
    {
        return $this->staff()->where('users.id', $user->id)->wherePivot('role', 'examiner')->exists();
    }
}
