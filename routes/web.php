<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\OidcController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BrandingAssetController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\InvigilatorController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\ResultVerificationController;
use App\Http\Controllers\Student;
use App\Http\Controllers\TransferDownloadController;
use App\Http\Controllers\UserPhotoController;
use App\Livewire\Papers\QuestionEditor;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/', fn () => Auth::check() ? redirect()->route(Auth::user()->homeRoute()) : redirect()->route('login'))->name('home');
Route::get('/branding/{asset}', BrandingAssetController::class)->whereIn('asset', ['logo', 'login_logo', 'favicon', 'login_background'])->name('branding.asset');

// Public verification of a published result by its printed code (shows minimal information only).
// Web app manifest: name and colours follow the configured branding.
Route::get('/manifest.webmanifest', function (SettingsService $settings) {
    $brand = $settings->group('branding');

    return response()->json([
        'name' => config('app.name'), 'short_name' => Str::limit(config('app.name'), 12, ''),
        'start_url' => '/', 'display' => 'standalone', 'background_color' => '#ffffff', 'theme_color' => $brand['color_primary'],
        'icons' => [
            ['src' => asset('android-chrome-192x192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
            ['src' => asset('android-chrome-512x512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
})->name('manifest');
Route::get('/verify', [ResultVerificationController::class, 'show'])->middleware('throttle:30,1')->name('results.verify');

// ---------------------------------------------------------------- Guests (no self-registration by design)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
    Route::get('/auth/oidc/redirect', [OidcController::class, 'redirect'])->name('auth.oidc.redirect');
    Route::get('/auth/oidc/callback', [OidcController::class, 'callback'])->name('auth.oidc.callback');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// ---------------------------------------------------------------- Authenticated
Route::middleware(['auth', 'active', 'password.change', 'app.maintenance'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    // Images embedded in question content (any signed-in user; file names are unguessable).
    Route::get('/media/{path}', [MediaController::class, 'show'])->where('path', 'media/[0-9]{4}/[0-9]{2}/[a-z0-9]{40}\.webp')->name('media.show');
    Route::post('/admin/media', [MediaController::class, 'upload'])->middleware(['can:papers.manage', 'throttle:60,1'])->name('media.upload');

    // ------------------------------------------------------------ Students
    Route::middleware('role:student')->prefix('student')->name('student.')->group(function () {
        Route::get('/', [Student\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/exams', [Student\DashboardController::class, 'exams'])->name('exams');
        Route::get('/exams/{exam}/status', [Student\DashboardController::class, 'status'])->name('exam.status');
        Route::get('/exams/{exam}', [Student\ExamController::class, 'show'])->name('exam.show');
        Route::post('/exams/{exam}/start', [Student\ExamController::class, 'start'])->name('exam.start');
        Route::get('/results', [Student\ResultController::class, 'index'])->name('results');
        Route::get('/results/{attempt}', [Student\ResultController::class, 'show'])->name('results.show');
        Route::get('/results/{attempt}/answers', [Student\ResultController::class, 'script'])->name('results.script');
    });

    // Exam engine (student, distraction-free). JSON endpoints are throttled per user.
    Route::middleware('role:student')->prefix('attempt/{attempt}')->name('attempt.')->group(function () {
        Route::get('/', [Student\AttemptController::class, 'take'])->name('take');
        Route::get('/finished', [Student\AttemptController::class, 'finished'])->name('finished');
        Route::get('/questions/{attemptQuestion}/attachment', [Student\AttemptController::class, 'attachment'])->name('attachment');
        Route::middleware('throttle:exam')->group(function () {
            Route::get('/state', [Student\AttemptController::class, 'state'])->name('state');
            Route::post('/answers', [Student\AttemptController::class, 'save'])->name('save');
            Route::post('/events', [Student\AttemptController::class, 'event'])->name('event');
            Route::post('/snapshots', [Student\AttemptController::class, 'snapshot'])->name('snapshot');
            Route::post('/heartbeat', [Student\AttemptController::class, 'heartbeat'])->name('heartbeat');
            Route::post('/submit', [Student\AttemptController::class, 'submit'])->name('submit');
        });
    });

    // ------------------------------------------------------------ Staff
    Route::middleware('role:super-admin|admin|coordinator')->get('/admin', [Admin\DashboardController::class, 'index'])->name('admin.dashboard');

    Route::get('users/{user}/photo', [UserPhotoController::class, 'show'])->name('users.photo');

    Route::prefix('admin')->name('admin.')->group(function () {
        // ---- Administration
        Route::middleware('can:users.export')->get('users/export', [Admin\UserTransferController::class, 'export'])->name('users.export');
        Route::middleware('can:users.import')->group(function () {
            Route::get('users/import', [Admin\UserTransferController::class, 'create'])->name('users.import');
            Route::get('users/import/template', [Admin\UserTransferController::class, 'template'])->name('users.import.template');
            Route::post('users/import', [Admin\UserTransferController::class, 'upload'])->name('users.import.upload');
            Route::get('users/import/{transfer}', [Admin\UserTransferController::class, 'preview'])->name('users.import.preview');
            Route::post('users/import/{transfer}', [Admin\UserTransferController::class, 'process'])->name('users.import.process');
        });
        Route::middleware('can:users.manage')->group(function () {
            Route::post('users/bulk', [Admin\UserController::class, 'bulk'])->name('users.bulk');
            Route::post('users/{user}/toggle', [Admin\UserController::class, 'toggle'])->name('users.toggle');
            Route::post('users/{user}/reset-password', [Admin\UserController::class, 'resetPassword'])->name('users.reset-password');
            Route::post('users/{user}/photo', [UserPhotoController::class, 'update'])->name('users.photo.update');
            Route::delete('users/{user}/photo', [UserPhotoController::class, 'destroy'])->name('users.photo.destroy');
        });
        Route::middleware('can:enrollments.manage')->put('users/{user}/profile', [Admin\StudentProfileController::class, 'update'])->name('users.profile.update');
        Route::resource('users', Admin\UserController::class)->except('destroy');
        Route::middleware('can:roles.manage')->group(function () {
            Route::get('roles', [Admin\RoleController::class, 'index'])->name('roles.index');
            Route::put('roles/{role}', [Admin\RoleController::class, 'update'])->name('roles.update');
        });

        // ---- Academic management
        Route::middleware('can:academic.manage')->group(function () {
            Route::resource('courses', Admin\CourseController::class)->except(['create', 'edit']);
            Route::resource('sessions', Admin\AcademicSessionController::class)->except(['create', 'edit', 'show'])->parameters(['sessions' => 'session']);
            Route::post('sessions/{session}/current', [Admin\AcademicSessionController::class, 'makeCurrent'])->name('sessions.current');
            Route::resource('groups', Admin\StudentGroupController::class)->except(['create', 'edit', 'show']);
        });
        Route::middleware('can:enrollments.manage')->controller(Admin\EnrollmentController::class)->prefix('enrollments')->name('enrollments.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('bulk', 'bulk')->name('bulk');
            Route::put('{enrollment}', 'update')->name('update');
            Route::delete('{enrollment}', 'destroy')->name('destroy');
            Route::get('export', 'export')->name('export');
        });

        // ---- Examination papers (the core of the system)
        Route::controller(Admin\PaperTransferController::class)->prefix('papers')->name('papers.')->group(function () {
            Route::get('import/template', 'template')->name('import.template');
            Route::get('import', 'create')->name('import');
            Route::post('import', 'upload')->name('import.upload');
            Route::get('import/{transfer}', 'preview')->name('import.preview');
            Route::post('import/{transfer}', 'process')->name('import.process');
            Route::get('{paper}/export/{variant}', 'export')->whereIn('variant', ['complete', 'questions', 'answer_key', 'marks'])->name('export');
        });
        Route::controller(Admin\PaperGenerationController::class)->prefix('papers/ai')->name('papers.ai.')->group(function () {
            Route::get('/', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::post('plans', 'plan')->middleware('throttle:10,1')->name('plan');
            Route::get('plans/{plan}', 'planStatus')->whereUuid('plan')->name('plan.status');
            Route::get('{draft}', 'show')->name('show');
            Route::get('{draft}/status', 'status')->name('status');
            Route::post('{draft}/resume', 'resume')->middleware('throttle:10,1')->name('resume');
            Route::post('{draft}/apply', 'apply')->name('apply');
            Route::delete('{draft}', 'destroy')->name('destroy');
        });
        Route::resource('papers', Admin\PaperController::class);
        Route::controller(Admin\PaperWorkflowController::class)->prefix('papers/{paper}')->name('papers.')->group(function () {
            Route::get('preview', 'preview')->name('preview');
            Route::post('submit', 'submit')->name('submit');
            Route::post('approve', 'approve')->name('approve');
            Route::post('return', 'returnToDraft')->name('return');
            Route::post('archive', 'archive')->name('archive');
            Route::post('restore', 'restore')->name('restore');
            Route::post('new-version', 'newVersion')->name('new-version');
            Route::post('duplicate', 'duplicate')->name('duplicate');
        });
        Route::controller(Admin\PaperSectionController::class)->prefix('papers/{paper}/sections')->name('papers.sections.')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('{section}', 'update')->name('update');
            Route::delete('{section}', 'destroy')->name('destroy');
        });
        Route::get('papers/{paper}/questions/create', QuestionEditor::class)->name('papers.questions.create');
        Route::get('papers/{paper}/questions/{question}/edit', QuestionEditor::class)->name('papers.questions.edit');

        // ---- Examinations, staff and registrations
        Route::resource('exams', Admin\ExamController::class);
        Route::post('exams/{exam}/cancel', [Admin\ExamController::class, 'cancel'])->name('exams.cancel');
        Route::post('exams/{exam}/staff', [Admin\ExamController::class, 'addStaff'])->name('exams.staff.add');
        Route::delete('exams/{exam}/staff/{user}/{role}', [Admin\ExamController::class, 'removeStaff'])->name('exams.staff.remove');
        Route::middleware('can:registrations.manage')->get('registrations', [Admin\RegistrationController::class, 'overview'])->name('registrations.overview');
        Route::controller(Admin\RegistrationController::class)->prefix('exams/{exam}/registrations')->name('registrations.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('bulk', 'bulk')->name('bulk');
            Route::put('{registration}', 'update')->name('update');
            Route::post('{registration}/approve', 'approve')->name('approve');
            Route::post('{registration}/cancel', 'cancel')->name('cancel');
            Route::post('{registration}/restore', 'restore')->name('restore');
            Route::get('export', 'export')->name('export');
        });
        Route::controller(Admin\RegistrationTransferController::class)->middleware('can:registrations.manage')->prefix('registrations/import')->name('registrations.import')->group(function () {
            Route::get('/', 'create');
            Route::get('template', 'template')->name('.template');
            Route::post('/', 'upload')->name('.upload');
            Route::get('{transfer}', 'preview')->name('.preview');
            Route::post('{transfer}', 'process')->name('.process');
        });

        // ---- Centers, rooms, invigilators
        Route::middleware('can:centers.manage')->group(function () {
            Route::resource('centers', Admin\ExamCenterController::class)->except(['create', 'edit']);
            Route::post('centers/{center}/rooms', [Admin\ExamCenterController::class, 'storeRoom'])->name('centers.rooms.store');
            Route::put('rooms/{room}', [Admin\ExamCenterController::class, 'updateRoom'])->name('rooms.update');
            Route::delete('rooms/{room}', [Admin\ExamCenterController::class, 'destroyRoom'])->name('rooms.destroy');
            Route::post('centers/{center}/staff', [Admin\ExamCenterController::class, 'attachStaff'])->name('centers.staff.attach');
            Route::delete('centers/{center}/staff/{user}', [Admin\ExamCenterController::class, 'detachStaff'])->name('centers.staff.detach');
            Route::get('rooms', [Admin\ExamCenterController::class, 'rooms'])->name('rooms.index');
            Route::get('invigilators', [Admin\ExamCenterController::class, 'invigilators'])->name('invigilators.index');
        });

        Route::middleware('can:announcements.manage')->resource('announcements', Admin\AnnouncementController::class)->except(['show', 'create']);

        // ---- System configuration
        Route::middleware('can:settings.manage')->group(function () {
            Route::get('settings/{group}', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('settings/{group}', [Admin\SettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/mail/test', [Admin\SettingsController::class, 'testMail'])->name('settings.mail.test');
            Route::post('settings/redis/test', [Admin\SettingsController::class, 'testRedis'])->name('settings.redis.test');
            Route::post('settings/oidc/test', [Admin\SettingsController::class, 'testOidc'])->name('settings.oidc.test');
            Route::put('settings/ai/providers/{provider:key}', [Admin\AiProviderController::class, 'update'])->name('settings.ai.update');
            Route::post('settings/ai/providers/{provider:key}/test', [Admin\AiProviderController::class, 'test'])->middleware('throttle:20,1')->name('settings.ai.test');
        });
        Route::middleware('can:system.health')->get('system/health', [Admin\SystemController::class, 'health'])->name('system.health');
        Route::middleware('can:system.artisan')->group(function () {
            Route::get('system/commands', [Admin\SystemController::class, 'commands'])->name('system.commands');
            Route::post('system/commands', [Admin\SystemController::class, 'run'])->name('system.commands.run');
        });
        Route::middleware('can:audit.view')->get('audit', [Admin\AuditController::class, 'index'])->name('audit.index');
    });

    // Monitoring (admins: all exams, invigilators: assigned exams – enforced in controller/policy)
    Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring.index');
    Route::get('/monitoring/exams/{exam}', [MonitoringController::class, 'exam'])->name('monitoring.exam');
    Route::get('/monitoring/attempts/{attempt}', [MonitoringController::class, 'attempt'])->name('monitoring.attempt');
    Route::get('/monitoring/snapshots/{snapshot}', [MonitoringController::class, 'snapshot'])->name('monitoring.snapshot');
    Route::get('/monitoring/snapshots/{snapshot}/thumbnail', [MonitoringController::class, 'thumbnail'])->name('monitoring.snapshot.thumbnail');
    Route::post('/monitoring/snapshots/{snapshot}/review', [MonitoringController::class, 'reviewSnapshot'])->name('monitoring.snapshot.review');
    Route::post('/monitoring/exams/{exam}/incidents', [MonitoringController::class, 'incident'])->name('monitoring.incident');
    Route::post('/monitoring/attempts/{attempt}/terminate', [MonitoringController::class, 'terminate'])->name('monitoring.terminate');
    Route::post('/monitoring/attempts/{attempt}/extend', [MonitoringController::class, 'extend'])->name('monitoring.extend');
    Route::post('/monitoring/attempts/{attempt}/reopen', [MonitoringController::class, 'reopen'])->name('monitoring.reopen');
    Route::get('/invigilator', [InvigilatorController::class, 'index'])->middleware('role:invigilator')->name('invigilator.dashboard');

    // Evaluation
    Route::middleware('can:evaluation.perform')->controller(EvaluationController::class)->prefix('evaluation')->name('evaluation.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/exams/{exam}', 'exam')->name('exam');
        Route::get('/attempts/{attempt}', 'attempt')->name('attempt');
        Route::put('/answers/{attemptQuestion}', 'mark')->name('mark');
        // AI suggestions only prepare marks; examiners save them through evaluation.mark.
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/exams/{exam}/suggestions', 'suggestForExam')->name('suggest.exam');
            Route::post('/attempts/{attempt}/suggestions', 'suggestForAttempt')->name('suggest.attempt');
            Route::post('/answers/{attemptQuestion}/suggestions', 'suggestForAnswer')->name('suggest.answer');
        });
        Route::post('/suggestions/{suggestion}/dismiss', 'dismissSuggestion')->name('suggestions.dismiss');
    });

    // Results
    Route::middleware('can:results.view')->controller(ResultController::class)->prefix('results')->name('results.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/exams/{exam}', 'exam')->name('exam');
        Route::get('/exams/{exam}/export', 'export')->name('export');
        Route::post('/exams/{exam}/action', 'bulkAction')->name('bulk');
        Route::post('/exams/{exam}/recalculate', 'recalculate')->name('recalculate');
        Route::get('/attempts/{attempt}', 'attempt')->name('attempt');
        Route::post('/attempts/{attempt}/action', 'action')->name('action');
    });

    // Reports
    Route::middleware('can:reports.view')->controller(ReportController::class)->prefix('reports')->name('reports.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{report}', 'show')->name('show');
        Route::post('/{report}/export', 'export')->name('export');
        Route::get('/downloads/{transfer}', 'download')->name('download');
    });
});

// Download of an import's failed-rows workbook or a generated export (owner or super administrator only).
Route::middleware(['auth', 'active'])->get('/transfers/{transfer}/download', TransferDownloadController::class)->name('transfers.download');
