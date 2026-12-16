<?php

/*
|--------------------------------------------------------------------------
| Examination system defaults
|--------------------------------------------------------------------------
|
| Installation-wide defaults. Every value can be overridden in .env and most can later be
| changed at runtime in Settings (stored in the database, which takes precedence).
| Nothing here is specific to one institution.
|
*/

return [

    // Organisation shown in page footers, printed results and e-mails.
    'organization' => env('APP_ORGANIZATION', ''),

    // Time zone used to display and enter dates. Data is always stored in UTC.
    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'UTC'),

    'branding' => [
        'color_primary' => env('BRAND_COLOR_PRIMARY', '#2347A3'),
        'color_primary_dark' => env('BRAND_COLOR_PRIMARY_DARK', '#1B3680'),
        'color_secondary' => env('BRAND_COLOR_SECONDARY', '#0E9F8E'),
        'color_accent' => env('BRAND_COLOR_ACCENT', '#E9EEFB'),
        'color_sidebar' => env('BRAND_COLOR_SIDEBAR', '#0F172A'),
        'color_header' => env('BRAND_COLOR_HEADER', '#FFFFFF'),
    ],

    'exam' => [
        'default_duration_minutes' => (int) env('EXAM_DEFAULT_DURATION', 60),
        'heartbeat_seconds' => (int) env('EXAM_HEARTBEAT_SECONDS', 30),
        // Seconds of grace accepted after the deadline for in-flight autosaves.
        'save_grace_seconds' => (int) env('EXAM_SAVE_GRACE_SECONDS', 10),
        // Camera evidence photos: days kept after the examination ends unless confirmed into an incident.
        'camera_evidence_days' => (int) env('EXAM_CAMERA_EVIDENCE_DAYS', 30),
        // Most evidence photos stored per attempt; alerts beyond this are still logged, without a photo.
        'camera_evidence_max' => (int) env('EXAM_CAMERA_EVIDENCE_MAX', 20),
    ],

    // Question editor image uploads (re-encoded to WebP and stored privately).
    'media' => [
        'max_upload_kb' => (int) env('MEDIA_MAX_UPLOAD_KB', 5120),
        'max_width' => (int) env('MEDIA_MAX_WIDTH', 1600),
    ],
];
