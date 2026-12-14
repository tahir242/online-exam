<?php

namespace App\Support;

use App\Models\User;

/** Single source of truth for permissions and default role assignments. */
final class Permissions
{
    public const ALL = [
        'users.view' => 'View users',
        'users.manage' => 'Create, edit and deactivate users',
        'users.import' => 'Import users from Excel',
        'users.export' => 'Export users to Excel',
        'roles.manage' => 'Assign roles and permissions',
        'academic.manage' => 'Manage courses, academic sessions and groups',
        'enrollments.manage' => 'Manage student profiles and enrollments',
        'centers.manage' => 'Manage examination centers, rooms and invigilator assignments',
        'papers.view' => 'View examination papers',
        'papers.manage' => 'Create and edit examination papers and their questions',
        'papers.approve' => 'Review, approve or return examination papers',
        'papers.keys' => 'View and export answer keys',
        'papers.import' => 'Import papers from Excel',
        'papers.export' => 'Export papers to Excel',
        'exams.view' => 'View examination schedules',
        'exams.manage' => 'Create and edit examination schedules',
        'registrations.manage' => 'Register students for examinations',
        'monitoring.all' => 'Monitor all running examinations',
        'monitoring.assigned' => 'Monitor examinations assigned as invigilator',
        'incidents.manage' => 'Record examination incidents',
        'evaluation.perform' => 'Evaluate subjective answers',
        'evaluation.moderate' => 'Moderate evaluations of other examiners',
        'results.view' => 'View results',
        'results.verify' => 'Verify results',
        'results.approve' => 'Approve results',
        'results.publish' => 'Publish and withhold results',
        'reports.view' => 'View and export reports',
        'announcements.manage' => 'Manage announcements',
        'settings.manage' => 'Manage application settings',
        'system.health' => 'View system health',
        'system.artisan' => 'Run maintenance commands',
        'audit.view' => 'View audit log',
    ];

    public static function roles(): array
    {
        $all = array_keys(self::ALL);

        return [
            User::ROLE_SUPER_ADMIN => $all,
            User::ROLE_ADMIN => array_values(array_diff($all, ['system.artisan'])),
            User::ROLE_COORDINATOR => ['users.view', 'users.manage', 'users.import', 'users.export', 'academic.manage',
                'enrollments.manage', 'centers.manage', 'papers.view', 'papers.manage', 'papers.keys', 'papers.import',
                'papers.export', 'exams.view', 'exams.manage', 'registrations.manage', 'monitoring.all', 'incidents.manage',
                'results.view', 'results.verify', 'reports.view', 'announcements.manage'],
            // No results.view: it opens every examination's results. Examiners reach the attempts of
            // examinations they are assigned to through marking (ExamAttemptPolicy::viewStaff).
            User::ROLE_EXAMINER => ['papers.view', 'papers.keys', 'evaluation.perform'],
            User::ROLE_INVIGILATOR => ['monitoring.assigned', 'incidents.manage'],
            User::ROLE_STUDENT => [],
        ];
    }

    /**
     * Seniority of each role. Staff may only manage accounts, and assign roles, below their own rank;
     * holders of roles.manage may also manage their peers. Only a super administrator manages everyone.
     */
    public const RANKS = [
        User::ROLE_SUPER_ADMIN => 100,
        User::ROLE_ADMIN => 80,
        User::ROLE_COORDINATOR => 60,
        User::ROLE_EXAMINER => 40,
        User::ROLE_INVIGILATOR => 40,
        User::ROLE_STUDENT => 10,
    ];

    /** The rank of a user's most senior role (0 for an account without a role). */
    public static function rankOf(User $user): int
    {
        return (int) $user->getRoleNames()->map(fn ($r) => self::RANKS[$r] ?? 0)->max();
    }

    /** Whether $actor may change, reset, deactivate or re-role $target. */
    public static function canManageUser(User $actor, User $target): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }
        if ($target->isSuperAdmin()) {
            return false;
        }
        $mine = self::rankOf($actor);
        $theirs = self::rankOf($target);

        return $theirs < $mine || ($theirs === $mine && $actor->can('roles.manage'));
    }

    /** Roles $actor may give to an account: below their own rank, or equal with roles.manage. */
    public static function assignableRoles(User $actor): array
    {
        $labels = self::roleLabels();
        if ($actor->isSuperAdmin()) {
            return $labels;
        }
        $mine = self::rankOf($actor);
        $peers = $actor->can('roles.manage');

        return array_filter($labels, fn ($label, $role) => $role !== User::ROLE_SUPER_ADMIN
            && (self::RANKS[$role] < $mine || ($peers && self::RANKS[$role] === $mine)), ARRAY_FILTER_USE_BOTH);
    }

    public static function roleLabels(): array
    {
        return [
            User::ROLE_SUPER_ADMIN => 'Super administrator',
            User::ROLE_ADMIN => 'Administrator',
            User::ROLE_COORDINATOR => 'Examination coordinator',
            User::ROLE_EXAMINER => 'Examiner',
            User::ROLE_INVIGILATOR => 'Invigilator',
            User::ROLE_STUDENT => 'Student',
        ];
    }
}
