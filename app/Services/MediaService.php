<?php

namespace App\Services;

use App\Services\Exam\ExamRuleException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Images inserted into question content. Uploads are validated, decoded and re-encoded as WebP
 * (which strips metadata and any embedded payload), downscaled to a sensible maximum width and
 * stored privately. They are served only to signed-in users through the /media route.
 */
class MediaService
{
    public const MAX_WIDTH = 1600;

    public const MAX_BYTES = 5 * 1024 * 1024;

    public const DIRECTORY = 'media';

    public function storeImage(UploadedFile $file): string
    {
        if (! $file->isValid() || $file->getSize() > self::MAX_BYTES) {
            throw new ExamRuleException('Images must be smaller than 5 MB.');
        }
        $info = @getimagesize($file->getRealPath());
        $types = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng',
            IMAGETYPE_GIF => 'imagecreatefromgif', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
        if (! $info || ! isset($types[$info[2]])) {
            throw new ExamRuleException('Only JPEG, PNG, GIF and WebP images can be inserted.');
        }
        if ($info[0] * $info[1] > 40_000_000) {
            throw new ExamRuleException('The image is too large.');
        }
        $src = @$types[$info[2]]($file->getRealPath());
        if (! $src) {
            throw new ExamRuleException('The image could not be read.');
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        if ($w > self::MAX_WIDTH) {
            $nh = (int) round($h * self::MAX_WIDTH / $w);
            $dst = imagecreatetruecolor(self::MAX_WIDTH, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, self::MAX_WIDTH, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
        } else {
            imagepalettetotruecolor($src);
            imagealphablending($src, false);
            imagesavealpha($src, true);
        }
        $relative = self::DIRECTORY.'/'.now()->format('Y/m').'/'.Str::lower(Str::random(40)).'.webp';
        $absolute = Storage::disk('local')->path($relative);
        if (! is_dir(dirname($absolute))) {
            mkdir(dirname($absolute), 0775, true);
        }
        imagewebp($src, $absolute, 82);
        imagedestroy($src);

        return $relative;
    }

    /** Public (relative) URL used inside question HTML. */
    public static function url(string $relative): string
    {
        return '/'.ltrim($relative, '/');
    }
}
