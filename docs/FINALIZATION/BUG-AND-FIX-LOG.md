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
