<?php

declare(strict_types=1);

namespace App\Support\Audit;

/**
 * Mendeteksi sisa placeholder di area publik (T6-10): "lorem ipsum", TODO, tautan kosong,
 * domain contoh, dan kunci terjemahan yang bocor ke layar (mis. "public.home.badge").
 */
class PlaceholderScanner
{
    /** Pola pada teks yang terlihat. Pola ber-huruf-besar sengaja peka huruf agar tidak salah menandai kata biasa. */
    private const TEXT_PATTERNS = [
        'lorem ipsum' => '/lorem ipsum|dolor sit amet/i',
        'penanda TODO/TBD/FIXME' => '/\b(?:TODO|TBD|FIXME|XXX)\b/',
        'penanda OWNER' => '/\bOWNER\b/',
        'isian bertanda kurung siku' => '/\[(?:nama|name|isi|fill|your|ganti)[^\]]*\]/iu',
        'domain contoh' => '/\b(?:example|contoh)\.(?:com|org|net|test)\b/i',
        'kunci terjemahan bocor' => '/\b(?:public|ui|portal|admin|auth|projects|quotations|mail|enums)\.[a-z0-9_]+(?:\.[a-z0-9_]+)+\b/',
    ];

    /**
     * @param  list<string>  $hrefs
     * @return list<string> daftar temuan; kosong bila bersih
     */
    public static function scan(string $visibleText, array $hrefs = []): array
    {
        $findings = [];

        foreach (self::TEXT_PATTERNS as $label => $pattern) {
            if (preg_match($pattern, $visibleText, $match) === 1) {
                $findings[] = "{$label}: \"{$match[0]}\"";
            }
        }

        foreach ($hrefs as $href) {
            $normalized = strtolower(trim($href));

            if ($normalized === '' || $normalized === '#' || str_starts_with($normalized, 'javascript:')) {
                $findings[] = 'tautan kosong atau placeholder: "'.$href.'"';
            } elseif (preg_match('#^https?://(?:[a-z0-9-]+\.)*(?:example\.(?:com|org|net)|contoh\.(?:com|id))(?:[/:?\#]|$)#', $normalized) === 1) {
                $findings[] = 'tautan ke domain contoh: "'.$href.'"';
            } elseif (in_array($normalized, ['mailto:', 'tel:'], true)) {
                $findings[] = 'tautan kontak kosong: "'.$href.'"';
            }
        }

        return array_values(array_unique($findings));
    }
}
