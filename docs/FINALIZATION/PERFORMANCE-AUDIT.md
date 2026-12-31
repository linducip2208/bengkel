# PERFORMANCE-AUDIT

- N+1: dijaga via with()/eager-load di QC/show/dashboard/API; ApiSecurityTest assert estimates index <25 query. Payroll generation batches attendance, commission, and existing-slip reads into one query each (HrmWorkflowTest); writes remain one per slip.
- Index: UNIQUE + FK di invoice/journal/payment/stock/task; branch_id ter-scoping global (pastikan index branch_id di tabel besar — verifikasi EXPLAIN sebelum prod).
- Berat: laporan agregat per-akun (profit-loss/balance) N+1 ringan tapi O(akun); technician report membaca semua task, work-package report dibatasi 200 package tetapi time-entry set dapat besar. Keduanya eager-load dan punya batas query regression; profiling dataset representatif tetap diperlukan. Cache dilarang untuk data cabang/pelanggan tanpa key branch+user.
- Queue: default database; scheduler 12 jadwal. Kirim notifikasi sinkron (WA/email) = risiko latensi; rekomendasi ShouldQueue + retry/backoff (belum dikerjakan batch-1).
- Belum diukur: profiling dashboard/report dataset besar + MySQL EXPLAIN. Tandai NOT VERIFIED untuk klaim 100.
