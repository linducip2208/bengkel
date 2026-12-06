# TEST-RESULTS (update 07-Dec-2026)

- Pint: PASSED (`pint --test` bersih).
- PHPStan level 5: PASSED, 0 errors.
- Targeted: FinalizationFixesTest 4/4, PosSecurityFixesTest 2/2, MassAssignmentGuardTest 1/1, PseoCommercialTest 7/7 — sqlite :memory:.
- Full suite sqlite: 506 passed, 1 skipped (507 total, 2081 assertions) — 1 gagal awal (PseoCommercialTest ekspektasi copy lama) sudah diperbaiki → hijau.
- MySQL: `migrate:fresh --seed` PASSED penuh (root cause lama: `add_void_to_invoices` pakai `after(paid_at)` — diperbaiki 06-Dec). Full suite MySQL di `bengkel_verify`: **509/509 PASSED, 2096 assertions, TEST_EXIT=0** (07-Dec).
- Frontend build: PASSED (vite 8.3.3, manifest + css/js keluar).
- API regression: ApiIntegrity/WorkshopContract/SecurityTest termasuk dalam full suite di atas.
