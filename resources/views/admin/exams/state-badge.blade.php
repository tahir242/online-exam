@php($s = $exam->state())
@php($map = ['draft' => ['badge-gray', 'Draft'], 'cancelled' => ['badge-red', 'Cancelled'], 'archived' => ['badge-gray', 'Archived'], 'upcoming' => ['badge-blue', 'Upcoming'], 'running' => ['badge-green', 'Running'], 'completed' => ['badge-gray', 'Completed']])
<span class="{{ $map[$s][0] ?? 'badge-gray' }}">{{ $map[$s][1] ?? ucfirst($s) }}</span>
