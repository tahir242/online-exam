<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\AuditLogger;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request, ?Announcement $editing = null): View
    {
        return view('admin.announcements.index', [
            'announcements' => Announcement::latest('id')->paginate(20),
            'editing' => $editing ?? new Announcement(['audience' => 'all', 'published_at' => now()]),
        ]);
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', 'in:all,students,staff'],
            'published_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:published_at'],
        ]);
        $d['published_at'] = Format::parseLocal($d['published_at'] ?? null);
        $d['expires_at'] = Format::parseLocal($d['expires_at'] ?? null);

        return $d;
    }

    public function store(Request $request): RedirectResponse
    {
        $a = Announcement::create($this->validated($request) + ['created_by' => $request->user()->id]);
        $this->audit->log('announcement.created', $a, [], $a->only(['title', 'audience']));

        return redirect()->route('admin.announcements.index')->with('success', $a->published_at ? 'Announcement saved.' : 'Announcement saved as draft (no publish time).');
    }

    public function edit(Request $request, Announcement $announcement): View
    {
        return $this->index($request, $announcement);
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->validated($request));
        $this->audit->log('announcement.updated', $announcement, [], $announcement->only(['title', 'audience']));

        return redirect()->route('admin.announcements.index')->with('success', 'Announcement updated.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();
        $this->audit->log('announcement.deleted', $announcement, $announcement->only(['title']));

        return redirect()->route('admin.announcements.index')->with('success', 'Announcement deleted.');
    }
}
