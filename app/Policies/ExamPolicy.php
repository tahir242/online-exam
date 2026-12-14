<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;

class ExamPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('exams.view');
    }

    public function view(User $user, Exam $exam): bool
    {
        return $user->can('exams.view');
    }

    public function create(User $user): bool
    {
        return $user->can('exams.manage');
    }

    public function update(User $user, Exam $exam): bool
    {
        return $user->can('exams.manage');
    }

    /** Exams with attempts are never deleted; they can be cancelled instead. */
    public function delete(User $user, Exam $exam): bool
    {
        return $user->can('exams.manage') && ! $exam->attempts()->exists();
    }

    public function manageRegistrations(User $user, Exam $exam): bool
    {
        return $user->can('registrations.manage');
    }

    public function monitor(User $user, Exam $exam): bool
    {
        return $user->can('monitoring.all')
            || ($user->can('monitoring.assigned') && $exam->isInvigilatedBy($user));
    }

    public function evaluate(User $user, Exam $exam): bool
    {
        // Viewing results (results.view) is not a licence to mark: examiners mark only assigned examinations.
        return $user->can('evaluation.moderate')
            || ($user->can('evaluation.perform') && $exam->isExaminedBy($user));
    }
}
