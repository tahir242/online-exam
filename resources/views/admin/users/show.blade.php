@php
    use App\Models\StudentEnrollment;
    use App\Models\StudentProfile;
    use App\Support\Format;
    $roleLabels = \App\Support\Permissions::roleLabels();
    $profile = $user->profile;
@endphp
<x-layouts.app :title="$user->name">
    <x-page-header :title="$user->name" :back="route('admin.users.index')" back-label="Users">
        <x-slot:meta>
            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                <span class="badge-brand">{{ $roleLabels[$user->roles->first()?->name] ?? 'No role' }}</span>
                <span class="font-mono">{{ $user->username }}</span>
                @if ($profile?->registration_no)<span>· Reg. {{ $profile->registration_no }}</span>@endif
                <span class="{{ $user->is_active ? 'badge-green' : 'badge-slate' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span>
            </div>
        </x-slot:meta>
        <x-slot:actions>
            @can('update', $user)
                <a href="{{ route('admin.users.edit', $user) }}" class="btn-secondary"><x-icon name="pencil" class="size-4" /> Edit account</a>
                <form method="POST" action="{{ route('admin.users.reset-password', $user) }}" x-data x-confirm="Reset this user's password?">@csrf<button class="btn-secondary"><x-icon name="key" class="size-4" /> Reset password</button></form>
                @can('toggle', $user)
                    <form method="POST" action="{{ route('admin.users.toggle', $user) }}" x-data x-confirm="{{ $user->is_active ? 'Deactivate this account? The user is signed out.' : 'Activate this account?' }}">
                        @csrf<button class="{{ $user->is_active ? 'btn-ghost text-red-700' : 'btn-success' }}">{{ $user->is_active ? 'Deactivate' : 'Activate' }}</button>
                    </form>
                @endcan
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('temporary_password'))
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4" x-data="{ reveal: false }">
            <p class="text-sm font-semibold text-amber-900">Temporary password (shown once)</p>
            <p class="mt-1 font-mono text-lg" x-text="reveal ? @js(session('temporary_password')) : '••••••••••••'"></p>
            <button type="button" class="btn-ghost btn-sm mt-1" @click="reveal = !reveal" x-text="reveal ? 'Hide' : 'Reveal'"></button>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <div class="card card-body flex flex-wrap items-center gap-5">
                <x-avatar :user="$user" size="xl" />
                <div class="min-w-48 flex-1 space-y-2">
                    <p class="text-sm text-slate-500">{{ $user->isStudent() ? 'Identity photo, shown to invigilators and on result cards.' : 'Profile photo.' }}</p>
                    @can('update', $user)
                        <form method="POST" action="{{ route('admin.users.photo.update', $user) }}" enctype="multipart/form-data" x-data="photoCheck(@js(asset('vendor/mediapipe')))" class="space-y-3">
                            @csrf
                            <label class="btn-secondary btn-sm cursor-pointer" :class="busy && 'pointer-events-none opacity-60'"><x-icon name="upload" class="size-4" />
                                <span x-text="busy ? 'Checking photo…' : @js($user->avatar_path ? 'Replace photo' : 'Upload photo')">{{ $user->avatar_path ? 'Replace photo' : 'Upload photo' }}</span>
                                <input type="file" name="photo" x-ref="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="check()"></label>
                            {{-- Shown when the on-device face check finds a problem. The photo never leaves the browser for this check. --}}
                            <div x-show="result" x-cloak class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="alert">
                                <p class="font-medium" x-text="result?.message"></p>
                                <img x-show="preview" :src="preview" alt="Suggested crop" class="mt-3 size-32 rounded-lg object-cover ring-1 ring-amber-200">
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" x-show="preview" class="btn-primary btn-sm" @click="useCrop()">Use cropped photo</button>
                                    <button type="button" class="btn-secondary btn-sm" @click="uploadAnyway()">Upload original anyway</button>
                                    <button type="button" class="btn-ghost btn-sm" @click="cancel()">Choose another</button>
                                </div>
                            </div>
                        </form>
                        @if ($user->avatar_path)
                            <form method="POST" action="{{ route('admin.users.photo.destroy', $user) }}" x-data x-confirm="Remove this photo?">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-red-700">Remove</button></form>
                        @endif
                        @error('photo')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                        <p class="help">JPG, PNG or WebP up to 4 MB. Stored privately; location data is removed.</p>
                    @endcan
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Account</h2></div>
                <dl class="divide-y divide-line text-sm">
                    @foreach (['Email' => $user->email, 'Phone' => $user->phone, 'Type' => \App\Models\User::TYPES[$user->user_type] ?? $user->user_type,
                        'Sign-in' => $user->oidc_subject ? 'Single sign-on linked' : 'Local password',
                        'Last sign-in' => $user->last_login_at ? Format::dateTime($user->last_login_at).' · '.$user->last_login_ip : 'Never',
                        'Created' => Format::dateTime($user->created_at)] as $k => $v)
                        <div class="flex justify-between gap-3 px-6 py-2.5"><dt class="text-slate-500">{{ $k }}</dt><dd class="text-right font-medium">{{ $v ?: '—' }}</dd></div>
                    @endforeach
                </dl>
            </div>

            @if ($user->isStudent())
                <div class="card" x-data="{ editing: {{ $errors->hasAny(['registration_no', 'gender', 'date_of_birth', 'guardian_name', 'guardian_phone', 'national_id', 'address', 'notes']) ? 'true' : 'false' }} }">
                    <div class="card-header">
                        <h2 class="card-title">Student profile</h2>
                        @can('enrollments.manage')<button type="button" class="link text-sm" @click="editing = !editing" x-text="editing ? 'Cancel' : 'Edit'"></button>@endcan
                    </div>
                    <dl x-show="!editing" class="divide-y divide-line text-sm">
                        @foreach (['Registration no.' => $profile?->registration_no, 'Gender' => StudentProfile::GENDERS[$profile?->gender] ?? null,
                            'Date of birth' => Format::date($profile?->date_of_birth), 'National ID' => $profile?->national_id,
                            'Guardian' => trim(($profile?->guardian_name ?? '').' '.($profile?->guardian_phone ?? '')), 'Address' => $profile?->address, 'Notes' => $profile?->notes] as $k => $v)
                            <div class="flex justify-between gap-3 px-6 py-2.5"><dt class="text-slate-500">{{ $k }}</dt><dd class="text-right font-medium">{{ $v ?: '—' }}</dd></div>
                        @endforeach
                    </dl>
                    @can('enrollments.manage')
                        <form x-show="editing" x-cloak method="POST" action="{{ route('admin.users.profile.update', $user) }}" class="card-body space-y-3">
                            @csrf @method('PUT')
                            <x-input name="registration_no" label="Registration no." :value="$profile?->registration_no" maxlength="50" />
                            <div class="grid grid-cols-2 gap-3">
                                <x-select name="gender" label="Gender" :options="StudentProfile::GENDERS" :value="$profile?->gender" placeholder="—" />
                                <x-input name="date_of_birth" type="date" label="Date of birth" :value="$profile?->date_of_birth?->toDateString()" />
                            </div>
                            <x-input name="national_id" label="National ID" :value="$profile?->national_id" maxlength="50" />
                            <div class="grid grid-cols-2 gap-3">
                                <x-input name="guardian_name" label="Guardian" :value="$profile?->guardian_name" maxlength="150" />
                                <x-input name="guardian_phone" label="Guardian phone" :value="$profile?->guardian_phone" maxlength="30" />
                            </div>
                            <x-textarea name="address" label="Address" :value="$profile?->address" rows="2" />
                            <x-textarea name="notes" label="Notes" :value="$profile?->notes" rows="2" />
                            <button class="btn-primary w-full"><x-icon name="check" class="size-4" /> Save profile</button>
                        </form>
                    @endcan
                </div>
            @endif

            @if ($centers->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Examination centres</h2></div>
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($centers as $c)<li class="px-6 py-2.5">{{ $c->name }} <span class="text-xs text-slate-500">{{ $c->pivot->role ?? '' }}</span></li>@endforeach
                    </ul>
                </div>
            @endif
        </div>

        <div class="space-y-6 lg:col-span-2">
            @if ($user->isStudent())
                <div class="card overflow-hidden">
                    <div class="card-header">
                        <h2 class="card-title">Enrollments</h2>
                        @can('enrollments.manage')
                            <button type="button" class="btn-secondary btn-sm" @click="$dispatch('open-modal', 'enroll-user')"><x-icon name="plus" class="size-4" /> Enroll</button>
                        @endcan
                    </div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Course</th><th>Session</th><th>Group</th><th>Status</th><th>Period</th></tr></thead>
                            <tbody>
                            @forelse ($enrollments as $e)
                                <tr class="{{ $e->status === 'active' ? '' : 'text-slate-500' }}">
                                    <td><span class="font-mono text-xs">{{ $e->course?->code }}</span> {{ $e->course?->name }}</td>
                                    <td>{{ $e->academicSession?->name }}</td>
                                    <td>{{ $e->group?->name ?? '—' }}</td>
                                    <td><span class="{{ $e->status === 'active' ? 'badge-green' : 'badge-slate' }}">{{ StudentEnrollment::STATUSES[$e->status] ?? $e->status }}</span></td>
                                    <td class="text-xs whitespace-nowrap">{{ Format::date($e->enrolled_on) }} – {{ $e->ended_on ? Format::date($e->ended_on) : 'now' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><x-empty title="Not enrolled in any course" icon="academic-cap" /></td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card overflow-hidden">
                    <div class="card-header"><h2 class="card-title">Examinations</h2></div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Examination</th><th>Date</th><th>Registration</th><th>Attempt</th><th class="text-right">Score</th></tr></thead>
                            <tbody>
                            @php($attemptsByExam = $attempts->keyBy('exam_id'))
                            @forelse ($registrations as $r)
                                @php($a = $attemptsByExam[$r->exam_id] ?? null)
                                <tr>
                                    <td>{{ $r->exam?->title }}</td>
                                    <td class="text-xs whitespace-nowrap">{{ Format::dateTime($r->exam?->starts_at) }}</td>
                                    <td><span class="badge-gray">{{ \App\Models\ExamRegistration::STATUSES[$r->status] ?? $r->status }}</span></td>
                                    <td>
                                        @if ($a)
                                            @can('results.view')<a class="link" href="{{ route('results.attempt', $a) }}">{{ str_replace('_', ' ', ucfirst($a->status)) }}</a>@else{{ str_replace('_', ' ', ucfirst($a->status)) }}@endcan
                                        @else — @endif
                                    </td>
                                    <td class="num text-right">{{ $a && $a->score !== null ? Format::marks($a->score).' / '.Format::marks($a->max_score) : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><x-empty title="Not registered for any examination" icon="calendar" /></td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h2 class="card-title">Recent activity</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @forelse ($activity as $log)
                        <li class="flex justify-between gap-3 px-6 py-2.5"><span><span class="font-medium">{{ $log->event }}</span> {{ $log->description }}</span><span class="text-xs whitespace-nowrap text-slate-500">{{ Format::dateTime($log->created_at) }} · {{ $log->ip_address }}</span></li>
                    @empty
                        <li><x-empty title="No activity recorded" icon="list" /></li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    @if ($user->isStudent())
        @can('enrollments.manage')
            <x-modal name="enroll-user" title="Enroll {{ $user->name }}">
                <form method="POST" action="{{ route('admin.enrollments.store') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="student" value="{{ $user->username }}">
                    @include('admin.academic.partials.placement', [
                        'prefix' => 'user',
                        'courses' => App\Models\Course::where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()]),
                        'sessions' => App\Models\AcademicSession::orderByDesc('starts_on')->pluck('name', 'id'),
                        'groups' => App\Models\StudentGroup::with('academicSession')->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($g) => [$g->id => $g->label()]),
                        'current' => App\Models\AcademicSession::current(),
                    ])
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn-secondary" @click="show = false">Cancel</button>
                        <button class="btn-primary"><x-icon name="check" class="size-4" /> Enroll</button>
                    </div>
                </form>
            </x-modal>
        @endcan
    @endif
</x-layouts.app>
