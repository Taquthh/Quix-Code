<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Bukti tinjauan manusia sebelum rilis (Gate Tahap 6): ahli hukum untuk Kebijakan Privasi dan S&K (T6-08),
 * pemilik untuk konten publik (T6-10). Diisi lewat .env oleh pemilik setelah tinjauan benar-benar terjadi.
 *
 * Sign-off hukum terikat pada versi dokumen: menaikkan QUIX_TERMS_VERSION atau QUIX_PRIVACY_VERSION
 * otomatis membatalkan sign-off sampai ahli hukum meninjau versi baru.
 */
class ReviewSignoff
{
    /**
     * @return array{signed: bool, reviewer: string|null, reviewed_at: CarbonImmutable|null, problems: list<string>}
     */
    public static function legal(): array
    {
        $config = (array) config('quix.legal.review', []);
        $result = self::base($config);

        foreach (['terms' => 'S&K', 'privacy' => 'Kebijakan Privasi'] as $key => $label) {
            $reviewed = trim((string) ($config[$key.'_version'] ?? ''));
            $current = trim((string) config('quix.legal.'.$key.'_version', ''));

            if ($reviewed === '' || $reviewed !== $current) {
                $result['problems'][] = "Versi {$label} yang ditinjau ('{$reviewed}') berbeda dari versi tayang ('{$current}').";
            }
        }

        $result['signed'] = $result['problems'] === [];

        return $result;
    }

    /**
     * @return array{signed: bool, reviewer: string|null, reviewed_at: CarbonImmutable|null, problems: list<string>}
     */
    public static function content(): array
    {
        $result = self::base((array) config('quix.content_review', []));
        $result['signed'] = $result['problems'] === [];

        return $result;
    }

    /**
     * @param  array<mixed>  $config
     * @return array{signed: bool, reviewer: string|null, reviewed_at: CarbonImmutable|null, problems: list<string>}
     */
    private static function base(array $config): array
    {
        $problems = [];
        $reviewer = trim((string) ($config['reviewer'] ?? ''));
        $rawDate = trim((string) ($config['reviewed_at'] ?? ''));
        $date = null;

        if ($reviewer === '') {
            $problems[] = 'Nama peninjau belum diisi.';
        }

        if ($rawDate === '') {
            $problems[] = 'Tanggal tinjauan belum diisi.';
        } elseif (! CarbonImmutable::canBeCreatedFromFormat($rawDate, 'Y-m-d')) {
            $problems[] = "Tanggal tinjauan '{$rawDate}' harus berformat YYYY-MM-DD.";
        } else {
            $created = CarbonImmutable::createFromFormat('!Y-m-d', $rawDate);

            if (! $created instanceof CarbonImmutable) {
                $problems[] = "Tanggal tinjauan '{$rawDate}' tidak valid.";
            } else {
                $date = $created;

                // Toleransi satu hari untuk selisih zona waktu antara peninjau (WIB) dan server (UTC).
                if ($date->greaterThan(CarbonImmutable::now()->addDay())) {
                    $problems[] = 'Tanggal tinjauan tidak boleh di masa depan.';
                }
            }
        }

        return [
            'signed' => false,
            'reviewer' => $reviewer === '' ? null : $reviewer,
            'reviewed_at' => $date,
            'problems' => $problems,
        ];
    }
}
