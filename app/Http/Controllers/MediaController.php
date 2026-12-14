<?php

namespace App\Http\Controllers;

use App\Services\Exam\ExamRuleException;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Image upload endpoint for the rich-text editor (field "upload", returns {url}), and authenticated delivery. */
class MediaController extends Controller
{
    public function upload(Request $request, MediaService $media): JsonResponse
    {
        $request->validate(['upload' => ['required', 'file', 'max:'.config('examination.media.max_upload_kb', 5120), 'mimes:jpg,jpeg,png,gif,webp']]);
        try {
            $path = $media->storeImage($request->file('upload'));
        } catch (ExamRuleException $e) {
            return response()->json(['error' => ['message' => $e->getMessage()]], 422);
        }

        return response()->json(['url' => MediaService::url($path)]);
    }

    public function show(string $path): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=604800, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
