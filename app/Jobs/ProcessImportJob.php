<?php

namespace App\Jobs;

use App\Models\DataTransfer;
use App\Services\Transfer\ImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessImportJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $transferId) {}

    public function handle(ImportService $imports): void
    {
        $transfer = DataTransfer::find($this->transferId);
        if ($transfer && $transfer->status === 'processing') {
            $imports->process($transfer);
        }
    }

    public function failed(\Throwable $e): void
    {
        DataTransfer::whereKey($this->transferId)->update(['status' => 'failed', 'error' => 'The import job failed. See the application log.']);
    }
}
