# SECURITY REVIEW V11 — status 28-Dec-2026

## Metode
Review kode statis + regression test HTTP (bukan pentest eksternal). Tidak ada exploit ke sistem produksi. Secret tidak disentuh/dicetak.

## Terverifikasi AMAN (dengan test)
- SSRF printer: allowlist DB, input liar → 422 (`SecurityHardeningTest::test_print_unregistered_ip_rejected`).
- IDOR unduhan media: parent branch-scope, lintas cabang → 404 (`test_media_download_cross_branch_404`).
- Sesi nonaktif: per-request 401/redirect (`test_inactive_user_blocked_web_and_api`).
- Mass assignment: grep `$request->all()` → hanya SettingsService (KV admin-only), PurchaseOrder normalize (merge+validate), gateway callback (diteruskan, bukan mass-assign). `CrudFormRegressionTest` menolak perubahan field privileged customer/user; model fillable luas tetap perlu review controller berkelanjutan.
- Customer portal: login throttled `10/menit` dan `CustomerPortalTest` mengunci respons 429; IDOR invoice/customer diuji.
- Public token routes yang terdaftar memakai throttle per-route (umumnya 30/60 per menit); ini mitigasi tambahan, bukan pengganti token berentropi tinggi.
- API 2FA: challenge + verifikasi OTP diuji (`ApiTwoFactorTest`).
- Double-submit POS: idempotency key + UNIQUE + test double-POST 1 invoice.
- Over-refund: guard sold−returned + test.
- CSRF: aktif kecuali payment callback; callback memerlukan HMAC secara default, amount cocok, dan idempotensi/status terminal paid teruji. `webhooks/*` belum memiliki route; jika ditambahkan, wajib ada verifikasi autentikasi/signature.
- Security headers: nosniff, SAMEORIGIN, referrer, permissions-policy, COOP, HSTS (baru).
- Upload: mime+size+disk privat; nama file acak (store()).
- XSS: `{{ }}` dominan; `{!! !!}` tersisa hanya JSON hex-escaped (sales) + konten statis docs.

## Batas audit / risiko tersisa
- Token abadi bila `SANCTUM_TOKEN_EXPIRATION` kosong di prod (ops harus set; `.env.example` sudah 57600).
- Integrasi gateway di staging harus mengisi header signature + secret yang benar. Callback gagal tertutup bila signature belum dikonfigurasi, kecuali owner secara eksplisit menonaktifkannya untuk gateway yang memang tidak mendukung signature.
- CSP belum dipasang (risiko merusak inline JS bila gegabah).
- Customer portal: password awal deterministik dari enam digit terakhir nomor HP. Throttle sudah aktif, tetapi password tetap mudah ditebak bila nomor diketahui; alur enrollment/reset terverifikasi (mis. OTP) memerlukan keputusan produk.
- `SESSION_SECURE_COOKIE`/`encrypt` tergantung env (tidak di-force agar dev lokal tetap jalan).
- Mass-assign fillable luas tetap latent di luar field privileged yang sudah dikunci regression; lanjutkan review per-controller.
- Tidak ada pemindaian dependency berbayar; `composer/npm audit` non-blocking di CI. Hasil 28-Dec-2026: `composer audit` tanpa advisory; `npm audit` 0 vulnerabilities.
