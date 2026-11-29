# Runbook

## Gate Tahap 0 (sebelum tag v0.0.1)
- [ ] `composer qa` hijau di lokal dan CI.
- [ ] Clone bersih mengikuti README sampai `/` terbuka.
- [ ] `npm run build` lolos; tidak ada permintaan ke CDN font (DevTools > Network).
- [ ] `node scripts/contrast-check.mjs` lulus; laporan di `docs/contrast-report.md` dilampirkan di PR.
- [ ] Branch protection `main` aktif (lihat `docs/github-setup.md`).
- [ ] Pemindai rahasia hijau; kunci kurs lama diputar.
- [ ] `git tag v0.0.1 && git push --tags`.

## Database lokal
- Buat ulang dev: phpMyAdmin > drop `quixcode` > create (utf8mb4_unicode_ci) > `php artisan migrate --seed`.
- Tes gagal "Unknown database `quixcode_test`": buat database tersebut di phpMyAdmin.
- Cadangan manual: `mysqldump -u root -p quixcode > backup-$(date +%F).sql`.

## Antrean
- Jalankan worker: `php artisan queue:work --queue=critical,default,notifications,pdf`.
- Job gagal: `php artisan queue:failed`, ulang `php artisan queue:retry all`.
- Contoh Supervisor: `deploy/supervisor/quix-worker.conf`.

## Penjadwal
Tambahkan satu entri cron: `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`.

## Build aset
Setelah mengubah CSS/JS: `npm run build`. Jangan commit `public/build` maupun `public/hot`.

## Rotasi rahasia
APP_KEY, kata sandi DB, token GitHub, token WhatsApp, kunci kurs: ganti di penyedia, perbarui `.env` server, `php artisan config:clear`, catat tanggal di log keputusan blueprint.


## Seeder produksi (T1-13)

1. Isi di `.env`: `QUIX_ADMIN_EMAIL` (wajib), `QUIX_ADMIN_NAME`, `QUIX_ADMIN_PASSWORD` (opsional; kosong = acak, tampil sekali di konsol).
2. `php artisan migrate --force && php artisan db:seed --class=ProductionSeeder --force`
3. Login admin pertama: wajib ganti kata sandi, lalu aktifkan 2FA. Aman dijalankan ulang (idempoten).
4. Hapus `QUIX_ADMIN_PASSWORD` dari `.env` setelah seeding.


## Gate Tahap 6 (area publik)

Urutan di staging/produksi setelah `npm run build` dan `php artisan migrate`:

1. `php artisan images:webp` — buat pendamping WebP untuk sampul case study.
2. Isi `QUIX_TEAM`, lalu seed studi kasus bila perlu: `php artisan db:seed --class=PublicPortfolioSeeder` (hanya setelah pemilik menyetujui isinya).
3. Setelah ahli hukum benar-benar meninjau, isi `QUIX_LEGAL_*` (nama, tanggal YYYY-MM-DD, versi S&K dan Privasi yang ditinjau). Menaikkan `QUIX_TERMS_VERSION`/`QUIX_PRIVACY_VERSION` membatalkan sign-off. Setelah pemilik meninjau konten, isi `QUIX_CONTENT_*`.
4. `php artisan public:audit --external` — tautan mati dan placeholder (eksternal butuh internet).
5. `npm run perf -- --base=https://<staging>` — Lighthouse mobile >= 90, LCP < 2,5 dtk, CLS <= 0,1; membuat `docs/performance-report.md`.
6. `php artisan release:check` — harus LULUS semua; lalu tag `v1.1.0`.

Yang tetap manual: tinjauan hukum itu sendiri, validator sitemap/hreflang eksternal, dan uji kirim form di staging.
