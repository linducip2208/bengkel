# API-COMPATIBILITY

- Acuan: routes/api.php (prefix v1, auth:sanctum + throttle:120,1) + docs/FLUTTER-API-CONTRACT.md. config/api.php STALE — jangan dipakai.
- Kontrak dijaga: tidak ada perubahan field/status/auth pada batch-1. Perubahan hanya internal (jurnal income baru, guard destroy, query laporan, throttle portal).
- Regression: ApiIntegrityTest, ApiWorkshopContractTest, ApiSecurityTest, ApiTwoFactorTest wajib hijau sebelum merge.
- Public token flows (track/survey/invoice/approve/estimate/payment-callback/booking) tetap rate-limited + DRAFT=404 + histori immutable.
- Webhook: PaymentGatewayService::verifyCallback HMAC sha256 hash_equals fail-closed + idempotency test.
