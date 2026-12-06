# ACCEPTANCE-CRITERIA

## Workshop E2E
Booking → Check-in → Inspection → Checklist → Findings → WorkPackage → Estimate → Approve → Assign → Progress → QC → Invoice → Payment → GatePass → Release. Kriteria: status berurutan via canTransitionTo/advanceWorkflow, temuan hanya resolve setelah QC pass, invoice hanya dari item approved (EstimateToInvoiceApprovedItemsOnlyTest), stok terdedup saat konversi (EstimateConvertStockDedupTest).

## Inventory E2E
PO → Receiving → Stock increment → Reservation → Usage → Deduction → COGS → Journal. Kriteria: satu choke-point StockService lockForUpdate, UNIQUE(product), tolak negatif, history lengkap (Inventory/Concurrency/RollbackTest).

## Payment
Invoice → Partial → Outstanding → Full → Settlement → Journal. Kriteria: paid_amount == Σ PaymentRecord, 1 Income per payment, idempotency replay aman, no overpay (ReportingReconciliationTest, PaymentIdempotencyTest, FinalizationFixesTest::income_journal).

## Reject/Cancel
Reject estimate → cancel work → release reservation → status benar → tanpa invoice invalid (EstimateReject/Revision/PartialApprovalTest).

## QC
Completed → QC fail (wajib notes) → reopen READY → reassign → QC pass → eligible invoice (QcClosure/QcFailureDoesNotResolveFindingTest + bulk-update fix Dec06).

## Multi-branch
A tidak baca/tulis data B tanpa izin; branch_id spoof ditolak; restricted tanpa konteks fail-closed; token Sanctum terikat cabang (BranchIsolationFailClosedTest 12 skenario + ApiSecurityTest).

## API regression
Response/field/status/auth tetap kompatibel; FLUTTER-API-CONTRACT.md + ApiIntegrity/WorkshopContractTest hijau.

## Security
Unauthorized/priv-esc/IDOR/cross-branch/SQLi/XSS/CSRF/upload/mass-assign/rate-limit/sensitive-data diuji (SecurityHardening, ApiSecurity, Authorization, RefundAuthZTest). Tambahan Dec06: portal change-password wajib current_password + throttle; gate-pass out 409 on delete.
