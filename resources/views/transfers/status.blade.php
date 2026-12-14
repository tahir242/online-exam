@php($map = ['pending' => ['badge-gray', 'Pending'], 'previewed' => ['badge-blue', 'Validated – not imported'], 'processing' => ['badge-amber', 'Processing'], 'completed' => ['badge-green', 'Completed'], 'failed' => ['badge-red', 'Failed']])
<span class="{{ $map[$t->status][0] ?? 'badge-gray' }}">{{ $map[$t->status][1] ?? $t->status }}</span>
