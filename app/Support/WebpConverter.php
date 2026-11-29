<?php

declare(strict_types=1);

namespace App\Support;

use GdImage;

/** Konversi gambar JPEG/PNG/GIF ke WebP lewat GD, dengan batas lebar (T6-06). */
class WebpConverter
{
    public static function isSupported(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromstring');
    }

    /** Path WebP pendamping: `covers/a.png` -> `covers/a.webp`. */
    public static function siblingPath(string $path): string
    {
        $directory = dirname($path);
        $prefix = $directory === '.' ? '' : $directory.'/';

        return $prefix.pathinfo($path, PATHINFO_FILENAME).'.webp';
    }

    /**
     * @return bool true bila berkas WebP berhasil ditulis
     */
    public static function convert(string $source, string $target, int $maxWidth = 1200, int $quality = 82): bool
    {
        if (! self::isSupported() || ! is_file($source) || ! is_readable($source)) {
            return false;
        }

        $raw = file_get_contents($source);

        if ($raw === false) {
            return false;
        }

        // Tolak data yang jelas bukan gambar sebelum menyentuh GD, supaya tidak ada warning PHP.
        if (! self::looksLikeImage($raw)) {
            return false;
        }

        $image = @imagecreatefromstring($raw);

        if (! $image instanceof GdImage) {
            return false;
        }

        if ($maxWidth > 0 && imagesx($image) > $maxWidth) {
            $scaled = imagescale($image, $maxWidth);

            if ($scaled instanceof GdImage) {
                $image = $scaled;
            }
        }

        // WebP (lossy) membutuhkan truecolor dan mempertahankan transparansi.
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        $directory = dirname($target);

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            return false;
        }

        return imagewebp($image, $target, max(0, min(100, $quality)));
    }

    /** Periksa tanda tangan berkas JPEG, PNG, GIF, atau WebP. */
    private static function looksLikeImage(string $raw): bool
    {
        return str_starts_with($raw, "\xFF\xD8\xFF")
            || str_starts_with($raw, "\x89PNG\r\n\x1A\n")
            || str_starts_with($raw, 'GIF87a')
            || str_starts_with($raw, 'GIF89a')
            || (str_starts_with($raw, 'RIFF') && substr($raw, 8, 4) === 'WEBP');
    }
}
