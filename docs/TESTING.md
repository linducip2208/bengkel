# TESTING — Bengkel Paten

- Runner: `php artisan test` (PHPUnit, sqlite `:memory:`; terakhir 560 tests: 559 passed, 1 skipped, 0 failed pada 28-Dec-2026).
- Kualitas: `vendor/bin/pint --test`, `vendor/bin/phpstan analyse` (level 5, 0 error), `php artisan view:cache`, `npm run build`.
- Cakupan: unit, feature, API, otorisasi, keamanan (IDOR/BOLA, 429, CORS,
  tampering), database (fresh+seed sqlite & MySQL), workflow E2E
  (`EndToEndWorkshopFlowTest`), akuntansi, inventory (race), POS, payment
  (idempotency + webhook), isolasi cabang.
- Aturan: jangan hapus test agar CI hijau; perbaiki → uji ulang → regresi penuh.
- CI: `.github/workflows/ci.yml` (PHP 8.3 + job MySQL, Pint, PHPStan,
  audit non-blocking, build frontend).
- MySQL lokal terisolasi 28-Dec-2026: MySQL 8.4.9, `migrate:fresh --seed --force`,
  full suite 560/560 (2,465 assertions) pada schema temporary `bengkel_test`.
  Tetap jalankan migrasi non-destruktif dan smoke test di staging sebelum rilis.
