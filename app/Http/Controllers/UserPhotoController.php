<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ImageProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Identity photographs. They are private files: only the person, staff who can view users,
 * invigilators (to check identity at an examination) and result staff can see them.
 */
class UserPhotoController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function show(Request $request, User $user): Response
    {
        $viewer = $request->user();
        abort_unless($viewer->id === $user->id || $viewer->canAny(['users.view', 'monitoring.all', 'monitoring.assigned', 'results.view']), 403);
        abort_unless($user->avatar_path && Storage::disk('local')->exists($user->avatar_path), 404);

        return Storage::disk('local')->response($user->avatar_path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400', // never stored by shared caches
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        $request->validate(['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=80,min_height=80,max_width=8000,max_height=8000']],
            ['photo.dimensions' => 'The photo must be at least 80 × 80 pixels.']);
        try {
            $jpeg = ImageProcessor::toJpeg($request->file('photo')->getRealPath());
        } catch (Throwable) {
            return back()->withErrors(['photo' => 'The photo could not be read. Upload a JPG, PNG or WebP image.']);
        }
        $old = $user->avatar_path;
        $path = 'photos/'.$user->id.'-'.Str::random(12).'.jpg'; // a new name for every upload busts browser caches
        Storage::disk('local')->put($path, $jpeg);
        $user->forceFill(['avatar_path' => $path])->save();
        if ($old && $old !== $path) {
            Storage::disk('local')->delete($old);
        }
        $this->audit->log('user.photo_updated', $user);

        return back()->with('success', 'Photo updated.');
    }

    public function destroy(User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        if ($user->avatar_path) {
            Storage::disk('local')->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
            $this->audit->log('user.photo_removed', $user);
        }

        return back()->with('success', 'Photo removed.');
    }
}
