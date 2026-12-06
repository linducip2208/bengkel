# SECURITY-AUDIT (06-Dec-2026)

- Auth: session regenerate + is_active filter; 2FA OTP hash 10 mnt (web session + API Cache 428/verify); login/customer-login/2FA throttle:10,1; API throttle:120,1.
- Authz: Spatie (~80 modul), can.perm/can.module, Gate::before super_admin + 10 Gate::define, inline abort_unless di QC/task/finding/observation. Tanpa Policies resource (diganti middleware+Gate — diterima).
- Branch: HasBranchScope fail-closed; spoof branch_id → AuthorizationException; restricted tanpa konteks → 1=0; zero-assignment → denied. 12 skenario BranchIsolationFailClosedTest + ApiSecurityTest hijau (terakhir dijalankan ulang full suite Dec06 — lihat TEST-RESULTS).
- IDOR: route-model binding lewat BranchScope (asing=404); vehicle image findOrFail via parent; MediaAttachment findAccessibleAttachableOrFail + uploaded_by vs media.delete; portal withoutGlobalScopes+customer_id findOrFail (IDOR=404).
- Mass-assign: semua create/update pakai $validated allowlist; fillable luas (Customer dst.) aman hari ini, satu create($request->all()) masa depan = eskalasi. Rekomendasi: tambah test anti-mass-assign khusus (belum ada).
- Upload: API image|mimes:jpeg,png,webp|max:5120 nama acak; web mimes pdf/jpg/png/jpeg/doc/xls/xlsx|max:10240 ke disk local privat + download auth+branch; foto kendaraan di public = roadmap. Portal payment_proof image|max:5120 ke local, tanpa mutasi paid_amount.
- XSS/CSRF: SecurityHeaders, {{ }} escaped, {!! !!} hanya badge/server-generated/json/nl2br(e()), docs statis kurasi; CSRF aktif kecuali payment-callback/webhook (HMAC).
- Secrets: tidak ada hardcoded key/password/token di repo (verifikasi grep sebelum merge); .env tidak di-commit.
- Fix Dec06: portal throttle + current_password; gate-pass destroy 409.
