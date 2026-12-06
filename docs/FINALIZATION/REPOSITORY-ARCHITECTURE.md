# REPOSITORY-ARCHITECTURE — Bengkel Paten Workshop ERP

- Repo: https://github.com/linducip2208/bengkel, branch `main` (HEAD e2dc86f saat audit, + uncommitted fix Pint/Report/QC/GatePass/Income/Portal).
- Laravel 13.35.0, PHP 8.3.30, Sanctum 4.3, Spatie Permission 7.4, DomPDF, Maatwebsite Excel, ESC/POS.
- Env: DB_CONNECTION=mysql (prod `bengkel_paten`), tests sqlite :memory:, QUEUE/CACHE database/array di CI.
- Struktur: `app/Models` 137 file, `app/Http/Controllers/Tenant` ~90, `Api` 21, `app/Services` (StockService choke-point, AutoJournalService, Invoice/Payment/Pos/WorkshopFlow...), `routes/web.php` ~65KB / `api.php` v1 ~17KB, `database/migrations` 162, `tests/Feature` ~110+ file + Unit 3, `resources/views` blade server-render + Vite/Tailwind 4.
- Pola kunci: HasBranchScope fail-closed (BranchScope + BranchAccess), `can.perm` / `can.module` + Gate::before super_admin, DocumentNumberService lockForUpdate, StockService lockForUpdate + UNIQUE(product), Journal balanced + UNIQUE(reference,entry_type), idempotency_key untuk payment/POS/estimate.
- CI (.github/workflows/ci.yml): migrate:fresh --seed (sqlite) → Pint → PHPStan level 5 → route:list + config:cache → composer audit → artisan test; job frontend npm build; job MySQL 8.4 migrate:fresh --seed + full suite.
- Baseline saat mulai: Pint FAIL (InvoiceController), PHPStan 0 error di baseline tapi 1 error aktual di InvoiceController:340 + 8 setelah tambah journalIncome (diperbaiki → 0). Full suite dijalankan ulang 06-Dec-2026 (lihat TEST-RESULTS.md).
