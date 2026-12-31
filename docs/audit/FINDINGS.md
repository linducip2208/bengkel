# FINDINGS V11 — diferensiasi SEBELUM vs SESUDAH (semua diverifikasi di kode)

## P0 — ditemukan & DIPERBAIKI dalam sesi ini
1. **SyntaxError fatal settings**: duplikat `const input` satu scope mematikan seluruh blok script settings (views/settings/index.blade.php:417+420). → Dihapus satu, regression test SettingsPageTest.
2. **SSRF printer**: `printer_ip/port` mentah dari request → socket TCP arbitrer (PrintController::resolvePrinter). → Allowlist printer aktif terdaftar, 422 jika tidak cocok + test.
3. **IDOR unduhan media**: download tanpa cek parent (MediaAttachmentController). → Branch-scope check via parent (404 lintas cabang) + test.
4. **Sesi nonaktif tetap berlaku**: token/sesi lama lolos per-request. → Middleware EnsureActiveUser (web+api) + test 401/redirect.
5. **Deadlock workflow 6 (Waiting Parts)**: advance +1 selalu gagal, tanpa jalan kembali. → advance dari 6 kembali ke 5 (sesuai WORKFLOW_TRANSITIONS) + test.
6. **Advance finansial tanpa dokumen**: 8→9 tanpa invoice, 9→10 tanpa pelunasan. → Guard invoice-ada + payment_status==2 + test.

## P0 — TERBUKTI tapi DITAHAN (D1/D2 keduanya sudah diimplementasi — no. 10/11 di atas; nihil P0 terbuka di level kode)
7. ~~**Double-decrement stok lintas jalur**~~ — SELESAI, pindah ke no. 11.
8. ~~**Void invoice ber-payment**~~ — SELESAI, pindah ke no. 10.
9. **2FA bypass via API**: login API terbit token tanpa OTP. Perlu endpoint challenge OTP mobile (keputusan produk) - DIPERBAIKI ronde ini: challenge OTP+tambah kolom+test.
10. **Void invoice ber-payment** - DIPERBAIKI 2026-10-28 (D2 opsi A): `POST /invoices/{invoice}/void`, restore stok, reverse jurnal AR/HPP/payment, refund PaymentRecord negatif + Income offset, riwayat dipertahankan, InvoiceVoidTest 4/4.
11. **Double-decrement stok lintas jalur** - DIPERBAIKI 2026-10-28: `EstimateService::convertToInvoice` hanya decrement sisa yang belum dikonsumsi servis tertaut (`unconsumedQuantity`: event `usage` ref Service dikurangkan; tanpa pemakaian → perilaku lama). Aturan ini cerminan prinsip `executeComplete` (stok berkurang sekali, saat pakai). EstimateConvertStockDedupTest 3/3 (penuh/parsial/tanpa-konsumsi).

## P1 — DIPERBAIKI
- Menu sidebar tanpa @can (Leave/Permission, Skill, Bank, Rekonsiliasi, Budget, Printer, Numbering) + quick action service/invoice pakai .create.
- Notifikasi `href="#"` → span; aria-label hamburger/search/bell/global; login link SSR; og:image; label error guest.
- Field mati customer city/postal (migrasi + validasi + fillable + test); vehicle notes→description + @error keys + tampilkan plat (5 file + test).
- Modal tambah user: old()/error/reopen (test).
- Stock opname loop → transaksi atomik + urutan deterministik.
- `User::withRole` anti-crash di 7 titik (booking publik 500 saat role hilang + test LicenseGate).
- N+1 laporan: batch lookup teknisi/produk + GROUP BY per cabang/bulan (test ReportsAggregationTest).
- Eager load workflow di index servis + withCount customer.
- Prefix nomor pembelian PB- vs PO purchase-order (cegah tabrakan tekstual).
- Hapus Tenant\SaleController + 4 view yatim (0 referensi, test 0).
- Double-submit: disable-on-submit payments/purchases/checkout + hint kurang-bayar POS.
- over-refund retur: guard ada → kunci dengan test.
- Login portal customer: nomor HP ternormalisasi (+62…) tidak cocok format cari mentah → semua login portal gagal; cocokkan format normal + lawas (CustomerPortalTest 6/6: login default, throttle 429, isolasi invoice).

## P1 — TERBUKA (kebijakan produk / SOP)
- Mass-assignment fillable luas: controller memakai validated allowlist; kini ada regression anti-mass-assign untuk field privileged customer/user (`CrudFormRegressionTest`, update 28-Dec-2026).
- Customer portal: login sudah dibatasi 10 percobaan/menit, tetapi password awal enam digit terakhir HP deterministik; perlu keputusan enrollment/reset yang lebih kuat (mis. OTP).
- Gate Pass bisa dicetak sebelum lunas (by design? perlu SOP).

## P2/P3 — DIPERBAIKI (pilihan aman)
Dark-mode scoping enterprise CSS; thead sticky absensi; filter lanjutan estimates (details); reset di 40+ filter GET; ikon alt/aria; thead sticky; localStorage try/catch (layout); SW hanya GET; kalender responsif + noscript; slip gaji (tombol cetak/kop/status/baris nol); ringkasan cetak invoice; composer lint/stan; docs count sync; N+1 time-entries di laporan teknisi/paket (eager + pakai relasi loaded, batas query di TimeReportTest); production PSEO 410 kini memakai dedicated view agar link kurasi/noindex tampil.

## P2/P3 — DITAHAN
CSP (berisiko matikan inline JS), profiling volume time-report (relasi sudah eager-load dan query-count diuji), stockReport agregat PHP (bounded katalog), purchases vs PO duplikasi menu (navigasi), settings save-per-tab kompleks (cukup sticky+ingat tab), kalkulasi di view invoices (finansial), format tanggal campur di luar komisi, backup-restore drill, duplikasi helper test. HRM payroll read queries kini dibatch; writes per slip belum di-benchmark. RequirePair untuk web sudah terintegrasi; API sengaja dikecualikan sesuai keputusan D4.
