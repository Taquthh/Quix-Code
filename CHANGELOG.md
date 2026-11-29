# Changelog

Semua perubahan penting didokumentasikan di sini. Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/)
dan versi mengikuti tag rilis pada blueprint (v0.0.1 untuk Tahap 0, dst.).

## [Unreleased]

### Ditambahkan
- Tahap 6 ditutup (sisi kode). T6-06: preload font latin lokal, sampul case study sebagai `<picture>` WebP + lazy load (`x-public.cover`, perintah `php artisan images:webp`), cache daftar Home/Works yang dibuang otomatis saat konten berubah (`QUIX_PUBLIC_CACHE_TTL`), SortableJS dimuat dinamis, cache sitemap/robots, kompresi dan cache aset di `.htaccess`, skrip `npm run perf` (Lighthouse mobile, tulis `docs/performance-report.md`). T6-08: sign-off ahli hukum terikat versi dokumen (`QUIX_LEGAL_REVIEWER`, `QUIX_LEGAL_REVIEWED_AT`, `QUIX_LEGAL_REVIEWED_TERMS_VERSION`, `QUIX_LEGAL_REVIEWED_PRIVACY_VERSION`) dan tampil di halaman Privasi/S&K. T6-10: tim lewat `QUIX_TEAM` (JSON), sign-off konten (`QUIX_CONTENT_REVIEWER`, `QUIX_CONTENT_REVIEWED_AT`), `php artisan public:audit` (tautan mati, anchor, placeholder), `php artisan release:check` (gerbang otomatis Tahap 6), `PublicPortfolioSeeder` dipanggil `DatabaseSeeder` di local/testing.
- Tahap 2 ditutup. T2-06: PDF invoice server-side lewat job `GenerateInvoicePdf` (antrean `pdf`, dompdf) tersimpan di disk privat; isi memakai partial yang sama dengan halaman cetak; rute `admin.invoices.pdf` dengan otorisasi sama seperti cetak. T2-10: tampilan pipeline lead per status (`?view=board`) dan tes duplikat WhatsApp. T2-11: widget piutang dimuat lazy dengan skeleton. **Jalankan `composer update dompdf/dompdf` dan `php artisan migrate`.**
- Tahap 1 ditutup: log audit append-only (`ActivityLog` + `AppendOnlyBuilder`) dan trait `Auditable` untuk nominal invoice, pembayaran, dan total quotation (T1-10).
- Tes arsitektur Pest: tanpa `dd`/`dump`/`ray`, `strict_types` di `app/`, factory, dan seeder (T1-12).
- `ProductionSeeder`: admin pertama, pengaturan bawaan (PPN 11%), template notifikasi; idempoten. Kolom `users.must_change_password` dan middleware `RequirePasswordChange` (T1-13).
- Komponen dasar `x-button`, `x-input`, `x-alert`, `x-skeleton`; state `loading` dan `error` pada `x-table` (T0-05).
- Halaman `/styleguide` (hanya local/testing) dengan state normal/kosong/loading/error dan uji teks 3x lebih panjang (T0-12).
- Tes paritas bahasa ID/EN dan pemeriksa teks hardcode di Blade (T0-11).
- `.env.example` lengkap per lingkungan, `README`, `CONTRIBUTING`, `docs/` (ADR, runbook, laporan kontras), template PR/issue, CI GitHub Actions (T0-07, T0-09, T0-13, T0-14).
- Skrip `composer qa` dan `scripts/contrast-check.mjs`.

### Diubah
- Database dev dan tes berpindah dari SQLite ke MySQL; tes memakai database `quixcode_test` (T0-02).
- Tombol hijau bertulisan putih memakai emerald-700 agar lolos WCAG AA 4,5:1 (T0-04).
- Teks persetujuan legal di form Start a Project kini lewat `__()` (T6-08e).

### Dihapus
- `public/hot` usang (menunjuk server dev Vite) dihapus dari paket.
- Tautan font CDN `fonts.bunny.net` dan plugin font Vite; `public/hot`, `public/build` lama, `database.sqlite`, view `Public/` ganda dan `welcome.blade.php` bawaan (T0-03).
- Kunci API nyata dari `phpunit.xml` (T0-14). **Putar (rotate) kunci kurs lama di penyedia.**

## [0.0.1] - dijadwalkan
- Tag penutup Tahap 0 setelah gate di bawah lulus (lihat `docs/runbook.md`, bagian Gate Tahap 0).
