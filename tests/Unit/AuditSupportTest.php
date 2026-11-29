<?php

use App\Support\Audit\HtmlInspector;
use App\Support\Audit\PlaceholderScanner;
use App\Support\FontPreload;
use App\Support\WebpConverter;

/*
 * T6-06 dan T6-10: logika murni (tanpa framework) untuk pemeriksa tautan/placeholder,
 * konversi WebP, dan preload font.
 */

function auditTempDir(): string
{
    $dir = sys_get_temp_dir().'/quix-audit-'.bin2hex(random_bytes(6));
    mkdir($dir, 0755, true);

    return $dir;
}

it('HtmlInspector mengambil tautan, id, dan hanya teks yang terlihat', function () {
    $html = <<<'HTML'
    <!DOCTYPE html><html><head><title>Judul</title>
    <script type="application/ld+json">{"name":"lorem ipsum TODO"}</script><style>.a{}</style></head>
    <body>
        <a href="/id/about">Tentang</a> <a href="#">Kosong</a>
        <picture><source srcset="/a.webp" type="image/webp"><img src="/a.png" alt="gambar"></picture>
        <svg><text>TODO svg</text></svg><noscript>lorem ipsum</noscript>
        <article id="web"><h2>Pengembangan Web — Cakupan</h2></article>
    </body></html>
    HTML;

    $info = HtmlInspector::inspect($html);

    expect($info['links'])->toBe(['/id/about', '#'])
        ->and($info['ids'])->toBe(['web'])
        ->and($info['text'])->toContain('Pengembangan Web — Cakupan')
        ->and($info['text'])->not->toContain('lorem')
        ->and($info['text'])->not->toContain('TODO');

    expect(HtmlInspector::inspect('   '))->toBe(['links' => [], 'ids' => [], 'text' => '']);
});

it('PlaceholderScanner menandai placeholder tetapi tidak teks biasa', function () {
    $bad = PlaceholderScanner::scan(
        'Lorem Ipsum TODO public.home.badge hubungi [Nama] OWNER cek example.com',
        ['', '#', 'https://example.com/x', 'mailto:'],
    );

    expect($bad)->toHaveCount(10);

    $clean = PlaceholderScanner::scan(
        'Kontak privacy@quixcode.my.id. Business owner. Rp 15.000.000. Client Portal Login. Laravel 13.0.',
        ['/id', 'https://github.com/quixcode', 'mailto:privacy@quixcode.my.id'],
    );

    expect($clean)->toBe([]);
});

it('WebpConverter menghitung path pendamping dan mengonversi gambar dengan batas lebar', function () {
    expect(WebpConverter::siblingPath('covers/a.b.png'))->toBe('covers/a.b.webp')
        ->and(WebpConverter::siblingPath('a.jpg'))->toBe('a.webp');

    $dir = auditTempDir();
    $image = imagecreatetruecolor(1600, 900);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 10, 120, 200));
    imagepng($image, $dir.'/cover.png');

    expect(WebpConverter::convert($dir.'/cover.png', $dir.'/out/cover.webp', 800, 80))->toBeTrue();

    $size = getimagesize($dir.'/out/cover.webp');
    expect($size)->not->toBeFalse()
        ->and($size[0])->toBe(800)
        ->and($size[1])->toBe(450)
        ->and($size['mime'])->toBe('image/webp');

    file_put_contents($dir.'/rusak.png', 'bukan gambar');
    expect(WebpConverter::convert($dir.'/rusak.png', $dir.'/rusak.webp'))->toBeFalse()
        ->and(WebpConverter::convert($dir.'/tidak-ada.png', $dir.'/x.webp'))->toBeFalse();
})->skip(fn () => ! WebpConverter::isSupported(), 'GD tanpa dukungan WebP');

it('FontPreload hanya memilih subset latin Outfit dan Plus Jakarta Sans dari manifest', function () {
    $dir = auditTempDir();
    file_put_contents($dir.'/manifest.json', json_encode([
        'a' => ['file' => 'assets/outfit-latin-ext-wght-normal-AAA.woff2'],
        'b' => ['file' => 'assets/plus-jakarta-sans-latin-wght-normal-BBB.woff2'],
        'c' => ['file' => 'assets/outfit-latin-wght-normal-CCC.woff2'],
        'd' => ['file' => 'assets/app-DDD.css'],
        'e' => ['file' => 'assets/plus-jakarta-sans-vietnamese-wght-normal-EEE.woff2'],
    ]));
    file_put_contents($dir.'/rusak.json', '{{{');

    expect(FontPreload::files($dir.'/manifest.json'))->toBe([
        'assets/outfit-latin-wght-normal-CCC.woff2',
        'assets/plus-jakarta-sans-latin-wght-normal-BBB.woff2',
    ])
        ->and(FontPreload::files($dir.'/tidak-ada.json'))->toBe([])
        ->and(FontPreload::files($dir.'/rusak.json'))->toBe([]);
});
