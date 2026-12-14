<?php

namespace App\Http\Controllers;

use App\Services\SettingsService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Serves uploaded branding images from private storage (public, cacheable). */
class BrandingAssetController extends Controller
{
    public function __invoke(string $asset, SettingsService $settings): Response
    {
        $path = $settings->get('branding.'.$asset.'_path');
        if ($path && Storage::disk('local')->exists($path) && str_starts_with($path, 'branding/')) {
            return Storage::disk('local')->response($path, null, [
                'Cache-Control' => 'public, max-age=86400',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'", // neutralises scripts inside uploaded SVGs
            ]);
        }
        if ($asset === 'favicon') {
            return response()->file(public_path('favicon.svg'), ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=86400']);
        }
        abort(404);
    }
}
