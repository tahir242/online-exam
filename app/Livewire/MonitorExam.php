<?php

namespace App\Livewire;

use App\Models\Exam;
use App\Services\Monitoring\MonitoringService;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Live candidate board. Polls every 10 seconds; each poll reads the shared cached snapshot
 * (rebuilt at most every few seconds per exam), so polling cost does not grow with viewers.
 */
class MonitorExam extends Component
{
    public int $examId;

    public string $filter = 'all';

    public string $search = '';

    public ?int $roomId = null;

    public function mount(Exam $exam): void
    {
        Gate::authorize('monitor', $exam);
        $this->examId = $exam->id;
        // Invigilators assigned to one room see that room first.
        $this->roomId = $exam->staff()->where('users.id', auth()->id())->wherePivot('role', 'invigilator')->first()?->pivot->exam_room_id;
    }

    public function render(MonitoringService $monitoring)
    {
        $exam = Exam::findOrFail($this->examId);
        Gate::authorize('monitor', $exam);
        $snap = $monitoring->snapshot($exam);
        $rows = collect($snap['rows'])
            ->when($this->roomId, fn ($c) => $c->where('room_id', $this->roomId))
            ->when($this->filter !== 'all', fn ($c) => $c->filter(fn ($r) => match ($this->filter) {
                'attention' => $r['flagged'] || $r['state'] === 'idle' || $r['violations'] > 0 || $r['photos'] > 0 || in_array($r['camera'] ?? null, ['no_face', 'multiple_faces', 'looking_away', 'off'], true),
                'submitted' => in_array($r['state'], ['submitted', 'auto_submitted', 'terminated'], true),
                default => $r['state'] === $this->filter,
            }))
            ->when(trim($this->search) !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['name'].' '.$r['username'].' '.$r['ref'].' '.$r['seat']), mb_strtolower(trim($this->search)))))
            ->sortBy([['flagged', 'desc'], ['name', 'asc']])->values();

        return view('livewire.monitor-exam', [
            'exam' => $exam,
            'snap' => $snap,
            'rows' => $rows->take(500),
            'total' => $rows->count(),
            'rooms' => collect($snap['rows'])->whereNotNull('room_id')->pluck('room', 'room_id')->unique(),
            'events' => $monitoring->recentEvents($exam, 15),
        ]);
    }
}
