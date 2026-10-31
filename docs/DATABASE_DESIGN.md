# DATABASE DESIGN — Finora (Revisi Produk Personal Finance Tracker)

## 1. Target Database: PostgreSQL Only

**PostgreSQL adalah database utama dan eksklusif.** Tidak ada financial engine yang diimplementasikan menggunakan MySQL tanpa persetujuan eksplisit pengguna.

| Item | Kondisi |
|---|---|
| PHP driver | `pdo_pgsql` dan `pgsql` terpasang |
| Server PostgreSQL | **Tidak terdeteksi** di mesin development Windows ini |
| `.env` | Masih `DB_CONNECTION=mysql` (tidak diubah per instruksi) |
| Keputusan | Financial engine dirancang untuk PostgreSQL. Implementasi kode tidak bergantung MySQL. |

## 2. Desain Database Sederhana (Non-Double-Entry)

Finora adalah personal finance tracker, bukan aplikasi akuntansi bisnis/ERP. Oleh karena itu:

- **Tidak ada Chart of Accounts** sebagai fondasi wajib.
- **Tidak ada Journal Entries / Journal Entry Lines** formal.
- Model transaksi sederhana: setiap transaksi adalah satu baris di tabel `transactions` dengan tipe `income`, `expense`, atau `transfer`.
- Saldo dihitung dari agregasi transaksi, bukan dari jurnal double-entry.
- **Transfer dicatat sebagai satu baris transaksi dengan `type = 'transfer'`** (tidak digandakan menjadi income dan expense, tidak perlu tabel pemisah).
- Kolom `destination_money_location_id` pada `transactions` menyimpan Money Location tujuan untuk transfer.
- Integritas saldo tetap dijaga karena setiap transaksi mencatat money location sumber dan/atau tujuan serta nominal yang tepat.

## 3. Prinsip Desain

- UUID primary keys (`char(36)`) untuk semua tabel baru; `users` tetap `bigIncrements` (starter kit).
- Foreign key constraints: `ON DELETE CASCADE` untuk kepemilikan, `RESTRICT` untuk integritas referensial.
- Index di semua FK, plus composite index untuk pola query umum (`workspace_id` + `tanggal`, `workspace_id` + `tipe`).
- Uang: `BIGINT` hanya; tidak ada `DECIMAL`/`FLOAT` untuk nominal.
- `created_at` / `updated_at` di setiap tabel; `softDeletes` pada tabel yang perlu audit penghapusan.
- `workspace_id` (atau `household_id`) disimpan pada **setiap** tabel finansial untuk isolasi multi-tenant.

## 4. Entity Relationship Overview

```
users 1 ──< workspaces/households
workspaces/households 1 ──< money_locations
workspaces/households 1 ──< categories
workspaces/households 1 ──< transactions
workspaces/households 1 ──< receipt_attachments
workspaces/households 1 ──< ai_conversations, ai_messages
workspaces/households 1 ──< notifications, audit_logs

money_locations 1 ──< transactions (money_location_id = source)
money_locations 1 ──< transactions (destination_money_location_id = destination)
categories 1 ──< transactions (category_id)
transactions 1 ──< receipt_attachments (transaction_id)
users 1 ──< transactions (created_by), ai_conversations
ai_conversations 1 ──< ai_messages
```

Modul opsional (fase berikutnya, tidak ada di MVP): budgets, savings_goals, recurring_transactions, debts.

## 5. Tabel & Kolom Utama

| Tabel | PK | Kolom Kunci | Catatan |
|---|---|---|---|
| `users` (existing) | id bigint | name, email, password, ... | Starter kit |
| `workspaces` / `households` | uuid | name, slug, owner_id, is_personal, deleted_at | Satu personal workspace per user |
| `workspace_members` | uuid | workspace_id, user_id, role, joined_at, deleted_at | Untuk kolaborasi ke depan (opsional) |
| `money_locations` | uuid | workspace_id, name, type, initial_balance BIGINT, current_balance BIGINT, description, color, icon, is_active, deleted_at | Tempat penyimpanan uang (dompet, rekening, e-wallet, tabungan) |
| `categories` | uuid | workspace_id, type (income|expense), name, icon, color, is_default, deleted_at | Kategori pemasukan dan pengeluaran |
| `transactions` | uuid | workspace_id, user_id, money_location_id, destination_money_location_id, category_id, type (income|expense|transfer), amount BIGINT, transaction_date, description, merchant, payment_method, notes, status, reference_id, deleted_at | Transaksi utama; sumber kebenaran saldo. `money_location_id` = source, `destination_money_location_id` = tujuan (hanya untuk type transfer) |
| `receipt_attachments` | uuid | workspace_id, user_id, transaction_id, disk_path, mime_type, size, original_name, extracted_data JSON, deleted_at | Foto struk, penyimpanan privat |
| `ai_conversations` | uuid | workspace_id, user_id, title, created_at | Riwayat obrolan AI |
| `ai_messages` | uuid | workspace_id, ai_conversation_id, role, content, metadata JSON, created_at | Pesan obrolan AI |
| `notifications` | uuid | workspace_id, user_id, type, data JSON, read_at, created_at | Notifikasi |
| `audit_logs` | uuid | workspace_id, user_id, action, subject_type, subject_id, old_values JSON, new_values JSON, ip, created_at | Audit trail |

Catatan pada `money_locations.current_balance`: disimpan untuk optimasi baca, tetapi **harus direkonsiliasi** dengan agregasi transaksi secara berkala. Lihat `docs/FINANCIAL_LEDGER_DESIGN.md` untuk aturan perhitungan dan konsistensi.

## 6. `workspace_id` pada Setiap Tabel Finansial

**Keputusan:** `workspace_id` disimpan secara eksplisit pada setiap tabel finansial, bukan hanya diwariskan melalui relasi parent. Alasan:

| Pertimbangan | Penjelasan |
|---|---|
| Defense in depth | Jika relasi parent leak atau query lupa join, `workspace_id` pada tabel anak tetap menjadi filter terakhir. |
| Query performance | Query tenant-scoped tidak perlu JOIN ke tabel parent hanya untuk filter `workspace_id`. |
| Integritas | Foreign key memastikan `workspace_id` anak konsisten dengan parent. |

## 7. Indexes (Pilihan)

- `transactions(workspace_id, transaction_date)`
- `transactions(workspace_id, type, transaction_date)`
- `transactions(money_location_id, transaction_date)`
- `transactions(destination_money_location_id, transaction_date)`
- `money_locations(workspace_id, is_active)`
- `categories(workspace_id, type)`
- `workspace_members(user_id, workspace_id)`, UNIQUE (workspace_id, user_id)
- `ai_messages(workspace_id, ai_conversation_id, created_at)`
- `audit_logs(workspace_id, created_at)`
- `notifications(user_id, read_at, created_at)`
- `receipt_attachments(workspace_id, transaction_id)`

## 8. Soft Deletes & Audit

Soft deletes pada: workspaces, money_locations, categories, transactions, receipt_attachments. `audit_logs` mencatat create/update/delete via model observers; old/new values sebagai JSON. Transaksi yang dihapus (soft delete) dikecualikan dari perhitungan saldo (`whereNull('deleted_at')`).

## 9. Catatan Kompatibilitas

Schema ditulis untuk PostgreSQL. UUID dihasilkan oleh PHP (`Str::uuid()`). Tidak menggunakan fitur eksklusif MySQL.

## 10. Strategi Migrasi (MySQL → PostgreSQL)

Pada saat PostgreSQL tersedia dan persetujuan pengguna diberikan:

1. Ubah `.env`: `DB_CONNECTION=pgsql`, `DB_PORT=5432`, sesuaikan kredensial.
2. Pastikan database PostgreSQL sudah dibuat dan user memiliki hak create/migrate.
3. Jalankan `php artisan migrate` — semua migration ditulis portabel (tidak menggunakan fitur eksklusif satu driver).
4. UUID: menggunakan `char(36)` dengan `Str::uuid()` dari PHP untuk portabilitas.
5. Setelah validasi, MySQL dapat diasingkan atau dihapus.
