# DEPLOYMENT-CHECKLIST

- [ ] Full suite hijau (sqlite) + MySQL integration hijau (bengkel_test) + Pint + PHPStan + frontend build.
- [ ] Backup DB prod sebelum migrate; jalankan migrate (bukan fresh) di staging yang menyerupai prod; verifikasi rollback aman.
- [ ] .env prod: APP_ENV=production, APP_DEBUG=false, DB/QUEUE/CACHE/MAIL benar; kunci API WA/payment terisi via env (tanpa commit secret).
- [ ] OPcache + config/route/view cache; storage permission; scheduler cron aktif; queue worker aktif (database).
- [ ] Smoke: login, booking→service→estimate→approve→QC→invoice→payment→gate-pass; POS checkout; PO receiving; laporan GL/TB/PL.
- [ ] Verifikasi API mobile terhadap FLUTTER-API-CONTRACT; throttle + Sanctum expiry 30 hari.
- [ ] Batasan diketahui: tanpa tutup buku (backdate mungkin), tanpa AP payment/aging, warehouse dual-ledger, kas/bank belum rekonsil jurnal, arus kas bukan PSAK — dokumentasikan ke owner sebelum go-live.
