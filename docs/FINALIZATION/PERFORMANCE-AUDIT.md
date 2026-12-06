# PERFORMANCE-AUDIT

- N+1: dijaga via with()/eager-load di QC/show/dashboard/API; ApiSecurityTest assert estimates index <25 query. ClampPerPage 1–100 anti scraping.
- Index: UNIQUE + FK di invoice/journal/payment/stock/task; branch_id ter-scoping global (pastikan index branch_id di tabel besar — verifikasi EXPLAIN sebelum prod).
- Berat: laporan agregat per-akun (profit-loss/balance) N+1 ringan tapi O(akun); cache dilarang untuk data cabang/pelanggan tanpa key branch+user.
- Queue: default database; scheduler 12 jadwal. Kirim notifikasi sinkron (WA/email) = risiko latensi; rekomendasi ShouldQueue + retry/backoff (belum dikerjakan batch-1).
- Belum diukur: profiling dashboard/report dataset besar + MySQL EXPLAIN. Tandai NOT VERIFIED untuk klaim 100.
