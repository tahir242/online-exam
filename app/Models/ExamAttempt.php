<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamAttempt extends Model
{
    /** Readable submission reasons (submit_reason). */
    public const SUBMIT_REASONS = [
        'student' => 'by the candidate', 'timeout' => 'time ended', 'violations' => 'activity limit reached',
        'camera_alerts' => 'camera alert limit reached', 'invigilator' => 'ended by invigilator',
    ];

    public const RESULT_STATUSES = [
        'pending' => 'Pending', 'evaluating' => 'Evaluating', 'under_review' => 'Under review',
        'verified' => 'Verified', 'approved' => 'Approved', 'published' => 'Published', 'withheld' => 'Withheld',
    ];

    protected $fillable = ['exam_id', 'exam_registration_id', 'user_id', 'attempt_no', 'status', 'started_at',
        'deadline_at', 'submitted_at', 'submit_reason', 'last_seen_at', 'ip_address', 'user_agent', 'violation_count',
        'flagged', 'answered_count', 'question_count', 'score', 'max_score', 'percentage', 'correct_count',
        'incorrect_count', 'unanswered_count', 'pending_evaluation_count', 'passed', 'result_status', 'evaluated_at',
        'verified_by', 'verified_at', 'approved_by', 'approved_at', 'published_at', 'verification_code', 'result_note'];

    protected $casts = ['started_at' => 'datetime', 'deadline_at' => 'datetime', 'submitted_at' => 'datetime',
        'last_seen_at' => 'datetime', 'evaluated_at' => 'datetime', 'verified_at' => 'datetime',
        'approved_at' => 'datetime', 'published_at' => 'datetime', 'flagged' => 'boolean', 'passed' => 'boolean',
        'score' => 'decimal:2', 'max_score' => 'decimal:2', 'percentage' => 'decimal:2'];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(ExamRegistration::class, 'exam_registration_id');
    }

    public function attemptQuestions(): HasMany
    {
        return $this->hasMany(AttemptQuestion::class)->orderBy('position');
    }

    public function activityEvents(): HasMany
    {
        return $this->hasMany(AttemptActivityEvent::class);
    }

    public function isInProgress(): bool
    {
        return $this->status === 'in_progress';
    }

    public function isFinished(): bool
    {
        return ! $this->isInProgress();
    }

    public function isPublished(): bool
    {
        return $this->result_status === 'published';
    }

    public function secondsRemaining(): int
    {
        return max(0, (int) floor(now()->diffInSeconds($this->deadline_at, false)));
    }
}
