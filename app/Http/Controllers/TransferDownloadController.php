<?php

namespace App\Http\Controllers;

use App\Models\DataTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransferDownloadController extends Controller
{
    public function __invoke(Request $request, DataTransfer $transfer): StreamedResponse
    {
        $user = $request->user();
        abort_unless($transfer->user_id === $user->id || $user->isSuperAdmin(), 403);
        abort_unless($transfer->result_path && Storage::disk('local')->exists($transfer->result_path), 404);
        $name = $transfer->direction === 'import'
            ? 'failed-rows-'.pathinfo((string) $transfer->original_name, PATHINFO_FILENAME).'.xlsx'
            : ($transfer->original_name ?: basename($transfer->result_path));

        return Storage::disk('local')->download($transfer->result_path, $name);
    }
}
