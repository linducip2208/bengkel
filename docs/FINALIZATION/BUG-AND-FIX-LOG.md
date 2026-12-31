# BUG-AND-FIX-LOG (batch-1 06-Dec + batch-2 POS 07-Dec-2026)

## Batch-2 (POS + MySQL gate)
7. POS recall IDOR: `GET /pos/held/{id}` tanpa cek pemilik. Fix: `abort_unless(user_id)` 403 (PosController::recall). Bukti: PosSecurityFixesTest::recall.
8. Idempotency pre-check lintas cabang: `Invoice::where(key)` tanpa scope branch. Fix: scope ke session branch (PosController::checkout).
9. Tutup sesi tak atomik: denominasi + update sesi transaksi terpisah. Fix: 1 DB::transaction.
10. Unique ganda idempotency_key: global unique (migrasi 08-26) vs composite (branch,key) (migrasi 08-28) — key sama beda cabang → violation + ModelNotFound tak tertangani. Fix: migrasi 2026_12_07 cabut global unique saja (non-destruktif). Bukti: PosSecurityFixesTest::idempotency + migrate MySQL DONE.
11. MySQL fresh migration FAIL (`Unknown column paid_at in invoices`): `add_void_to_invoices` pakai `after(paid_at)` yang tak ada. Fix: guard Schema::hasColumn. Bukti: migrate:fresh --seed MySQL sukses penuh.
12. PseoCommercialTest gagal pasca-redesain landing (ekspektasi H1 lama). Fix: assertion diselaraskan ke copy mockup baru.

1. Laba-rugi double-count COGS (HTML/PDF + report-data). Sebab: expense type mencakup akun 5100. Excel sudah benar. Fix: samakan filter exclude 5100/COGS di profitLoss() + profitLossReportData() (ReportController.php). Bukti: FinalizationFixesTest::profit_loss_query_excludes_cogs.
2. QC hanya update task pertama (risiko duplikat legacy). Sebab: first() padahal submitQc menerima taskId. Fix: bulk-update semua task paket ke qc_passed / reopen READY (WorkshopFlowService.php). Relasi HasOne + UNIQUE sehingga setara untuk data normal.
3. GatePass destroy hapus pass yang sudah out tanpa guard. Fix: abort 409 bila status out (GatePassController.php). Bukti: FinalizationFixesTest::gate_pass_out.
4. Manual Income tidak berjurnal (GL vs laporan finansial divergen). Fix: AutoJournalService::journalIncome (Dr Cash / Cr Service Revenue, idempotent) + IncomeService::create dalam transaksi. Payment/pos Income langsung (Income::create) tidak diubah agar tak double. Bukti: FinalizationFixesTest::manual_income_journal.
5. Portal: route dashboard/invoice/service/upload/change tanpa throttle; changePassword tanpa verifikasi lama. Fix: throttle 60,1 (baca) / 10,1 (tulis) + wajib current_password bila portal_password sudah ada (routes/web.php, CustomerPortalController.php). Bukti: FinalizationFixesTest::portal_change_password.
6. Pint fail InvoiceController (pre-existing). Fix: pint auto-fix. PHPStan 8 error import Income + 1 nullsafe. Fix: use App\Models\Income + ->name. Hasil: Pint passed, PHPStan 0 errors.

## Batch-3 (operasional, HRM & security — 28-Dec-2026, working tree)
13. CRUD lintas cabang: budget, jam operasional, hari libur, petty cash, washbay, equipment, dan user kini memakai branch scope/allowlist; role dan assignment cabang user dibatasi sesuai akses aktor. Form edit tetap bisa menyimpan data lama pada cabang yang sudah dinonaktifkan tanpa membuka akses ke cabang lain.
14. Washbay: mutasi status, pemakaian, dan pelepasan berjalan dengan row lock; service harus aktif dan satu cabang; service yang sedang dipakai tidak bisa diganti dari form edit sebelum washbay dilepas. Catatan regresi: `WorkshopFacilitiesTest`.
15. HRM/komisi: roster, payroll, slip, dan aksi cuti dibatasi ke user yang seluruh assignment cabangnya terlihat; clock-in/out memvalidasi lokasi dan timestamp; payroll tidak membuka ulang slip paid; cuti overlap ditolak; pembayaran komisi hanya untuk service selesai dan timer idempoten.
16. Finance: petty cash mendukung tipe replenish dengan validasi nominal/filter dan migrasi enum additive; budget memvalidasi periode, nominal, duplikasi, dan akses cabang.
17. Settings/security: secret SMTP/WhatsApp/SMS tidak dikirim balik ke view, field kosong mempertahankan secret; upload logo dibatasi; backup download memakai permission + filename/path validation; error internal webhook tidak diekspos.
18. Fasilitas/audit: log maintenance equipment, validasi batas kolom, filter email log, dan escaping isi pesan ditambahkan/diperketat.
19. User/base salary: field gaji pokok hanya dapat ditulis oleh pemegang permission payroll; regression test menolak privileged-field mass assignment dan perubahan user lintas cabang.
20. Payment callback: signature HMAC wajib secara default dan callback tanpa konfigurasi signature gagal tertutup; status payment link expired commit sebelum exception; event non-paid terlambat tidak menurunkan status `paid`, dan replay paid tidak mengubah `paid_at`. Regression juga mengunci signature invalid, amount mismatch, dan idempotensi pembayaran.
21. Halaman PSEO 410: exception handler production sebelumnya mengganti dedicated view dengan halaman generik; kini status 410 memakai `errors.410` agar tautan kurasi dan `noindex, follow` tampil konsisten.

Bukti batch-3: `CrudFormRegressionTest`, `BranchOperationsTest`, `CommissionWorkflowTest`, `EmailLogWorkflowTest`, `FinanceOperationsTest`, `HrmWorkflowTest`, `SettingsSecurityTest`, `WorkshopFacilitiesTest`, `PaymentWebhookIdempotencyTest`, dan `PseoCommercialTest`. Full suite SQLite 28-Dec-2026: 560 tests (559 passed, 1 skipped); isolated MySQL 8.4.9 setelah `migrate:fresh --seed --force`: 560/560, 2,465 assertions. Targeted branch/facility/HRM 28/28, payment callback 6/6, dan PSEO 7/7. Perubahan belum di-commit; staging/perangkat tetap gate eksternal.
