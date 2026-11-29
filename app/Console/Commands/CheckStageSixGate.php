<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CaseStudy;
use App\Models\ExchangeRate;
use App\Services\PublicSiteAuditor;
use App\Support\FontPreload;
use App\Support\ReviewSignoff;
use App\Support\WebpConverter;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/**
 * Bukti otomatis untuk Gate Tahap 6 (area publik): konfigurasi produksi, sign-off manusia,
 * konten, aset performa, serta pemeriksa tautan dan placeholder. Jalankan di staging/produksi.
 * Lighthouse dijalankan terpisah lewat `npm run perf` karena butuh Chrome.
 */
class CheckStageSixGate extends Command
{
    protected $signature = 'release:check {--skip-audit : Lewati perayapan halaman (lebih cepat)} {--external : Periksa juga tautan eksternal}';

    protected $description = 'Periksa kesiapan rilis Tahap 6 (area publik): sign-off, konten, konfigurasi, performa, tautan';

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    private bool $failed = false;

    public function handle(PublicSiteAuditor $auditor): int
    {
        $this->rows = [];
        $this->failed = false;

        $legal = ReviewSignoff::legal();
        $this->record(
            'T6-08 Tinjauan ahli hukum atas Privasi dan S&K',
            $legal['signed'],
            $legal['signed']
                ? "{$legal['reviewer']}, ".$legal['reviewed_at']?->toDateString()
                : implode(' ', $legal['problems']),
        );

        $this->record(
            'T6-08 Kontak penanggung jawab data valid',
            filter_var((string) config('quix.legal.dpo_email'), FILTER_VALIDATE_EMAIL) !== false,
            (string) config('quix.legal.dpo_email'),
        );

        $content = ReviewSignoff::content();
        $this->record(
            'T6-10 Tinjauan pemilik atas konten publik',
            $content['signed'],
            $content['signed']
                ? "{$content['reviewer']}, ".$content['reviewed_at']?->toDateString()
                : implode(' ', $content['problems']),
        );

        $published = CaseStudy::query()->published()->count();
        $this->record('T6-10 Minimal 3 case study terpublikasi', $published >= 3, "{$published} terpublikasi");

        $team = array_filter((array) config('quix.team', []), fn (mixed $member): bool => is_array($member) && trim((string) ($member['name'] ?? '')) !== '');
        $this->record('T6-10 Bagian Tim di halaman Tentang terisi', $team !== [], count($team).' anggota');

        $captchaReady = config('services.captcha.driver') === 'turnstile'
            && filled(config('services.captcha.site_key'))
            && filled(config('services.captcha.secret_key'));
        $this->record('T6-04 CAPTCHA Turnstile aktif dengan kunci', $captchaReady, (string) config('services.captcha.driver'));

        $analyticsReady = in_array(config('services.analytics.provider'), ['plausible', 'umami'], true)
            && filled(config('services.analytics.domain'))
            && filled(config('services.analytics.script_url'));
        $this->record('T6-07 Analitik ramah privasi aktif', $analyticsReady, (string) config('services.analytics.provider'));

        $staleHours = max(1, (int) config('quix.exchange_rate.stale_hours', 48));
        $latestRate = ExchangeRate::query()->latest('fetched_at')->first();
        $rateFresh = $latestRate?->fetched_at !== null && $latestRate->fetched_at->gt(now()->subHours($staleHours));
        $this->record(
            'T6-09 Kurs estimasi segar (API atau input manual)',
            $rateFresh,
            $latestRate?->fetched_at !== null ? 'terakhir '.$latestRate->fetched_at->toDateTimeString() : 'belum ada kurs',
        );

        // Path eksplisit: gate menilai hasil build, bukan status server dev (public/hot).
        $fonts = FontPreload::files(public_path('build/manifest.json'));
        $this->record('T6-06 Build aset memuat font lokal untuk preload', count($fonts) === 2, count($fonts).' dari 2 berkas font');

        [$missingWebp, $coversChecked] = $this->coversWithoutWebp();
        $this->record(
            'T6-06 Semua sampul case study punya versi WebP',
            $missingWebp === [],
            $missingWebp === [] ? "{$coversChecked} sampul diperiksa" : 'belum: '.implode(', ', $missingWebp).' (jalankan php artisan images:webp)',
        );

        if ($this->option('skip-audit')) {
            $this->record('T6-10 Tanpa tautan mati dan placeholder', true, 'dilewati (--skip-audit)');
        } else {
            $audit = $auditor->audit((bool) $this->option('external'));
            $problems = count($audit['broken']) + count($audit['placeholders']);
            $this->record(
                'T6-10 Tanpa tautan mati dan placeholder',
                $problems === 0,
                $problems === 0
                    ? "{$audit['pages']} halaman, {$audit['links']} tautan internal bersih"
                    : "{$problems} masalah; jalankan php artisan public:audit untuk rinciannya",
            );
        }

        $this->table(['Syarat', 'Status', 'Keterangan'], $this->rows);
        $this->line('Belum tercakup perintah ini: Lighthouse mobile >= 90 (npm run perf), validator sitemap/hreflang, uji kirim form di staging, tag v1.1.0.');

        if ($this->failed) {
            $this->error('Gate Tahap 6 BELUM lulus.');

            return self::FAILURE;
        }

        $this->info('Pemeriksaan otomatis Gate Tahap 6 lulus.');

        return self::SUCCESS;
    }

    private function record(string $label, bool $ok, string $detail): void
    {
        $this->rows[] = [$label, $ok ? 'LULUS' : 'GAGAL', $detail];

        if (! $ok) {
            $this->failed = true;
        }
    }

    /**
     * @return array{0: list<string>, 1: int} slug yang belum punya WebP, jumlah sampul diperiksa
     */
    private function coversWithoutWebp(): array
    {
        if (! WebpConverter::isSupported()) {
            return [[], 0];
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        $missing = [];
        $checked = 0;

        foreach (CaseStudy::query()->whereNotNull('cover_path')->get() as $study) {
            $path = (string) $study->cover_path;

            if ($path === '' || str_ends_with(strtolower($path), '.webp')) {
                continue;
            }

            $checked++;

            if (! $disk->exists(WebpConverter::siblingPath($path))) {
                $missing[] = $study->slug;
            }
        }

        return [$missing, $checked];
    }
}
