<?php

namespace App\Policies;

use App\Models\Paper;
use App\Models\User;

class PaperPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('papers.view');
    }

    public function view(User $user, Paper $paper): bool
    {
        return $user->can('papers.view');
    }

    public function create(User $user): bool
    {
        return $user->can('papers.manage');
    }

    /** Only draft papers without delivered attempts can be changed. */
    public function update(User $user, Paper $paper): bool
    {
        return $user->can('papers.manage') && $paper->isEditable();
    }

    public function delete(User $user, Paper $paper): bool
    {
        return $user->can('papers.manage') && $paper->status === Paper::STATUS_DRAFT && ! $paper->exams()->withTrashed()->exists();
    }

    public function submit(User $user, Paper $paper): bool
    {
        return $this->update($user, $paper);
    }

    public function review(User $user, Paper $paper): bool
    {
        return $user->can('papers.approve') && $paper->status === Paper::STATUS_REVIEW;
    }

    public function manageLifecycle(User $user, Paper $paper): bool
    {
        return $user->can('papers.manage') || $user->can('papers.approve');
    }

    public function viewAnswerKeys(User $user, Paper $paper): bool
    {
        return $user->can('papers.keys');
    }

    public function export(User $user, Paper $paper): bool
    {
        return $user->can('papers.export');
    }

    public function import(User $user, ?Paper $paper = null): bool
    {
        return $user->can('papers.import') && $user->can('papers.manage') && (! $paper || $paper->isEditable());
    }
}
