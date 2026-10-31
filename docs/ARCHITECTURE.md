# ARCHITECTURE — Finora (Revisi Produk Personal Finance Tracker)

## 1. Layered Architecture (Clean Architecture, Pragmatis)

```
Presentation layer      Inertia.js pages (Vue 3, TypeScript, Tailwind)
                        Reusable Vue components (resources/js/components)
                        AppLayout / AppSidebar / AppHeader shell
Application layer       Controllers (tipis), Form Requests (validasi),
                        Service classes, Aksi terdapat
Domain layer            Eloquent models, Model events/observers, Policies, Gates
Infrastructure layer    Migrasi, Queue jobs, Mail, Filesystem, Cache,
                        Klien HTTP eksternal AI
```

Aturan:
- Controller mendelegasikan ke service; service memiliki aturan bisnis dan database transaksi.
- Model memiliki scope dan relasi; policies memiliki otorisasi.
- Setiap tulisan finansial dilakukan di dalam database transaksi.
- AI hanya membaca melalui konteks keuangan yang diotorisasi; tidak pernah memutasi langsung.
- PostgreSQL adalah target database eksklusif. Tidak ada financial engine yang diimplementasikan di MySQL.

## 2. Keputusan Stack Teknologi

| Lapisan | Pilihan | Alasan |
|---|---|---|
| Framework | Laravel 13 | Starter kit yang ada, kompatibel PHP 8.3 |
| Bahasa | PHP 8.3 + TypeScript | Lingkungan yang ada |
| Frontend | Inertia.js + Vue 3 + Tailwind CSS 4 | Starter kit yang ada; tidak ada kompleksitas SPA |
| Database | **PostgreSQL** (target eksklusif) | Driver `pdo_pgsql`/`pgsql` terpasang. Server PostgreSQL belum terdeteksi di mesin dev; provisioning diperlukan sebelum PHASE 1. |
| Cache / Queue | Driver database | Tanpa infrastruktur baru untuk dev lokal; Redis di produksi |
| Auth | Laravel Fortify | Terintegrasi |
| Otorisasi | Laravel Policies + Gates | Native, dapat diuji, model-scoped |
| Grafik | Apache ECharts | Ditambahkan di PHASE 4 |
| Ikon | `@lucide/vue` | Sudah menjadi dependensi |
| Primitif UI | `reka-ui`, `class-variance-authority`, `tailwind-merge`, `clsx` | Sudah menjadi dependensi |
| Provider AI | Ollama / OpenAI-compatible (vLLM, llama.cpp) | Dikonfigurasi via env, lokal-first, opsional |

## 3. Siklus Permintaan (Operasi Keuangan)

```
Browser (Inertia)
    ↓
routes/web.php (wayfinder TS helpers)
    ↓
Middleware: auth, verified, workspace scope, throttle
    ↓
Controller (tipis) → Form Request validasi
    ↓
Service class (DB transaction + model transaksi) → Policy check
    ↓
Queue job (notifikasi, laporan) / Cache write
    ↓
Inertia response → Halaman Vue
```

## 4. Model Personal Workspace / Household

Keputusan desain untuk MVP:

- **Versi awal cukup untuk satu user pribadi.** Setiap user memiliki satu personal workspace (secara default bisa diimplementasikan sebagai household milik satu anggota).
- Kolaborasi household bersama (beberapa anggota, role kompleks) **ditunda ke fase berikutnya** jika dibutuhkan, untuk tidak memperlebar scope menjadi accounting/ERP.
- Semua tabel finansial carries `workspace_id` / `household_id` untuk isolasi data.
- Tidak ada role kompleks (owner/administrator/member/viewer) di MVP; otorisasi dasar milik pemilik workspace.

Detail: `docs/SECURITY_MODEL.md`.

## 5. Money Location (Tempat Penyimpanan Uang)

Money Location menggantikan Financial Account / Chart of Accounts dalam desain enterprise accounting:

- Pengguna dapat membuat tempat penyimpanan uang secara bebas dan opsional (Contoh: Rekening Gaji, BCA, BRI, Cash Dompet, Cash Rumah, GoPay, OVO, Tabungan, nama custom lainnya).
- Tidak ada batasan jumlah money locations.
- Pengguna dapat menambah, mengedit, dan menghapus money location.
- Pengguna dapat menentukan saldo awal, nama, jenis, dan deskripsi.
- Pengguna **tidak wajib** membuat money location untuk mulai mencatat transaki (ada fallback apabila tidak memilihnya).
- Setiap transaksi pemasukan/pengeluaran dapat dikaitkan dengan money location.
- Saldo setiap money location dihitung dari saldo awal ditambah pemasukan dikurangi pengeluaran dan transfer masuk/keluar.
- Total uang = agregasi saldo seluruh money locations.

### Transfer Antar-Money Location

- Pengguna dapat memindahkan saldo dari satu Money Location ke Money Location lainnya (contoh: Rekening Gaji → Cash Dompet, BCA → GoPay).
- Transfer memiliki: source Money Location, destination Money Location, amount (BIGINT Rupiah), transaction date, optional description/note.
- Transfer dicatat sebagai satu baris transaksi dengan `type = 'transfer'` (tidak digandakan menjadi income dan expense).
- Source dan destination tidak boleh sama; nominal harus lebih besar dari nol.
- Saldo sumber tidak boleh negatif secara default.
- Proses transfer atomic dalam database transaction.

Penting: Money Location adalah tempat penyimpanan uang milik pengguna, **bukan** Chart of Accounts akuntansi formal.

## 6. Penanganan Uang

- Semua nominal disimpan sebagai `BIGINT` (Rupiah, unit terkecil, tanpa desimal).
- Tidak ada `FLOAT`/`DOUBLE` untuk uang; pembagian hanya untuk tampilan, bukan untuk perhitungan.
- Pembulatan: Rupiah tidak memiliki subunit desimal; semua operasi adalah penjumlahan/pengurangan integer.

## 7. Konvensi Folder

```
app/
  Actions/, Enums/, Exceptions/, Http/Controllers/, Http/Middleware/,
  Http/Requests/, Models/Concerns/, Policies/, Providers/, Services/, Rules/
database/migrations/, factories/, seeders/
resources/js/components/, composables/, pages/, lib/
routes/web.php
config/ai.php
tests/Feature/, tests/Unit/
```

## 8. Ringkasan Arsitektur Keamanan

- CSRF: Laravel default (Inertia XSRF-TOKEN cookie).
- Password: bcrypt (`BCRYPT_ROUNDS=12`).
- Rate limiting: throttling login via Fortify; tambahkan untuk endpoint tulis finansial.
- Upload: receipt di `storage/app/receipts` (privat), download via endpoint terlindungi, validasi MIME + ukuran.
- AI: baca-saja, data minimal, workspace-scoped, tidak ada kredensi dalam prompt, graceful fallback.
Detail lengkap: `docs/SECURITY_MODEL.md`.
