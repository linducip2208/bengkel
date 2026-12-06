# FEATURE-SCORING (bobot: logika 25, integritas 15, security 15, test 20, UI 10, edge 10, docs 5)

Skor = hasil audit 06-Dec-2026 setelah fix batch-1. Bukti = file + test.

| Modul | Awal | Akhir | Status | Bukti |
|---|---:|---:|---|---|
| Booking | 82 | 82 | - | BookingController, ApiBookingController, test bisnis |
| Check-in/Inspection/Checklist | 85 | 85 | - | ServiceService, Finding/ObservationService, Checklist*Test |
| Job Card / Work Order | 84 | 84 | - | JobcardService, Service model workflow 0-12 |
| Technician assign/timer | 82 | 83 | fix QC bulk-update | WorkshopFlowService::submitQc, WorkTask*Test |
| QC & Rework | 86 | 88 | fix bulk-update | QcClosureTest, QcFailureDoesNotResolveFindingTest |
| Estimate & Approval | 92 | 92 | - | ~30 Estimate*Test |
| Gate Pass / Release | 84 | 87 | fix destroy-409 | GatePassController, GatePassEligibilityService |
| Inventory & stock | 90 | 90 | - | StockService, Inventory*Test, StockRollbackTest |
| Warehouse transfer | 65 | 65 | PARTIALLY, dual-ledger | WarehouseController — butuh unifikasi (ditunda, berisiko) |
| Procurement PO/PR/retur | 85 | 85 | - | PurchaseOrderWorkflow/ReceiptService |
| Hutang supplier/AP payment | 40 | 40 | NOT IMPLEMENTED | hanya jurnal AP; tanpa modul aging/pelunasan |
| POS & SellReturn | 90 | 90 | - | PosService, PosCheckoutTest, SellReturnGuardTest |
| Invoice & void/realign | 88 | 88 | - | InvoiceService, InvoiceEdit/VoidTest |
| Payment idempotency | 92 | 92 | - | PaymentService, Payment*IdempotencyTest |
| Auto-journal & balancing | 88 | 90 | fix journalIncome | AutoJournalService::journalIncome, JournalBalanceTest |
| Laporan GL/TB/PL/Neraca/AR | 80 | 87 | fix COGS double-count | ReportController profitLoss + FinalizationFixesTest |
| Kas/Bank/Petty/Budget | 62 | 63 | PARTIALLY | BankAccount stagnan; income kini berjurnal |
| Tutup buku | 20 | 20 | NOT IMPLEMENTED | tanpa period lock |
| Multi-branch isolation | 90 | 90 | - | BranchIsolationFailClosedTest (12 skenario) |
| API & backward-compat | 88 | 88 | - | ApiIntegrity/WorkshopContract/SecurityTest |
| Customer portal | 78 | 84 | fix throttle+pwd | CustomerPortalTest + FinalizationFixesTest |
| Notification/queue | 65 | 65 | PARTIALLY sinkron | NotificationService, SchedulerSmokeTest |
| Security (authz/upload/XSS/CSRF) | 88 | 89 | fix portal | SecurityHardeningTest, ApiSecurityTest |
| UI/UX | 80 | 80 | - | blade Tailwind, perlu audit visual lanjutan |

Aturan 100/100: tidak ada modul yang diklaim 100. Syarat (no critical, no high-risk, edge teruji, regression hijau) belum terpenuhi untuk tutup buku, AP payment, warehouse-unifikasi, arus-kas PSAK.
