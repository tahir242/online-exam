<?php

namespace App\Support;

use RuntimeException;

/**
 * Re-encodes an uploaded image with GD. Re-encoding drops EXIF data (location, camera details)
 * and anything hidden after the image data, and bounds the size of what is stored.
 */
final class ImageProcessor
{
    /** @return string JPEG bytes */
    public static function toJpeg(string $path, int $maxSide = 600, int $quality = 85): string
    {
        $data = @file_get_contents($path);
        $source = $data !== false ? @imagecreatefromstring($data) : false;
        if (! $source) {
            throw new RuntimeException('The file is not a readable image.');
        }
        $source = self::applyOrientation($source, $path);
        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, $maxSide / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $canvas = imagecreatetruecolor($nw, $nh);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255)); // flatten transparency onto white
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imageinterlace($canvas, true);
        imagejpeg($canvas, null, $quality);

        return (string) ob_get_clean();
    }

    /** Phone cameras store rotation in EXIF; apply it before EXIF is discarded. */
    private static function applyOrientation(\GdImage $image, string $path): \GdImage
    {
        $orientation = function_exists('exif_read_data') ? (int) (@exif_read_data($path)['Orientation'] ?? 1) : 1;

        return match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }
}
