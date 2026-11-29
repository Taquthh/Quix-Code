<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PublicSiteAuditor;
use Illuminate\Console\Command;

/** Pemeriksa tautan mati dan placeholder di seluruh area publik /id dan /en (T6-10). */
class AuditPublicSite extends Command
{
    protected $signature = 'public:audit {--external : Periksa juga tautan eksternal lewat HTTP (butuh internet)}';

    protected $description = 'Periksa tautan mati dan sisa placeholder di seluruh halaman publik (ID dan EN)';

    public function handle(PublicSiteAuditor $auditor): int
    {
        $result = $auditor->audit((bool) $this->option('external'));

        $this->line("Halaman diperiksa: {$result['pages']}; tautan internal unik: {$result['links']}; tautan eksternal ditemukan: {$result['external']}.");

        if (! $this->option('external') && $result['external'] > 0) {
            $this->comment('Tautan eksternal belum diperiksa; jalankan dengan --external dari server yang punya internet.');
        }

        foreach ($result['broken'] as $problem) {
            $this->error('TAUTAN  '.$problem);
        }

        foreach ($result['placeholders'] as $problem) {
            $this->error('KONTEN  '.$problem);
        }

        if ($result['broken'] === [] && $result['placeholders'] === []) {
            $this->info('Bersih: tidak ada tautan mati maupun placeholder.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}
