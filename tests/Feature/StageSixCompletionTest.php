<?php

use App\Models\CaseStudy;
use App\Support\FontPreload;
use App\Support\PublicContentCache;
use App\Support\ReviewSignoff;
use App\Support\WebpConverter;
use Database\Seeders\PublicPortfolioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Penutup Tahap 6: T6-06 (performa), T6-08 (sign-off legal), T6-10 (konten, tim, pemeriksa tautan).
 * Hermetik: tanpa captcha, API kurs, atau analitik sungguhan, dan tanpa permintaan HTTP keluar.
 */
beforeEach(function () {
    config([
        'services.captcha.driver' => 'none',
        'services.captcha.secret_key' => null,
        'services.captcha.site_key' => null,
        'services.exchange_rate.url' => null,
        'services.exchange_rate.key' => null,
        'services.analytics.provider' => 'none',
    ]);

    Http::preventStrayRequests();
});

// ---------------------------------------------------------------- T6-06 performa

it('memuat Sortable secara dinamis dan tidak lagi mengimpornya statis di bundel publik', function () {
    $js = (string) file_get_contents(resource_path('js/app.js'));

    expect($js)->toContain("import('sortablejs')")
        ->and($js)->not->toMatch("/^import\s+\w+\s+from\s+'sortablejs'/m");
});

it('mempreload font lokal subset latin dan tidak memakai CDN font', function () {
    $files = FontPreload::files();
    $response = $this->get('/id')->assertOk();

    foreach ($files as $file) {
        $response->assertSee('rel="preload"', false)
            ->assertSee('build/'.$file, false)
            ->assertSee('as="font"', false);
    }

    $response->assertDontSee('fonts.bunny.net', false)
        ->assertDontSee('fonts.googleapis.com', false);
});

it('menyajikan sampul case study sebagai picture WebP dengan lazy load dan ukuran tetap', function () {
    Storage::fake('public');
    Storage::disk('public')->put('covers/kasir.png', 'png');
    Storage::disk('public')->put('covers/kasir.webp', 'webp');

    CaseStudy::factory()->published()->create([
        'published_at' => now()->subDay(),
        'slug' => 'kasir-modern',
        'title' => ['id' => 'Kasir Modern', 'en' => 'Modern POS'],
        'cover_path' => 'covers/kasir.png',
    ]);

    $this->get('/id/works')
        ->assertOk()
        ->assertSee('<source srcset=', false)
        ->assertSee('type="image/webp"', false)
        ->assertSee('covers/kasir.webp', false)
        ->assertSee('loading="lazy"', false)
        ->assertSee('width="1200"', false)
        ->assertSee('height="675"', false)
        ->assertSee('alt="Kasir Modern"', false);

    // Gambar utama halaman detail dimuat segera dan diprioritaskan.
    $this->get('/id/works/kasir-modern')
        ->assertOk()
        ->assertSee('loading="eager"', false)
        ->assertSee('fetchpriority="high"', false);
});

it('tidak membuat tag source WebP bila berkas pendamping belum ada, dan tanpa sampul tak ada gambar', function () {
    Storage::fake('public');
    Storage::disk('public')->put('covers/lama.png', 'png');

    CaseStudy::factory()->published()->create(['slug' => 'dengan-sampul', 'cover_path' => 'covers/lama.png']);
    CaseStudy::factory()->published()->create(['slug' => 'tanpa-sampul', 'cover_path' => null]);

    $this->get('/id/works')
        ->assertOk()
        ->assertSee('covers/lama.png', false)
        ->assertDontSee('image/webp', false);

    expect(CaseStudy::query()->where('slug', 'tanpa-sampul')->firstOrFail()->coverUrl())->toBeNull();
});

it('perintah images:webp membuat pendamping WebP dan idempoten', function () {
    Storage::fake('public');

    $image = imagecreatetruecolor(1600, 900);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 10, 120, 200));
    ob_start();
    imagepng($image);
    Storage::disk('public')->put('covers/besar.png', (string) ob_get_clean());

    $study = CaseStudy::factory()->published()->create(['slug' => 'besar', 'cover_path' => 'covers/besar.png']);

    $this->artisan('images:webp')->assertSuccessful();

    Storage::disk('public')->assertExists('covers/besar.webp');
    expect($study->fresh()?->coverWebpUrl())->not->toBeNull();

    $this->artisan('images:webp')->assertSuccessful();
})->skip(fn () => ! WebpConverter::isSupported(), 'GD tanpa dukungan WebP');

it('men-cache daftar case study dan membuangnya otomatis saat konten berubah', function () {
    config(['quix.public_cache.ttl' => 600]);
    PublicContentCache::flush();

    $study = CaseStudy::factory()->published()->create([
        'published_at' => now()->subDay(),
        'slug' => 'cache-uji',
        'title' => ['id' => 'Judul Lama', 'en' => 'Old Title'],
    ]);

    $this->get('/id')->assertOk()->assertSee('Judul Lama');

    // Perubahan lewat model membuang cache, sehingga judul baru langsung tampil.
    $study->update(['title' => ['id' => 'Judul Baru', 'en' => 'New Title']]);
    $this->get('/id')->assertOk()->assertSee('Judul Baru')->assertDontSee('Judul Lama');
    $this->get('/id/works')->assertOk()->assertSee('Judul Baru');

    // Perubahan langsung ke tabel (tanpa event model) tetap tertahan cache sampai di-flush.
    DB::table('case_studies')->update(['is_published' => false]);
    $this->get('/id')->assertOk()->assertSee('Judul Baru');

    PublicContentCache::flush();
    $this->get('/id')->assertOk()->assertDontSee('Judul Baru');
});

it('cache konten tidak menyimpan objek model sehingga aman di store yang membatasi unserialize', function () {
    config(['quix.public_cache.ttl' => 600]);
    PublicContentCache::flush();

    CaseStudy::factory()->published()->create(['published_at' => now()->subDay()]);

    PublicContentCache::featuredWorks(3);
    PublicContentCache::worksPage(1, 9);

    $version = \Illuminate\Support\Facades\Cache::get('public-content:version');
    $featured = \Illuminate\Support\Facades\Cache::get('public-content:'.$version.':featured:3');
    $page = \Illuminate\Support\Facades\Cache::get('public-content:'.$version.':works:page:1:9');

    expect($featured)->toBeArray()->and($featured[0])->toBeArray()
        ->and($page)->toBeArray()->and($page[0])->toBeArray()
        ->and(PublicContentCache::featuredWorks(3)->first())->toBeInstanceOf(CaseStudy::class);
});

it('daftar Works tetap terpaginasi 9 per halaman dan halaman di luar jangkauan kosong', function () {
    CaseStudy::factory()->published()->count(10)->create(['published_at' => now()->subDay()]);

    $first = $this->get('/id/works')->assertOk();
    expect(substr_count($first->getContent(), 'rounded-2xl border border-slate-200 bg-white p-6 shadow-xs'))->toBe(9);
    expect($first->viewData('works')->total())->toBe(10)
        ->and($first->viewData('works')->hasMorePages())->toBeTrue();

    $second = $this->get('/id/works?page=2')->assertOk();
    expect(substr_count($second->getContent(), 'rounded-2xl border border-slate-200 bg-white p-6 shadow-xs'))->toBe(1);

    $this->get('/id/works?page=99')->assertOk();
});

it('sitemap dan robots boleh di-cache publik selama satu jam', function () {
    foreach (['/sitemap.xml', '/robots.txt'] as $path) {
        $cacheControl = (string) $this->get($path)->assertOk()->headers->get('Cache-Control');

        expect($cacheControl)->toContain('public')->toContain('max-age=3600');
    }
});

it('.htaccess mengompresi dan men-cache aset ber-hash Vite tanpa batas', function () {
    $htaccess = (string) file_get_contents(public_path('.htaccess'));

    expect($htaccess)->toContain('mod_deflate')
        ->and($htaccess)->toContain('immutable')
        ->and($htaccess)->toContain('/build/assets/');
});

// ---------------------------------------------------------------- T6-08 legal

it('sign-off ahli hukum hanya sah bila lengkap, bertanggal wajar, dan cocok dengan versi dokumen tayang', function () {
    $terms = (string) config('quix.legal.terms_version');
    $privacy = (string) config('quix.legal.privacy_version');

    config(['quix.legal.review' => ['reviewer' => null, 'reviewed_at' => null, 'terms_version' => null, 'privacy_version' => null]]);
    expect(ReviewSignoff::legal()['signed'])->toBeFalse();

    config(['quix.legal.review' => ['reviewer' => 'Dewi, S.H.', 'reviewed_at' => '2026-11-20', 'terms_version' => $terms, 'privacy_version' => $privacy]]);
    $signed = ReviewSignoff::legal();
    expect($signed['signed'])->toBeTrue()
        ->and($signed['reviewer'])->toBe('Dewi, S.H.')
        ->and($signed['reviewed_at']?->toDateString())->toBe('2026-11-20')
        ->and($signed['problems'])->toBe([]);

    // Menaikkan versi dokumen membatalkan sign-off sampai versi baru ditinjau.
    config(['quix.legal.terms_version' => '2027.1']);
    expect(ReviewSignoff::legal()['signed'])->toBeFalse();
    config(['quix.legal.terms_version' => $terms]);

    config(['quix.legal.review.reviewed_at' => '20-11-2026']);
    expect(ReviewSignoff::legal()['signed'])->toBeFalse();

    config(['quix.legal.review.reviewed_at' => now()->addDays(10)->toDateString()]);
    expect(ReviewSignoff::legal()['signed'])->toBeFalse();
});

it('sign-off konten pemilik butuh nama dan tanggal YYYY-MM-DD', function () {
    config(['quix.content_review' => ['reviewer' => null, 'reviewed_at' => null]]);
    expect(ReviewSignoff::content()['signed'])->toBeFalse();

    config(['quix.content_review' => ['reviewer' => 'Pemilik Quix', 'reviewed_at' => '2026-11-25']]);
    expect(ReviewSignoff::content()['signed'])->toBeTrue();

    config(['quix.content_review' => ['reviewer' => '', 'reviewed_at' => '2026-11-25']]);
    expect(ReviewSignoff::content()['signed'])->toBeFalse();
});

it('halaman Privasi dan S&K menampilkan peninjau hanya setelah sign-off sah', function () {
    config(['quix.legal.review' => ['reviewer' => null, 'reviewed_at' => null, 'terms_version' => null, 'privacy_version' => null]]);

    $this->get('/id/privacy')->assertOk()->assertDontSee('Ditinjau oleh');
    $this->get('/en/terms')->assertOk()->assertDontSee('Reviewed by');

    config(['quix.legal.review' => [
        'reviewer' => 'Dewi Lestari, S.H.',
        'reviewed_at' => '2026-11-20',
        'terms_version' => config('quix.legal.terms_version'),
        'privacy_version' => config('quix.legal.privacy_version'),
    ]]);

    $this->get('/id/privacy')->assertOk()->assertSee('Ditinjau oleh')->assertSee('Dewi Lestari, S.H.');
    $this->get('/en/terms')->assertOk()->assertSee('Reviewed by')->assertSee('Dewi Lestari, S.H.');
});

// ---------------------------------------------------------------- T6-10 konten

it('bagian Tim di halaman Tentang tampil dari config dan tersembunyi saat kosong', function () {
    config(['quix.team' => []]);
    $this->get('/id/about')->assertOk()->assertDontSee(__('public.about.team_subtitle', [], 'id'));

    config(['quix.team' => [[
        'name' => 'Rani Wijaya',
        'role' => ['id' => 'Pendiri & Engineer', 'en' => 'Founder & Engineer'],
        'bio' => ['id' => 'Membangun sistem pembayaran.', 'en' => 'Builds payment systems.'],
    ]]]);

    $this->get('/id/about')
        ->assertOk()
        ->assertSee('Rani Wijaya')
        ->assertSee('Membangun sistem pembayaran.')
        ->assertSee(__('public.about.team_subtitle', [], 'id'));

    $this->get('/en/about')->assertOk()->assertSee('Founder &amp; Engineer', false)->assertSee('Builds payment systems.');
});

it('DatabaseSeeder memanggil PublicPortfolioSeeder untuk lingkungan pengembangan', function () {
    expect((string) file_get_contents(database_path('seeders/DatabaseSeeder.php')))
        ->toContain('PublicPortfolioSeeder::class');
});

it('public:audit bersih untuk situs publik berisi studi kasus seeder', function () {
    $this->seed(PublicPortfolioSeeder::class);

    $this->artisan('public:audit')
        ->expectsOutputToContain('Bersih')
        ->assertSuccessful();
});

it('public:audit menandai placeholder di konten studi kasus', function () {
    CaseStudy::factory()->published()->create([
        'published_at' => now()->subDay(),
        'slug' => 'masih-draft',
        'title' => ['id' => 'Lorem ipsum dolor', 'en' => 'Lorem ipsum dolor'],
    ]);

    $this->artisan('public:audit')
        ->expectsOutputToContain('lorem ipsum')
        ->assertFailed();
});

it('release:check gagal sebelum sign-off dan konfigurasi produksi terisi', function () {
    config([
        'quix.legal.review' => ['reviewer' => null, 'reviewed_at' => null, 'terms_version' => null, 'privacy_version' => null],
        'quix.content_review' => ['reviewer' => null, 'reviewed_at' => null],
        'quix.team' => [],
    ]);

    $this->artisan('release:check --skip-audit')
        ->expectsOutputToContain('Gate Tahap 6 BELUM lulus')
        ->assertFailed();
});
