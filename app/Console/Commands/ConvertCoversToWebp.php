<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CaseStudy;
use App\Support\WebpConverter;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/** Buat pendamping WebP untuk sampul case study di disk publik (T6-06). */
class ConvertCoversToWebp extends Command
{
    protected $signature = 'images:webp {--force : Buat ulang meskipun berkas .webp sudah ada}';

    protected $description = 'Konversi sampul case study ke WebP (maks. lebar 1200 px) agar halaman publik lebih ringan';

    public function handle(): int
    {
        if (! WebpConverter::isSupported()) {
            $this->error('Ekstensi GD dengan dukungan WebP tidak tersedia di PHP ini.');

            return self::FAILURE;
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        $force = (bool) $this->option('force');
        $converted = 0;
        $skipped = 0;
        $failed = 0;

        foreach (CaseStudy::query()->whereNotNull('cover_path')->cursor() as $study) {
            $path = (string) $study->cover_path;

            if ($path === '' || str_ends_with(strtolower($path), '.webp')) {
                $skipped++;

                continue;
            }

            $webp = WebpConverter::siblingPath($path);

            if (! $force && $disk->exists($webp)) {
                $skipped++;

                continue;
            }

            if (! $disk->exists($path)) {
                $this->warn("Sampul tidak ditemukan di disk publik: {$path} (case study {$study->slug}).");
                $failed++;

                continue;
            }

            if (WebpConverter::convert($disk->path($path), $disk->path($webp))) {
                $converted++;
                $this->line("OK  {$path} -> {$webp}");
            } else {
                $failed++;
                $this->warn("Gagal mengonversi {$path}.");
            }
        }

        $this->info("Selesai: {$converted} dikonversi, {$skipped} dilewati, {$failed} gagal.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
