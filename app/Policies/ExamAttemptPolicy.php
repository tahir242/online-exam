<?php

namespace App\Policies;

use App\Models\ExamAttempt;
use App\Models\User;
use App\Services\Exam\ResultService;

class ExamAttemptPolicy
{
    /** Only the candidate who owns the attempt may interact with it. */
    public function take(User $user, ExamAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id && $user->isStudent();
    }

    /** Students never see unpublished results. */
    public function viewResult(User $user, ExamAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id && ResultService::visibleToStudent($attempt);
    }

    /**
     * The answer sheet shows the key, so it stays closed until no candidate can still sit the
     * paper, even when results are published early (instant or scheduled publication).
     */
    public function viewAnswerScript(User $user, ExamAttempt $attempt): bool
    {
        return $this->viewResult($user, $attempt) && $attempt->exam->answerReviewOpen();
    }

    public function monitor(User $user, ExamAttempt $attempt): bool
    {
        return app(ExamPolicy::class)->monitor($user, $attempt->exam);
    }

    public function viewStaff(User $user, ExamAttempt $attempt): bool
    {
        return $user->can('results.view') || $this->monitor($user, $attempt)
            || ($user->can('evaluation.perform') && $attempt->exam->isExaminedBy($user));
    }
}
