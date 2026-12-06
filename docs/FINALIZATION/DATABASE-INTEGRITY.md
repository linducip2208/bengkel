# DATABASE-INTEGRITY

- FK + UNIQUE + index: invoices.invoice_number UNIQUE, journal_entries(entry_number + UNIQUE reference_type/id/entry_type), payment_records(idempotency + reference_number UNIQUE), stock_records UNIQUE(product), service_work_tasks UNIQUE(package), PO received_quantity, idempotency branch+key.
- Decimal: money DECIMAL(15,2), qty desimal (migrasi use_decimal_quantities). Journal balancing guard abs(D-K)>=0.01 throw + test.
- Transaksi: StockService/InvoiceService/PaymentService/PosService/WorkshopFlowService pakai DB::transaction + lockForUpdate + retry UniqueConstraint (deterministic sort).
- Race: InventoryConcurrencyTest, EstimateNumberConcurrencyTest, PaymentIdempotencyTest, PosCheckoutTest.
- Soft delete: InvoiceItem/Income/Expense/Service dijaga (journalCogs whereNull deleted_at; realignInvoiceAccounting hapus AR/COGS lalu repost).
- Dilarang: migrate:fresh/db:wipe di DB berisi data. Fresh/seed hanya di DB testing kosong (sqlite :memory: CI, bengkel_test MySQL).
- Risiko tersisa: warehouse_stocks vs stock_records dual-ledger (belum disatukan); BankAccount.current_balance stagnan; tanpa period lock (backdate bebas); cost_price statis (tanpa moving-average).
