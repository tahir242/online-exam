<?php

namespace App\Support;

use App\Models\User;

/**
 * Staff sidebar navigation, organised by business purpose. Each item declares the permission (or
 * role check) it needs; groups without visible items are hidden.
 */
final class Navigation
{
    /** @return list<array{key: string, label: string, icon: string, items: list<array>}> */
    public static function for(User $u): array
    {
        $can = fn (string ...$p) => collect($p)->contains(fn ($x) => $u->can($x));
        $groups = [
            ['key' => 'overview', 'label' => 'Overview', 'icon' => 'home', 'items' => [
                ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'active' => ['admin.dashboard'], 'icon' => 'home',
                    'show' => $u->hasAnyRole([User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN, User::ROLE_COORDINATOR])],
                ['label' => 'Live monitoring', 'route' => 'monitoring.index', 'active' => ['monitoring.*'], 'icon' => 'signal',
                    'show' => $can('monitoring.all', 'monitoring.assigned')],
                ['label' => 'My invigilation', 'route' => 'invigilator.dashboard', 'active' => ['invigilator.*'], 'icon' => 'eye',
                    'show' => $u->hasRole(User::ROLE_INVIGILATOR)],
            ]],
            ['key' => 'administration', 'label' => 'Administration', 'icon' => 'users', 'items' => [
                ['label' => 'Users', 'route' => 'admin.users.index', 'active' => ['admin.users.*'], 'icon' => 'users', 'show' => $can('users.view')],
                ['label' => 'Roles & permissions', 'route' => 'admin.roles.index', 'active' => ['admin.roles.*'], 'icon' => 'key', 'show' => $can('roles.manage')],
            ]],
            ['key' => 'academic', 'label' => 'Academic management', 'icon' => 'academic-cap', 'items' => [
                ['label' => 'Courses & programs', 'route' => 'admin.courses.index', 'active' => ['admin.courses.*'], 'icon' => 'book', 'show' => $can('academic.manage')],
                ['label' => 'Academic sessions', 'route' => 'admin.sessions.index', 'active' => ['admin.sessions.*'], 'icon' => 'calendar', 'show' => $can('academic.manage')],
                ['label' => 'Groups & batches', 'route' => 'admin.groups.index', 'active' => ['admin.groups.*'], 'icon' => 'user-group', 'show' => $can('academic.manage')],
                ['label' => 'Student enrollments', 'route' => 'admin.enrollments.index', 'active' => ['admin.enrollments.*'], 'icon' => 'identification', 'show' => $can('enrollments.manage')],
            ]],
            ['key' => 'exams', 'label' => 'Examination management', 'icon' => 'document', 'items' => [
                ['label' => 'Examination papers', 'route' => 'admin.papers.index', 'active' => ['admin.papers.*', 'admin.questions.*'], 'icon' => 'document', 'show' => $can('papers.view')],
                ['label' => 'Examinations', 'route' => 'admin.exams.index', 'active' => ['admin.exams.*', 'admin.registrations.index'], 'icon' => 'calendar', 'show' => $can('exams.view')],
                ['label' => 'Registrations', 'route' => 'admin.registrations.overview', 'active' => ['admin.registrations.overview', 'admin.registrations.import*'], 'icon' => 'clipboard', 'show' => $can('registrations.manage')],
                ['label' => 'Examination centers', 'route' => 'admin.centers.index', 'active' => ['admin.centers.*'], 'icon' => 'building', 'show' => $can('centers.manage')],
                ['label' => 'Examination rooms', 'route' => 'admin.rooms.index', 'active' => ['admin.rooms.*'], 'icon' => 'squares', 'show' => $can('centers.manage')],
                ['label' => 'Invigilators', 'route' => 'admin.invigilators.index', 'active' => ['admin.invigilators.*'], 'icon' => 'eye', 'show' => $can('centers.manage')],
            ]],
            ['key' => 'results', 'label' => 'Evaluation & results', 'icon' => 'check-circle', 'items' => [
                ['label' => 'Evaluation', 'route' => 'evaluation.index', 'active' => ['evaluation.*'], 'icon' => 'pencil', 'show' => $can('evaluation.perform')],
                ['label' => 'Result verification', 'route' => 'results.index', 'params' => ['stage' => 'verify'], 'active' => ['results.*'], 'activeQuery' => ['stage' => 'verify'], 'icon' => 'badge-check', 'show' => $can('results.verify', 'results.approve')],
                ['label' => 'Result publication', 'route' => 'results.index', 'params' => ['stage' => 'publish'], 'active' => ['results.*'], 'activeQuery' => ['stage' => 'publish'], 'icon' => 'megaphone', 'show' => $can('results.publish')],
                ['label' => 'All results', 'route' => 'results.index', 'active' => ['results.*'], 'activeQuery' => ['stage' => null], 'icon' => 'check-circle', 'show' => $can('results.view')],
                ['label' => 'Reports', 'route' => 'reports.index', 'active' => ['reports.*'], 'icon' => 'chart', 'show' => $can('reports.view')],
            ]],
            ['key' => 'communication', 'label' => 'Communication', 'icon' => 'megaphone', 'items' => [
                ['label' => 'Announcements', 'route' => 'admin.announcements.index', 'active' => ['admin.announcements.*'], 'icon' => 'megaphone', 'show' => $can('announcements.manage')],
            ]],
            ['key' => 'system', 'label' => 'System configuration', 'icon' => 'cog', 'items' => [
                ['label' => 'General settings', 'route' => 'admin.settings.edit', 'params' => ['general'], 'active' => ['admin.settings.*'], 'activeParam' => 'general', 'icon' => 'cog', 'show' => $can('settings.manage')],
                ['label' => 'Branding', 'route' => 'admin.settings.edit', 'params' => ['branding'], 'active' => ['admin.settings.*'], 'activeParam' => 'branding', 'icon' => 'swatch', 'show' => $can('settings.manage')],
                ['label' => 'Examination defaults', 'route' => 'admin.settings.edit', 'params' => ['exam'], 'active' => ['admin.settings.*'], 'activeParam' => 'exam', 'icon' => 'clock', 'show' => $can('settings.manage')],
                ['label' => 'Email', 'route' => 'admin.settings.edit', 'params' => ['mail'], 'active' => ['admin.settings.*'], 'activeParam' => 'mail', 'icon' => 'mail', 'show' => $can('settings.manage')],
                ['label' => 'Redis', 'route' => 'admin.settings.edit', 'params' => ['redis'], 'active' => ['admin.settings.*'], 'activeParam' => 'redis', 'icon' => 'server', 'show' => $can('settings.manage')],
                ['label' => 'OpenID Connect', 'route' => 'admin.settings.edit', 'params' => ['oidc'], 'active' => ['admin.settings.*'], 'activeParam' => 'oidc', 'icon' => 'lock', 'show' => $can('settings.manage')],
                ['label' => 'AI', 'route' => 'admin.settings.edit', 'params' => ['ai'], 'active' => ['admin.settings.*'], 'activeParam' => 'ai', 'icon' => 'sparkles', 'show' => $can('settings.manage')],
                ['label' => 'System health', 'route' => 'admin.system.health', 'active' => ['admin.system.health'], 'icon' => 'signal', 'show' => $can('system.health')],
                ['label' => 'Artisan commands', 'route' => 'admin.system.commands', 'active' => ['admin.system.commands*'], 'icon' => 'terminal', 'show' => $can('system.artisan')],
                ['label' => 'Audit log', 'route' => 'admin.audit.index', 'active' => ['admin.audit.*'], 'icon' => 'shield', 'show' => $can('audit.view')],
            ]],
        ];

        $request = request();
        $out = [];
        foreach ($groups as $g) {
            $items = [];
            foreach ($g['items'] as $item) {
                if (! $item['show']) {
                    continue;
                }
                $active = $request->routeIs(...$item['active']);
                if ($active && array_key_exists('activeQuery', $item)) {
                    foreach ($item['activeQuery'] as $k => $v) {
                        $active = $active && $request->query($k) === $v;
                    }
                }
                if ($active && isset($item['activeParam'])) {
                    $active = $request->route('group') === $item['activeParam'];
                }
                $items[] = ['label' => $item['label'], 'icon' => $item['icon'], 'active' => $active,
                    'href' => route($item['route'], $item['params'] ?? [])];
            }
            if ($items) {
                $out[] = ['key' => $g['key'], 'label' => $g['label'], 'icon' => $g['icon'], 'items' => $items,
                    'active' => collect($items)->contains('active', true)];
            }
        }

        return $out;
    }
}
