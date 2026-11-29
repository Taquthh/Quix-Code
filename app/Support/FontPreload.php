<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Daftar berkas font lokal (subset latin) yang di-preload di halaman publik (T6-06).
 * Dibaca dari manifest Vite sehingga nama berkas ber-hash selalu sinkron dengan build.
 */
class FontPreload
{
    /** Subset latin saja: cukup untuk teks ID/EN dan menghindari unduhan subset yang tak terpakai. */
    private const WANTED = [
        'outfit-latin-wght-normal',
        'plus-jakarta-sans-latin-wght-normal',
    ];

    /**
     * @return list<string> path relatif terhadap public/build, mis. "assets/outfit-latin-wght-normal-AbC.woff2"
     */
    public static function files(?string $manifestPath = null): array
    {
        if ($manifestPath === null) {
            // Server dev Vite aktif (public/hot): berkas build bisa usang, jadi jangan di-preload.
            if (is_file(public_path('hot'))) {
                return [];
            }

            $manifestPath = public_path('build/manifest.json');
        }

        if (! is_file($manifestPath)) {
            return [];
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($manifest)) {
            return [];
        }

        // Berkas font bisa tercatat sebagai entri sendiri, di daftar "assets" milik entri CSS,
        // atau hanya ada di folder build, tergantung versi Vite; semua sumber dibaca.
        $candidates = [];

        foreach ($manifest as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            if (is_string($entry['file'] ?? null)) {
                $candidates[] = $entry['file'];
            }

            foreach ((array) ($entry['assets'] ?? []) as $asset) {
                if (is_string($asset)) {
                    $candidates[] = $asset;
                }
            }
        }

        foreach (glob(dirname($manifestPath).'/assets/*.woff2') ?: [] as $path) {
            $candidates[] = 'assets/'.basename($path);
        }

        $found = [];

        foreach ($candidates as $file) {
            if (! str_ends_with($file, '.woff2')) {
                continue;
            }

            foreach (self::WANTED as $needle) {
                if (str_contains(basename($file), $needle.'-')) {
                    $found[$needle] = $file;
                }
            }
        }

        // Urutan stabil sesuai WANTED agar keluaran HTML deterministik.
        $ordered = [];
        foreach (self::WANTED as $needle) {
            if (isset($found[$needle])) {
                $ordered[] = $found[$needle];
            }
        }

        return $ordered;
    }
}
