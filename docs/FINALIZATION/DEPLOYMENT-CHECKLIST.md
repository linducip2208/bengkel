# DEPLOYMENT-CHECKLIST

- [x] Local quality gates (28-Dec-2026): SQLite 560 tests (559 passed, 1 skipped); isolated MySQL 8.4.9 fresh migration + full suite 560/560; Pint, PHPStan, and frontend build passed.
- [ ] Backup DB prod sebelum migrate; jalankan migrate (bukan fresh) di staging yang menyerupai prod; verifikasi rollback aman.
- [ ] .env prod: APP_ENV=production, APP_DEBUG=false, DB/QUEUE/CACHE/MAIL benar; kunci API WA/payment terisi via env (tanpa commit secret).
- [ ] OPcache + config/route/view cache; storage permission; scheduler cron aktif; queue worker aktif (database).
- [ ] Smoke: login, booking→service→estimate→approve→QC→invoice→payment→gate-pass; POS checkout; PO receiving; laporan GL/TB/PL.
- [ ] Verifikasi API mobile terhadap FLUTTER-API-CONTRACT; throttle + Sanctum expiry 30 hari.
- [ ] Untuk setiap payment gateway, set secret + header signature callback dan uji success, signature salah/hilang, amount mismatch, replay, serta expiry di staging. HMAC wajib secara default; opt-out perlu persetujuan owner dan alasan kompatibilitas.
- [ ] Batasan diketahui: tanpa tutup buku (backdate mungkin), tanpa AP payment/aging, warehouse dual-ledger, kas/bank belum rekonsil jurnal, arus kas bukan PSAK — dokumentasikan ke owner sebelum go-live.
