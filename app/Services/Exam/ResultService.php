<?php

namespace App\Services\Exam;

use App\Jobs\SendMailJob;
use App\Models\AnswerEvaluation;
use App\Models\AttemptQuestion;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MailService;
use Illuminate\Support\Facades\DB;

/**
 * Scoring and result workflow.
 *
 * Objective questions: correct → +marks; answered but wrong → −negative marks
 * (only when negative marking is enabled for the exam); unanswered → 0.
 * Multiple-answer MCQs score only when the selected set equals the key exactly.
 * Objective questions without an answer key and answered subjective questions require manual marks.
 */
class ResultService
{
    public const TRANSITIONS = [
        'verify' => [['under_review'], 'verified', 'results.verify'],
        'approve' => [['under_review', 'verified'], 'approved', 'results.approve'],
        'publish' => [['under_review', 'verified', 'approved', 'withheld'], 'published', 'results.publish'],
        'withhold' => [['pending', 'evaluating', 'under_review', 'verified', 'approved', 'published'], 'withheld', 'results.publish'],
        'reopen' => [['verified', 'approved', 'withheld'], 'under_review', 'results.verify'],
    ];

    public function __construct(private AuditLogger $audit) {}

    public function evaluate(ExamAttempt $attempt, ?int $byUserId = null, bool $recalculation = false): ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $byUserId, $recalculation) {
            $attempt = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();
            if ($attempt->isInProgress()) {
                return $attempt;
            }
            $exam = $attempt->exam;
            $items = AttemptQuestion::where('exam_attempt_id', $attempt->id)->with('question.options')->get();

            foreach ($items as $aq) {
                $q = $aq->question;
                // Only saved answers are scored; answers still marked for review count as not answered.
                $answered = $aq->isScorable();
                $before = $aq->awarded_marks;

                if ($q->isObjective()) {
                    $key = $q->correctOptionIds();
                    if (! $key) {
                        // No answer key: leave for manual marking.
                        if (! $answered) {
                            $this->setMarks($aq, null, 0.0, $byUserId);
                        } elseif ($aq->evaluated_by === null) {
                            $aq->forceFill(['is_correct' => null, 'awarded_marks' => null, 'evaluated_at' => null])->save();
                        }
                    } else {
                        $selected = array_map('intval', $aq->selected_option_ids ?? []);
                        sort($selected);
                        $correct = $answered && $selected === $key;
                        $marks = ! $answered ? 0.0 : ($correct ? (float) $aq->marks
                            : ($exam->negative_marking ? -1 * (float) $aq->negative_marks : 0.0));
                        $this->setMarks($aq, $answered ? $correct : null, $marks, null);
                    }
                } elseif (! $answered) {
                    $this->setMarks($aq, null, 0.0, null);
                }
                // Answered subjective answers keep examiner marks (or remain null = pending).

                if ($recalculation && $before !== null && $aq->awarded_marks !== null && (float) $before !== (float) $aq->awarded_marks) {
                    AnswerEvaluation::create(['attempt_question_id' => $aq->id, 'evaluator_id' => $byUserId, 'stage' => 'recalculation',
                        'previous_marks' => $before, 'awarded_marks' => $aq->awarded_marks, 'comment' => 'Automatic recalculation']);
                }
            }

            $this->summarise($attempt, $items, $exam);

            return $attempt;
        });
    }

    private function setMarks(AttemptQuestion $aq, ?bool $correct, float $marks, ?int $by): void
    {
        $aq->forceFill(['is_correct' => $correct, 'awarded_marks' => $marks, 'evaluated_at' => now(), 'evaluated_by' => $by])->save();
    }

    /** Whether an examiner has marked any answer of this attempt (automatic recalculations do not count). */
    private function wasMarkedByHand(ExamAttempt $attempt): bool
    {
        return AnswerEvaluation::where('stage', '!=', 'recalculation')
            ->whereIn('attempt_question_id', AttemptQuestion::where('exam_attempt_id', $attempt->id)->select('id'))
            ->exists();
    }

    public function summarise(ExamAttempt $attempt, $items, Exam $exam): void
    {
        $pending = $items->filter(fn ($aq) => $aq->awarded_marks === null)->count();
        $score = (float) $items->sum(fn ($aq) => (float) $aq->awarded_marks);
        if ($exam->floor_score_at_zero) {
            $score = max(0, $score);
        }
        $max = (float) $items->sum(fn ($aq) => (float) $aq->marks);
        $answered = $items->filter(fn ($aq) => $aq->isScorable());

        $data = [
            'score' => round($score, 2),
            'max_score' => round($max, 2),
            'percentage' => $max > 0 ? round($score / $max * 100, 2) : 0,
            'correct_count' => $items->where('is_correct', true)->count(),
            'incorrect_count' => $items->where('is_correct', false)->count(),
            'unanswered_count' => $items->count() - $answered->count(),
            'answered_count' => $answered->count(),
            'pending_evaluation_count' => $pending,
            'passed' => $exam->passing_marks !== null ? $score >= (float) $exam->passing_marks : null,
            'evaluated_at' => now(),
        ];

        if (in_array($attempt->result_status, ['pending', 'evaluating'], true)) {
            if ($pending > 0) {
                $data['result_status'] = 'evaluating';
            } elseif ($exam->result_policy === 'instant' && ! $this->wasMarkedByHand($attempt)) {
                // "Instant" covers results the system scored on its own. Once an examiner has
                // marked anything (e.g. objective questions without an answer key), the result goes
                // to review like any other hand-marked result instead of reaching the candidate unseen.
                $data['result_status'] = 'published';
                $data['published_at'] = now();
                $data['verification_code'] = $attempt->verification_code ?: self::newVerificationCode();
            } else {
                $data['result_status'] = 'under_review';
            }
        }

        $attempt->forceFill($data)->save();

        if (($data['result_status'] ?? null) === 'published') {
            $this->notifyPublished($attempt);
        }
    }

    /** Examiner marks for one answer, with history. */
    public function mark(AttemptQuestion $aq, float $marks, ?string $comment, User $by, string $stage = 'marking'): void
    {
        $max = (float) $aq->marks;
        if ($marks < 0 || $marks > $max) {
            throw new ExamRuleException("Marks must be between 0 and {$max}.");
        }
        $q = $aq->question;
        if (! $q->allow_partial_marks && ! in_array($marks, [0.0, $max], true) && ! $q->isObjective()) {
            throw new ExamRuleException('Partial marks are not allowed for this question.');
        }

        DB::transaction(function () use ($aq, $marks, $comment, $by, $stage, $max) {
            // Checked on the attempt as it is now, under the same lock that submission and scoring
            // take: an answer the candidate can still change must not be marked (the marks would be
            // kept for an answer that is later replaced), and two examiners marking one attempt at
            // once are applied one after the other, so the totals always include both marks.
            $attempt = ExamAttempt::whereKey($aq->exam_attempt_id)->lockForUpdate()->first();
            if (! $attempt || $attempt->isInProgress()) {
                throw new ExamRuleException('The candidate is still writing this examination. Answers can be marked once the attempt has been submitted.', 409);
            }
            // Includes a withheld result that was approved before: its approval would otherwise cover changed marks.
            if (in_array($attempt->result_status, ['published', 'approved'], true) || $attempt->approved_at !== null) {
                throw new ExamRuleException('This result is already approved or published. Re-open it before changing marks.');
            }
            $aq->refresh();
            if (! $aq->isScorable()) {
                throw new ExamRuleException('This answer was left marked for review and never saved by the candidate, so it is not scored.');
            }

            AnswerEvaluation::create(['attempt_question_id' => $aq->id, 'evaluator_id' => $by->id, 'stage' => $stage,
                'previous_marks' => $aq->awarded_marks, 'awarded_marks' => $marks, 'comment' => $comment]);
            $aq->forceFill(['awarded_marks' => $marks, 'is_correct' => $aq->question->isObjective() ? $marks >= $max : null,
                'examiner_comment' => $comment, 'evaluated_by' => $by->id, 'evaluated_at' => now()])->save();

            $items = AttemptQuestion::where('exam_attempt_id', $attempt->id)->get();
            $this->summarise($attempt, $items, $attempt->exam);
        });
    }

    public function transition(ExamAttempt $attempt, string $action, User $by, ?string $note = null): void
    {
        [$from, $to, $permission] = self::TRANSITIONS[$action] ?? throw new ExamRuleException('Unknown action.');
        if (! $by->can($permission)) {
            throw new ExamRuleException('You are not allowed to perform this action.', 403);
        }

        // Decided on the result as it is now, under the lock that marking also takes, so a mark
        // saved at the same moment cannot slip past the checks below.
        $locked = DB::transaction(function () use ($attempt, $action, $to, $by, $note) {
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($reason = $this->blockedReason($locked, $action)) {
                throw new ExamRuleException($reason, $locked->isInProgress() ? 409 : 422);
            }

            $old = $locked->result_status;
            $data = ['result_status' => $to, 'result_note' => $note ?: $locked->result_note];
            match ($action) {
                'verify' => $data += ['verified_by' => $by->id, 'verified_at' => now()],
                'approve' => $data += ['approved_by' => $by->id, 'approved_at' => now()],
                'publish' => $data += ['published_at' => now(), 'verification_code' => $locked->verification_code ?: self::newVerificationCode()],
                // Re-opened results can change, so earlier verification and approval no longer stand (the audit log keeps them).
                'reopen' => $data += ['verified_by' => null, 'verified_at' => null, 'approved_by' => null, 'approved_at' => null],
                default => null,
            };
            $locked->forceFill($data)->save();
            $this->audit->log('result.'.$action, $locked, ['result_status' => $old], ['result_status' => $to], $note);

            return $locked;
        });
        // Callers keep using the model they passed in.
        $attempt->setRawAttributes($locked->getAttributes(), true);

        if ($action === 'publish') {
            $this->notifyPublished($attempt);
        }
    }

    /**
     * Why an action cannot be taken on this result now, or null when it can (permission aside).
     * Used both to refuse the action and to show only the actions that would succeed.
     */
    public function blockedReason(ExamAttempt $attempt, string $action): ?string
    {
        [$from] = self::TRANSITIONS[$action] ?? [[]];
        // There is no result yet while the candidate is writing. (A result withheld mid-attempt
        // skipped scoring's status change on submission, and re-opening it then let it be
        // verified and approved without a review.) Misconduct is handled from live monitoring.
        if ($attempt->isInProgress()) {
            return 'The candidate is still writing this examination, so there is no result to act on yet. To stop the attempt, end it from live monitoring.';
        }
        if (! in_array($attempt->result_status, $from, true)) {
            return 'This result cannot be '.$this->pastTense($action).' while it is "'.(ExamAttempt::RESULT_STATUSES[$attempt->result_status] ?? $attempt->result_status).'".';
        }
        // Verifying or approving a result vouches for its score, which is not final while answers
        // still need marks. (A result re-opened during marking can be "under review" with answers
        // still unmarked; approving it would lock those answers against marking.)
        if (in_array($action, ['verify', 'approve'], true) && $attempt->pending_evaluation_count > 0) {
            return "{$attempt->pending_evaluation_count} answer(s) still need marks. Mark them before this result is ".$this->pastTense($action).'.';
        }
        if ($action === 'publish') {
            if ($attempt->pending_evaluation_count > 0) {
                return 'All answers must be evaluated before publishing.';
            }
            // A withheld result may be published again only if it had been approved before it was
            // withheld: withholding must not be a way around approval. approved_at holds a standing
            // approval: it is cleared whenever the result is re-opened.
            if ($attempt->exam->result_policy === 'after_verification' && $attempt->approved_at === null) {
                return 'This exam requires results to be verified and approved before publication.';
            }
        }

        return null;
    }

    /** Publish all completed results of exams whose scheduled publication time has passed. */
    public function publishScheduled(): int
    {
        $count = 0;
        Exam::where('result_policy', 'scheduled')->whereNotNull('result_publish_at')->where('result_publish_at', '<=', now())
            ->each(function (Exam $exam) use (&$count) {
                $exam->attempts()->whereIn('result_status', ['under_review', 'verified', 'approved'])
                    ->where('pending_evaluation_count', 0)->where('status', '!=', 'in_progress')
                    ->each(function (ExamAttempt $a) use (&$count) {
                        $a->forceFill(['result_status' => 'published', 'published_at' => now(), 'verification_code' => $a->verification_code ?: self::newVerificationCode()])->save();
                        $this->audit->log('result.publish', $a, [], ['result_status' => 'published'], 'Scheduled publication', null);
                        $this->notifyPublished($a);
                        $count++;
                    });
            });

        return $count;
    }

    private function notifyPublished(ExamAttempt $attempt): void
    {
        $user = $attempt->user;
        $mail = app(MailService::class);
        if (! $user?->email || ! $mail->isEnabled()) {
            return;
        }
        [$subject, $body] = $mail->template('result_published', [
            'name' => $user->name, 'exam' => $attempt->exam->title, 'url' => route('student.results.show', $attempt),
        ]);
        SendMailJob::dispatch($user->email, $subject, $body, $user->name)->afterCommit();
    }

    private function pastTense(string $action): string
    {
        return ['verify' => 'verified', 'approve' => 'approved', 'publish' => 'published', 'withhold' => 'withheld', 'reopen' => 're-opened'][$action] ?? $action;
    }

    /** Unique, unambiguous code printed on a published result for verification. */
    public static function newVerificationCode(): string
    {
        do {
            $code = implode('-', str_split(strtoupper(substr(str_replace(['0', 'O', '1', 'I', 'L'], '', base_convert(bin2hex(random_bytes(10)), 16, 36)), 0, 12)), 4));
        } while (strlen($code) < 14 || ExamAttempt::where('verification_code', $code)->exists());

        return $code;
    }

    /** Whether a student may see a result (never before publication). */
    public static function visibleToStudent(ExamAttempt $attempt): bool
    {
        return $attempt->result_status === 'published' && $attempt->isFinished();
    }

    public static function questionTypeLabel(string $type): string
    {
        return Question::TYPES[$type] ?? $type;
    }
}
