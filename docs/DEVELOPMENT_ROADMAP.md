# DEVELOPMENT ROADMAP — Finora (Revisi Produk Personal Finance Tracker)

## Status Saat Ini

PHASE 0 (audit & arsitektur) selesai dan telah direvisi sesuai kebutuhan produk personal finance tracker. Dokumentasi:
- `docs/PROJECT_OVERVIEW.md` (kondisi proyek & cakupan MVP)
- `docs/ARCHITECTURE.md` (PostgreSQL exclusive, model transaksi sederhana, Money Location)
- `docs/DATABASE_DESIGN.md` (money_locations, transactions sederhana, tanpa CoA/jurnal formal)
- `docs/AI_ARCHITECTURE.md` (AI chat & receipt OCR sebagai input utama, draft confirmation)
- `docs/SECURITY_MODEL.md` (multi-tenancy sederhana untuk MVP, defense in depth)
- `docs/FINANCIAL_LEDGER_DESIGN.md` (model transaksi sederhana, bukan double-entry formal)
- `docs/DEVELOPMENT_ROADMAP.md` (dokumen ini)

Repository belum diubah (tidak ada perubahan kode, database, atau `.env`).

## Prasyarat Sebelum PHASE 1 (Database Provisioning)

**PostgreSQL harus di-provision sebelum PHASE 1 dimulai.** Tidak ada financial engine yang diimplementasikan menggunakan MySQL tanpa persetujuan eksplisit pengguna. Provisioning PostgreSQL **tidak dilakukan dalam task ini** (hanya dokumentasi strategi).

### Development (Windows)
- Opsi A (direkomendasikan): PostgreSQL Native Installer dari postgresql.org
- Opsi B: Docker Desktop (`postgres:15-alpine`)

### Production (VPS Ubuntu)
- `sudo apt install postgresql postgresql-contrib`
- Buat user `finora_app` dan database `finora_prod`
- Konfigurasi `pg_hba.conf` (scram-sha-256)

Setelah PostgreSQL tersedia, `.env` dapat disesuaikan (hanya setelah persetujuan pengguna):
```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=finora_dev (atau finora_prod)
DB_USERNAME=...
DB_PASSWORD=...
```

## Roadmap (kronologis, satu phase sekaligus)

### PHASE 0 — Audit & Arsitektur ✅ SELESAI (Revisi Produk)
- Inspeksi repository, dependensi, frontend stack, konfigurasi database, routes, components, tests.
- Verifikasi driver `pdo_pgsql`/`pgsql` tersedia; server PostgreSQL belum terdeteksi.
- Revisi dokumentasi sesuai product requirements personal finance tracker (tanpa double-entry formal, dengan Money Location, AI chat & receipt OCR sebagai input utama).
- **Gate:** Persetujuan pengguna untuk melanjutkan ke PHASE 1.

### PHASE 1 — Foundation
- Set `APP_LOCALE=id`, `APP_TIMEZONE=Asia/Jakarta` di `.env` (jangan timpa nilai lain); publish file bahasa Indonesia.
- Buat `config/ai.php` + variabel environment AI.
- Migration: `workspaces` / `households`, `workspace_members` (sederhana untuk MVP); model + factory + policy.
- Personal workspace otomatis dibuat saat registrasi.
- Workspace policies + middleware workspace scope + global scope `workspace_id` pada model finansial.
- AppSidebar skeleton (navigasi sesuai modul MVP); integrasi layout.
- Tests: workspace isolation, otorisasi dasar, cross-workspace access blocked.
- Gate: `php artisan test` green.

### PHASE 2 — Core Finance (Model Transaksi Sederhana)
- Migration: `money_locations`, `categories`, `transactions`, `receipt_attachments`.
  - `transactions` memiliki `type` (income|expense|transfer), `money_location_id` (source), `destination_money_location_id` (destination, hanya untuk transfer), `amount` BIGINT.
  - Tidak perlu tabel `transaction_transfers` terpisah (transfer dicatat sebagai satu baris transaksi).
- Model + factory + policy untuk semua tabel di atas.
- Money Location CRUD (nama, jenis, saldo awal, deskripsi, warna, ikon, aktif/nonaktif).
- Default income/expense categories (konteks IDR).
- TransactionService (DB transaction): income, expense, transfer.
  - Transfer: kurangi saldo source, tambah saldo destination, atomic dalam satu DB transaction.
  - Transfer tidak menjadi income atau expense.
- Opening balance sebagai `initial_balance` pada money location (bukan income).
- Validasi transfer: source != destination, amount > 0, saldo source tidak negatif.
- Form Request: StoreTransactionRequest, UpdateTransactionRequest.
- Controller: transaction CRUD (termasuk transfer), money location CRUD, category CRUD.
- Inertia pages + Vue components: TransactionForm, TransactionTable, MoneyLocationCard, CategoryBadge, TransferForm.
- Dashboard: total uang, pemasukan/pengeluaran bulanan, selisih, transaksi terbaru, ringkasan kategori, saldo setiap money location.
- Receipt upload (private storage, validasi MIME + ukuran, protected download).
- Tests: transaction CRUD, saldo konsisten dengan agregasi transaksi, transfer bukan income/expense, transfer source != destination, transfer saldo source cukup, transfer atomic (rollback jika gagal), transaksi dihapus tidak masuk saldo, opening balance bukan income, otorisasi, cross-workspace isolation.
- Gate: financial integrity tests lulus.

### PHASE 3 — AI Input (Fitur Utama)
- AI provider interface + OllamaProvider + OpenAICompatibleProvider.
- AIController, AIService, FinancialContextService, ReceiptExtractionService.
- Vue AIChatPanel: percakapan teks untuk pencatatan transaksi (income/expense/transfer), draft confirmation, suggested questions, loading indicators, error handling.
- AI chat transfer: ekstrak source, destination, amount, date, description dari kalimat natural (contoh: "Pindahkan 500 ribu dari rekening gaji ke dompet", "Transfer 200 ribu dari GoPay ke BRI").
- Jika source atau destination ambigu, AI meminta klarifikasi kepada pengguna sebelum menampilkan draft.
- Receipt image upload → JSON terstruktur → draft diedit/dikonfirmasi pengguna → pembuatan transaksi.
- Error correction dan user confirmation flow.
- AI fallback: aplikasi tetap berfungsi untuk pencatatan manual jika AI tidak tersedia.
- Tests: AI context isolation (tidak ada cross-workspace data), validasi receipt, fallback saat AI disabled, AI transfer extraction, AI ambiguous clarification.
- Gate: `php artisan test` green; aplikasi berfungsi dengan `AI_ENABLED=false`.

### PHASE 4 — Analytics & Reporting
- Report controller/service: laporan bulanan pemasukan/pengeluaran, analisis kategori, saldo money location.
- Filter periode (hari ini/minggu ini/bulan ini/bulan lalu/tahun ini/rentang custom).
- ECharts interaktif: grafik pemasukan vs pengeluaran, distribusi kategori.
- Pencarian dan filter transaksi.
- Export CSV (native); Excel dan PDF (opsional, fase berikutnya).
- Tests: report date-range isolation, format export, cross-workspace isolation.
- Gate: `php artisan test` green.

### PHASE 5 — Fitur Opsional (Bukan MVP)
- Budgets (anggaran bulanan, progress, peringatan 70/90/100%).
- Savings goals (tabungan tujuan, progress, estimasi waktu capai).
- Recurring transactions (transaksi berulang, scheduler + queue, duplicate prevention).
- Debt tracking (hutang, cicilan, principal vs bunga).
- Household collaboration (beberapa anggota workspace, role kompleks).
- Urutan dapat disesuaikan jika alasan teknis lebih baik, tetapi tidak diperlebar menjadi accounting/ERP.

### PHASE 6 — Quality & Production Readiness
- Test suite lengkap (backend + frontend feature coverage), security review (policies, uploads, rate limiting, isolation).
- Konfigurasi queue + scheduler (dokumentasi produksi).
- Performance: cache dashboard stats, eager loading, deteksi N+1.
- Dokumentasi deployment, backup/restore (PostgreSQL).
- Gate akhir: `php artisan test` green + verifikasi manual preview (`RefreshPreview`).

## Milestone Gates

- Tidak ada phase yang dimulai sebelum phase sebelumnya tests-nya green.
- PostgreSQL di-provision sebelum PHASE 1 (tidak ada implementasi financial engine di MySQL).
- Financial correctness (transfers ≠ income/expense, transfer source != destination, transfer saldo source cukup, transfer atomic, saldo konsisten, opening balance bukan income, otorisasi, cross-workspace isolation) adalah hard gate sebelum PHASE 3.
- AI tidak pernah memblokir fungsionalitas inti; PHASE 3 harus lulus dengan `AI_ENABLED=false`.

## Risiko yang Tersisa

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Server PostgreSQL belum terpasang di mesin dev | Tidak bisa verifikasi langsung sebelum PHASE 1 | Provision PostgreSQL (native installer atau Docker) sebelum PHASE 1 |
| `.env` masih MySQL; tidak boleh diubah sekarang | Aplikasi belum dapat berjalan dengan PostgreSQL sampai `.env` disesuaikan | Selesaikan provisioning PostgreSQL, lalu sesuaikan `.env` setelah persetujuan pengguna |
| Tidak ada CLI `mysql`/`psql` | Verifikasi database melalui PHP artisan/Laravel saja | Gunakan `php artisan migrate` dan Tinker untuk verifikasi |
| pnpm tidak tersedia | Frontend build via npm | Gunakan `npm install` / `npm run build` |
| AI provider eksternal, opsional | AI mungkin tidak tersedia saat pengujian | Semua fitur AI memiliki fallback offline; fitur inti tidak bergantung AI |

## Rekomendasi Implementasi Berikutnya

1. User menyetujui arsitektur revisi (PostgreSQL only, model transaksi sederhana, Money Location, AI chat & receipt OCR sebagai input utama, personal workspace untuk MVP).
2. User menyetujui provisioning PostgreSQL di mesin development.
3. Setelah persetujuan, mulai **PHASE 1 — Foundation**.

Belum ada perubahan kode, database, atau `.env` yang dilakukan.
