# SECURITY MODEL — Finora (Revisi Produk Personal Finance Tracker)

## 1. Prinsip Dasar

Keuangan adalah data sangat sensitif. Model keamanan Finora dirancang untuk memastikan:

- Tidak ada pengguna yang dapat mengakses data keuangan milik user/workspace lain.
- Setiap endpoint keuangan melalui otorisasi yang ketat.
- **Defense in depth:** Global Scope bukan satu-satunya mekanisme keamanan. Terdapat lapisan berkelanjutan: Foreign Key Constraints → Middleware → Policies/Gates → Tenant-Aware Queries → Isolation Tests.
- Data tidak bocor melalui saluran lain (AI context, reports, exports, file attachments, logs).
- AI bersifat baca-saja dan tidak dapat memodifikasi data tanpa persetujuan eksplisit pengguna.
- Aplikasi tetap berfungsi secara penuh meski AI tidak tersedia.

## 2. Multi-Tenancy Berbasis Personal Workspace (MVP Sederhana)

Keputusan untuk MVP:

- **Versi awal cukup untuk satu user pribadi.** Setiap user memiliki satu personal workspace.
- Kolaborasi household bersama (beberapa anggota, role kompleks) ditunda ke fase berikutnya jika dibutuhkan.
- Otorisasi dasar: pemilik workspace memiliki akses penuh ke data miliknya sendiri.
- Tidak ada role kompleks (owner/administrator/member/viewer) di MVP.

Jika household bersama diimplementasikan di fase berikutnya, prinsip defense in depth yang sama diterapkan: `workspace_id` pada setiap tabel, middleware scope, policies, dan global scope.

## 3. Defense in Depth (Lapis Keamanan)

### Lapisan 1: Foreign Key Constraints (Database Level)

Setiap entitas finansial carries `workspace_id` langsung:

`money_locations`, `categories`, `transactions`, `receipt_attachments`, `ai_conversations`, `ai_messages`, `notifications`, `audit_logs`.

Foreign key memastikan data hanya dapat dimasukkan dengan `workspace_id` yang valid.

### Lapisan 2: Middleware Workspace Scope (Request Level)

Middleware `workspace scope` dieksekusi sebelum controller:

1. Mendapatkan `workspace_id` aktif dari user yang login.
2. Memvalidasi bahwa `workspace_id` dalam request milik user tersebut.
3. Jika bukan, response **403 Forbidden**.

### Lapisan 3: Policies & Gates (Authorization Level)

Setiap model finansial memiliki Policy yang memeriksa kepemilikan `workspace_id`:

| Model | View | Create | Update | Delete |
|---|---|---|---|---|
| money_locations | pemilik | pemilik | pemilik | pemilik |
| categories | pemilik | pemilik | pemilik | pemilik |
| transactions (termasuk transfer) | pemilik | pemilik | pemilik (miliknya) | pemilik |
| receipt_attachments | pemilik | pemilik | - | pemilik |
| ai_conversations/messages | pemilik | pemilik | - | pemilik |

Untuk transfer, policy memverifikasi bahwa **keduanya** (source dan destination Money Location) milik workspace yang sama dan user yang login. Tidak boleh transfer ke Money Location milik user lain.

### Lapisan 4: Tenant-Aware Queries (Query Level)

Semua model finansial menggunakan **global scope `workspace_id`** sehingga query Eloquent secara default hanya mencakup workspace aktif pengguna. Global scope adalah lapisan tambahan, bukan pengganti lapisan di atas.

### Lapisan 5: Isolation Tests (Test Level)

Setiap fitur finansial harus memiliki uji isolasi:

| Tes | Tujuan |
|---|---|
| Cross-workspace access | User A tidak dapat mengakses data User B |
| Cross-workspace write | User A tidak dapat menulis data User B |
| AI context isolation | Konteks AI hanya mencakup workspace aktif |
| Export/report isolation | Laporan dan export hanya mencakup workspace aktif |
| Attachment download | Hanya pemilik workspace yang dapat download file |

## 4. Data Leakage Prevention

| Saluran | Perlindungan |
|---|---|
| AI Context | Hanya data workspace aktif; tidak ada kredensi/token; tidak ada data user lain |
| Reports | Scoped by `workspace_id`; tidak ada cross-workspace data |
| Exports (CSV/Excel/PDF) | Hanya data workspace aktif; file disimpan privat, download via endpoint terlindungi |
| File Attachments | Disimpan di `storage/app/receipts` (privat); download melalui endpoint dengan policy check; validasi MIME + ukuran |
| Logs | Tidak mencatat nominal atau data sensitif ke log yang terbuka; audit_logs terisolasi per workspace |

## 5. Request Security

- CSRF: Laravel default (Inertia menggunakan XSRF-TOKEN cookie).
- Password hashing: bcrypt (`BCRYPT_ROUNDS=12`).
- Rate limiting: throttling login via Fortify; tambahkan throttling untuk endpoint tulis finansial (transaksi, dll.).
- Input validation: Form Request untuk setiap aksi; tidak ada data mentah yang mencapai model.
- SQL injection prevention: Eloquent/query builder hanya; tidak ada raw SQL di business logic.
- XSS prevention: Vue auto-escapes; output escaping untuk konten yang dirender mentah.

## 6. AI Privacy Requirements

- Tidak ada data keuangan yang dikirim ke layanan AI eksternal secara default.
- Local inference (Ollama / vLLM / llama.cpp) adalah prioritas.
- Konteks AI minimal dan workspace-scoped.
- Tidak pernah meng-expose kredensi, password, atau authentication token ke LLM.
- AI provider konfigurasi transparan via environment variables.
- AI hanya membaca melalui konteks keuangan dan tools yang diotorisasi; tidak ada arbitrary SQL.
- Tidak ada modifikasi transaksi langsung oleh AI; setiap tulisan memerlukan konfirmasi pengguna dan jalur Laravel normal.

## 7. File Upload Security

- Receipt images disimpan di `storage/app/receipts` (di luar web root / privat).
- Validasi MIME type (image/jpeg, image/png, image/webp) dan ukuran file (maksimal, misal 5MB).
- Download endpoint dilindungi oleh Policy (hanya pemilik workspace yang bisa download).
- Nama file disimpan dengan nama acak untuk menghindari path traversal.

## 8. Audit & Accountability

- `audit_logs` mencatat semua perubahan finansial: siapa, kapan, aksi apa, nilai lama/baru, IP address.
- Semua perubahan melalui database transaction; tidak ada operasi finansial di luar transaksi.
- Soft deletes memastikan data yang dihapus masih dapat ditrace.
- `audit_logs` sendiri juga scoped by `workspace_id`.
