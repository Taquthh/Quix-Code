<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CaseStudy;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cache konten halaman publik (T6-06): daftar case study di Home dan Works.
 *
 * Kunci memuat "versi" yang diganti setiap CaseStudy disimpan/dihapus/dipulihkan, sehingga
 * konten baru langsung tampil tanpa menunggu TTL. Bila cache bermasalah, halaman tetap
 * dilayani dari database (cache tidak boleh menjadi titik gagal).
 */
class PublicContentCache
{
    private const VERSION_KEY = 'public-content:version';

    /** TTL detik; 0 mematikan cache (dipakai tes dan debugging). */
    public static function ttl(): int
    {
        return max(0, (int) config('quix.public_cache.ttl', 600));
    }

    /** Ganti versi sehingga seluruh entri lama tak terbaca lagi. */
    public static function flush(): void
    {
        rescue(fn () => Cache::forever(self::VERSION_KEY, (string) Str::uuid()), null, false);
    }

    /**
     * @param  Closure(): mixed  $resolver
     */
    public static function remember(string $key, Closure $resolver): mixed
    {
        $ttl = self::ttl();

        if ($ttl === 0) {
            return $resolver();
        }

        try {
            $version = Cache::get(self::VERSION_KEY);

            if (! is_string($version)) {
                $version = (string) Str::uuid();
                Cache::forever(self::VERSION_KEY, $version);
            }

            return Cache::remember('public-content:'.$version.':'.$key, $ttl, $resolver);
        } catch (Throwable) {
            return $resolver();
        }
    }

    /**
     * @return Collection<int, CaseStudy>
     */
    public static function featuredWorks(int $limit = 3): Collection
    {
        // Yang disimpan hanya array atribut mentah: cache produksi (file/Redis/database) menolak
        // meng-unserialize objek model (serializable_classes), jadi model dibentuk ulang saat dibaca.
        /** @var list<array<string, mixed>> $rows */
        $rows = self::remember('featured:'.$limit, fn () => CaseStudy::query()
            ->published()
            ->latest('published_at')
            ->limit($limit)
            ->get()
            ->map(fn (CaseStudy $study): array => $study->getAttributes())
            ->all());

        return CaseStudy::hydrate($rows);
    }

    /**
     * Satu halaman daftar Works beserta total, setara paginate() tetapi dapat di-cache.
     * Halaman di luar jangkauan tidak di-cache agar kunci tidak bisa dibanjiri lewat ?page=.
     *
     * @return array{items: Collection<int, CaseStudy>, total: int}
     */
    public static function worksPage(int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        $total = (int) self::remember('works:total', fn () => CaseStudy::query()->published()->count());
        $lastPage = max(1, (int) ceil($total / $perPage));

        if ($page > $lastPage) {
            return ['items' => new Collection, 'total' => $total];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = self::remember('works:page:'.$page.':'.$perPage, fn () => CaseStudy::query()
            ->published()
            ->latest('published_at')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (CaseStudy $study): array => $study->getAttributes())
            ->all());

        return ['items' => CaseStudy::hydrate($rows), 'total' => $total];
    }
}
