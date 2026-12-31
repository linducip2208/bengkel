# FEATURE-INVENTORY (baseline source code 06-Dec-2026; addendum 28-Dec-2026)

Legenda: IMPLEMENTED / PARTIALLY / NOT IMPLEMENTED.

## Workshop operation
- Booking (public+admin+API, convertToService): IMPLEMENTED — BookingController, ApiBookingController, Service Booking::convertToService.
- Check-in / startService / advanceWorkflow: IMPLEMENTED (gap: tidak wajib odometer/BBM/foto).
- Inspection / findings / observation points: IMPLEMENTED.
- Checklist save/print/progress: IMPLEMENTED (warning bila <100%, bukan blocker — by design).
- Job Card: IMPLEMENTED (tipis, delegasi ke JobcardService).
- Work Order (=Service model, workflow 0–12): IMPLEMENTED.
- Technician assignment + timer/pause + skills: IMPLEMENTED (gap: assign tidak cek skill/ketersediaan).
- QC submitQc + resolve finding: IMPLEMENTED (fix Dec06: bulk-update semua task paket agar duplikat legacy tak tertinggal).
- Rework (cabang QC_FAILED): IMPLEMENTED implisit (tanpa entitas sendiri).
- Gate Pass + eligibility: IMPLEMENTED (fix Dec06: destroy 409 bila status out).
- Vehicle Release (markExit side-effect): PARTIALLY (tanpa BAST mandiri; print PDF dipakai sebagai dokumen keluar).

## Estimate & approval
- Estimasi draft/sent/approve/reject/partial/revise/expire/convert: IMPLEMENTED (~30 file Estimate*Test).

## Inventory / Procurement / POS
- Produk, kartu stok, StockService choke-point, anti-negatif, min-stock/reorder, reservasi/release/consume, adjustment/opname approval: IMPLEMENTED.
- Transfer gudang (warehouse_stocks): PARTIALLY — dual ledger, tidak menyentuh stock_records (risiko selisih; belum diunifikasi agar aman).
- COGS journal otomatis: IMPLEMENTED; moving-average cost: NOT IMPLEMENTED (cost_price statis).
- Supplier, PR, PO + partial receiving, pembelian langsung, retur beli: IMPLEMENTED.
- Supplier invoice / hutang / pelunasan AP / aging AP: NOT IMPLEMENTED (hanya jurnal AP).
- POS terminal/session/checkout/idempotency/held: IMPLEMENTED. Sale manual web: dialihkan ke POS (by design). Retur jual: IMPLEMENTED.

## Invoice / Payment / Accounting
- Invoice + DP + diskon + void (paid & unpaid) + realign AR/COGS: IMPLEMENTED.
- Payment idempotent + overpay guard + Income per payment: IMPLEMENTED.
- Auto-journal AR/Revenue/COGS/Payment/Purchase/Expense/Return/Adjustment: IMPLEMENTED.
- Manual Income journal: IMPLEMENTED (fix Dec06: journalIncome simetris journalExpense, via IncomeService).
- CoA/Journal manual + balancing: IMPLEMENTED. GL/TB/PL/Neraca/AR-aging/cash-flow: IMPLEMENTED.
- Laba-rugi double-count COGS (HTML/PDF): BUG → FIXED Dec06 (samakan logika Excel yang sudah benar).
- Kas/Bank: PARTIALLY (BankAccount stagnan, rekonsiliasi dari Income/Expense bukan jurnal; payment pilih akun generik).
- Petty cash tanpa jurnal, budget tanpa variance, tutup buku: PARTIALLY / NOT IMPLEMENTED.
- Pajak di jurnal (PPN terpisah): NOT IMPLEMENTED (terabsorpsi ke revenue). Multi-currency: NOT IMPLEMENTED.

## Cabang / API / Portal / Notifikasi / System
- Auth session + 2FA web/API + throttle: IMPLEMENTED.
- Role/permission Spatie + can.perm/module + Gate: IMPLEMENTED. Policies resource: NOT IMPLEMENTED (diganti middleware+Gate — memadai).
- Branch isolation fail-closed + 12-skenario test: IMPLEMENTED. User multi-branch: IMPLEMENTED.
- API Sanctum v1 (~110 endpoint), validation allowlist, ClampPerPage, N+1 guard: IMPLEMENTED. config/api.php stale: KNOWN (acuan = routes/api.php + FLUTTER-API-CONTRACT.md).
- Customer portal login/dashboard/invoice/service/upload-proof: IMPLEMENTED (fix Dec06: throttle semua route portal + changePassword wajib current_password bila sudah set).
- Activity log manual-call: PARTIALLY (bukan observer global). Queue default database, scheduler 12 jadwal: PARTIALLY (kirim sinkron, tanpa retry/backoff).
- File upload: web privat (local) + API validasi mime/size + branch-scope: IMPLEMENTED (foto kendaraan di public = roadmap).
- XSS/CSRF/SecurityHeaders/rate-limit/webhook HMAC: IMPLEMENTED.

## Addendum 28-Dec-2026 (working-tree changes, regression-tested)
- Business hours, hari libur, budget, petty cash, washbay, dan equipment: branch-scoped CRUD dan validasi input; washbay memakai state guard/row lock; equipment memiliki maintenance log.
- HRM: clock-in/out, payroll berbasis base salary, status pembayaran slip yang tidak dapat dibuka ulang, validasi overlap/transisi cuti, dan branch scope pada roster, payroll, slip, serta aksi cuti.
- Komisi teknisi: timer idempoten; payout tunggal/batch hanya untuk service selesai; report dibatasi branch.
- Settings/admin: masking secret, upload logo terbatas, backup download tervalidasi, filter email log, dan user/role/branch management dengan proteksi privileged fields.
- Petty-cash replenishment: didukung; jurnal petty cash dan tutup buku tetap PARTIALLY / NOT IMPLEMENTED sebagaimana baseline.
- Bukti regression lokal 28-Dec-2026: SQLite 560 tests (559 passed, 1 skipped) dan isolated MySQL 8.4.9 fresh migration + full suite 560/560. Staging MySQL dan UI/hardware QA masih menunggu.
