# TEST-RESULTS (rerun lokal 28-Dec-2026)

- Pint: PASSED (`vendor/bin/pint --test`).
- PHPStan level 5: PASSED, 0 errors.
- Full suite SQLite `:memory:`: **560 tests, 559 passed, 1 skipped, 0 failed; 2,463 assertions**.
- Full suite isolated MySQL 8.4.9: **560/560 passed; 2,465 assertions**, after `migrate:fresh --seed --force` on a new local-only `bengkel_test` schema (28-Dec-2026).
- Targeted branch/facility/HRM regressions after the last fixes: **28/28 passed; 195 assertions**.
- Targeted payment-callback regressions: **6/6 passed; 20 assertions** (valid/replayed, out-of-order status, invalid or missing signature, amount mismatch, expiry, generic public error).
- Targeted PSEO regression: **7/7 passed; 45 assertions**; production 410 responses render the dedicated `errors.410` view with curated links.
- Blade compilation: PASSED (`php artisan view:cache`).
- Frontend build: PASSED (`npm run build`, Vite 8.4.6).
- Dependency audit: PASSED (`composer audit` found no advisories; `npm audit` found 0 vulnerabilities).
- API regression and workflow tests are included in the passing full suite.
- `git diff --check`: PASSED.
- MySQL verification used a fresh temporary data directory, loopback-only port 33317, and schema `bengkel_test`; the test server was shut down afterward. This validates the current migrations and suite locally, but does not replace staging configuration, backup/restore, or production-like checks.
- Browser/device QA, hardware printing, and backup-restore drill: NOT RUN; require browser/hardware or an isolated staging database.
