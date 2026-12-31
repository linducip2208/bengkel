# PRODUCTION READINESS — UPDATE 28-Dec-2026

## Status: BELUM SIAP produksi
P0 double-decrement dan void-invoice yang disebut pada snapshot audit lama sudah ditutup pada level kode (lihat `FINDINGS.md`). Full suite dan migrasi sudah lulus pada MySQL lokal terisolasi; gate staging, browser/device, cetak hardware, dan backup-restore masih terbuka.

## Checklist deploy
- [x] Full suite lokal 28-Dec: SQLite 560 tests (559 passed, 1 skipped), isolated MySQL 8.4.9 560/560; Pint + PHPStan hijau
- [x] Migrasi 28-Dec additive dan memiliki `down()`; rollback data replenish menolak bila record sudah ada
- [x] `.env.example` dilengkapi (PRINTER_IP/PORT — ditambah sesi ini)
- [ ] Set di server: `SANCTUM_TOKEN_EXPIRATION` (mis. 57600), `SESSION_SECURE_COOKIE=true`, `APP_ENV=production`
- [ ] Jalankan migrasi non-destruktif di staging MySQL 8.4 dan pantau CI `tests-mysql` (local isolated MySQL `migrate:fresh --seed` + full suite sudah lulus; bukan pengganti staging)
- [ ] Backup drill: restore ke DB terpisah + catat hasil
- [ ] Browser QA: 1366x768, 1920x1080, tablet, mobile (landing, login, dashboard, POS, cetak)
- [ ] Uji cetak thermal ke hardware nyata + test-print
- [ ] Konfigurasikan HMAC callback untuk setiap payment gateway (header + secret) dan uji signed/invalid/duplicate/amount-mismatch/expiry di staging; callback fail-closed bila belum dikonfigurasi
- [x] P0 double-decrement/void-invoice ditutup pada level kode
- [x] Kebijakan stok dua tingkat terdokumentasi: koreksi cepat langsung dan opname formal dua tahap (`DECISION_BRIEFS.md`, D3); threshold tambahan memerlukan keputusan owner bila dibutuhkan
- [ ] Pantau CI GitHub Actions untuk commit ini (tests, frontend, tests-mysql)

## Bukti lokal terbaru
- Pint, PHPStan level 5, Blade cache, Vite build, dependency audit, SQLite full suite, isolated MySQL 8.4.9 full suite, dan `git diff --check` PASSED (lihat `docs/FINALIZATION/TEST-RESULTS.md`).
- Staging MySQL, konfigurasi gateway di staging, serta validasi yang membutuhkan data/perangkat nyata tetap belum dilakukan.
- Tidak ada migrasi, restore, atau operasi pada database produksi yang dijalankan pada ronde ini.

## Rollback
- Kode: `git revert <commit>` (tanpa force-push; branch main, push biasa setelah review).
- Migrasi baru: `down()` tersedia; base_salary/enum petty-cash dapat di-rollback (enum menolak rollback bila transaksi `replenish` sudah ada), begitu juga index dan kolom city/postal_code.
- Data: JANGAN rollback DB produksi; seed hanya untuk testing/staging.

## Monitoring pasca-rilis (rekomendasi, belum terpasang)
- Log error + queue failed; alert backup harian; cek scheduler `schedule:list`.
