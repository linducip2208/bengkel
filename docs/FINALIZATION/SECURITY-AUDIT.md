# SECURITY-AUDIT (06-Dec-2026)

- Auth: session regenerate + is_active filter; 2FA OTP hash 10 mnt (web session + API Cache 428/verify); login/customer-login/2FA throttle:10,1; API throttle:120,1.
- Authz: Spatie (~80 modul), can.perm/can.module, Gate::before super_admin + 10 Gate::define, inline abort_unless di QC/task/finding/observation. Tanpa Policies resource (diganti middleware+Gate — diterima).
- Branch: HasBranchScope fail-closed; spoof branch_id → AuthorizationException; restricted tanpa konteks → 1=0; zero-assignment → denied. 12 skenario BranchIsolationFailClosedTest + ApiSecurityTest hijau (terakhir dijalankan ulang full suite Dec06 — lihat TEST-RESULTS).
- IDOR: route-model binding lewat BranchScope (asing=404); vehicle image findOrFail via parent; MediaAttachment findAccessibleAttachableOrFail + uploaded_by vs media.delete; portal withoutGlobalScopes+customer_id findOrFail (IDOR=404).
- Mass-assign: semua create/update pakai $validated allowlist; `CrudFormRegressionTest` kini mengunci field privileged customer/user (loyalty, portal password, email verification, base salary) terhadap mass assignment.
- Upload: API image|mimes:jpeg,png,webp|max:5120 nama acak; web mimes pdf/jpg/png/jpeg/doc/xls/xlsx|max:10240 ke disk local privat + download auth+branch; foto kendaraan di public = roadmap. Portal payment_proof image|max:5120 ke local, tanpa mutasi paid_amount.
- XSS/CSRF: SecurityHeaders, {{ }} escaped, {!! !!} hanya badge/server-generated/json/nl2br(e()), docs statis kurasi; CSRF aktif kecuali payment-callback/webhook (HMAC).
- Secrets: tidak ada hardcoded key/password/token di repo (verifikasi grep sebelum merge); .env tidak di-commit.
- Fix Dec06: portal throttle + current_password; gate-pass destroy 409.

## Addendum 28-Dec-2026
- Settings menyembunyikan secret saat render dan menjaga nilai tersimpan saat field password kosong; backup download memerlukan permission khusus serta filename/path yang tervalidasi.
- Role/user management membatasi role dan cabang yang dapat diberikan; payroll permission diperlukan untuk menulis base salary.
- Roster/payroll/slip/cuti HRM menggunakan visibilitas branch user yang fail-closed; user multi-cabang hanya terlihat bila seluruh assignment-nya termasuk dalam cakupan aktor.
- Callback payment mewajibkan HMAC secara default, memvalidasi nominal, idempotent, mempertahankan status/paid_at saat replay atau event terlambat, mengembalikan pesan generik, dan hanya mencatat detail exception ke log; regression mencakup signature hilang/tidak valid dan expiry.
- Dependency audit 28-Dec-2026: `composer audit` tidak menemukan advisory; `npm audit` melaporkan 0 vulnerability.
- Regression lokal: SQLite 560 tests (559 passed, 1 skipped) dan isolated MySQL 8.4.9 560/560 setelah fresh migration + seed. Staging dan browser QA belum dilakukan.
