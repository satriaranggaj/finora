# PROJECT OVERVIEW — Finora

**Nama kerja:** Finora (temporary, configurable via `APP_NAME`)
**Status:** PHASE 0 — audit & design only. Tidak ada modul fitur yang diimplementasikan.
**Cabang target:** `main`

## 1. Tujuan Produk

Finora adalah aplikasi pencatatan keuangan pribadi atau rumah tangga yang praktis untuk pengguna Indonesia. Fokus utamanya adalah kemudahan mencatat pemasukan dan pengeluaran sehari-hari, memahami total uang yang dimiliki, serta mengelola berbagai tempat penyimpanan uang (money locations) secara fleksibel.

AI adalah salah satu cara utama untuk mencatat transaksi (melalui percakapan teks biasa maupun foto struk belanja), tetapi aplikasi harus tetap berfungsi untuk pencatatan manual meski AI tidak tersedia.

Finora **BUKAN** aplikasi akuntansi bisnis, bukan ERP, dan **tidak membutuhkan** implementasi double-entry accounting formal sebagai fondasi utama.

## 2. Kondisi Proyek Saat Ini (Hasil Audit)

| Item | Detail |
|---|---|
| Framework | Laravel 13.17 (`laravel/framework: ^13.17`) |
| PHP | 8.3.36 (CLI), `pdo_mysql`, `pdo_pgsql`, `pgsql`, `redis`, `mbstring`, `gd`, `bcmath`, `intl`, `zip` terpasang |
| Composer | 2.10.3; `vendor/` terpasang |
| Node | v23.8.0; `node_modules/` terpasang; pnpm tidak tersedia (npm digunakan) |
| Frontend stack | Inertia.js, Vue 3.5, TypeScript, Tailwind CSS 4, Vite (via vite-plus), `@lucide/vue`, `@vueuse/core`, `reka-ui`, `class-variance-authority`, `vue-sonner`, `vue-input-otp` |
| Authentication | Laravel Fortify (register, login, logout, password reset, email verification, 2FA, passkeys, profile, security) |
| Authorization | Belum ada (belum ada policies/gates di luar Fortify) |
| Database (dikonsfigurasi) | MySQL (`DB_CONNECTION=mysql`, `DB_DATABASE=finora`, host 127.0.0.1:3306, user root, tanpa password) |
| Database (driver tersedia) | pdo_mysql AND pdo_pgsql terpasang — PostgreSQL dapat diaktifkan via `.env` |
| DB CLI client | `mysql` / `psql` tidak tersedia di mesin ini |
| Migrasi yang ada | users, cache, jobs, passkeys, two_factor columns on users |
| Seeder yang ada | `DatabaseSeeder` membuat `test@example.com` / `password` |
| Tes yang ada | PHPUnit 12; `tests/Feature` (Auth, Settings, DashboardTest), `tests/Unit` (ExampleTest), `RefreshDatabase` + SQLite in-memory untuk testing |
| Preview | `http://finora.test/` — berjalan (Laravel route: home) |
| Locale / timezone | `APP_LOCALE=en`, belum ada `APP_TIMEZONE` (default UTC) |

## 3. Cakupan Produk (MVP)

| Modul | Tanggung Jawab |
|---|---|
| Authentication & User Management | Registrasi, login, logout, password reset, profil, pengaturan akun |
| Money Locations | Tempat penyimpanan uang (Cash Dompet, Rekening Gaji, BCA, GoPay, OVO, Tabungan, dll.) |
| Categories | Kategori pemasukan dan pengeluaran (dapat ditambah, diedit, dihapus oleh pengguna) |
| Transactions | Pemasukan, pengeluaran, dan transfer antar-money location |
| Transfer | Pindahkan saldo antar Money Location (sumber → tujuan, tidak mempengaruhi total uang/pemasukan/pengeluaran) |
| Opening Balance | Saldo awal setiap money location (bukan income bulan berjalan) |
| Dashboard | Total uang, pemasukan/pengeluaran bulanan, selisih, transaksi terbaru, ringkasan kategori, saldo setiap money location |
| AI Chat Input | Mencatat transaksi melalui percakapan teks alami, draft dikonfirmasi pengguna |
| Receipt OCR | Mengunggah foto struk, ekstraksi data, draft dikonfirmasi pengguna |
| Transaction History | Riwayat, pencarian, filter, edit, hapus |
| Reports & Analytics | Laporan bulanan, grafik pemasukan vs pengeluaran, ringkasan kategori |
| AI Financial Assistant | Menjawab pertanyaan keuangan berdasarkan data pengguna |

## 4. Aturan Kehususan Teknis (Non-Negosial)

1. Nominal Rupiah berbasis integer (BIGINT); **tidak pernah** floating-point untuk uang.
2. Saldo dihitung dari transaksi; hindari saldo tersimpan redundan tanpa strategi konsistensi.
3. Database transaction untuk semua operasi finansial (termasuk transfer).
4. Isolasi data per user/workspace; pengguna tidak dapat mengakses data pengguna lain.
5. AI opsional; aplikasi harus berfungsi sepenuhnya tanpa model AI.
6. Tidak ada kredensi/API key dalam source control.
7. Bahasa Indonesia (Bahasa Indonesia), mata uang IDR, zona waktu Asia/Jakarta.
8. Controller tipis; logika bisnis dalam service class/action; Form Request untuk validasi; Policies/Gates untuk otorisasi.
9. Setiap tombol dan formulir memiliki aksi yang benar; tidak ada fitur palsu; tidak ada data keuangan tiruan sebagai data produksi.
10. Tulis tes terotomasi; tes integritas keuangan (termasuk transfer) adalah gate yang tidak dapat dilewati.

### 4.1 Aturan Khusus Transfer Antar-Money Location

1. Transfer mengurangi saldo Money Location sumber.
2. Transfer menambah saldo Money Location tujuan.
3. Transfer **tidak** menambah total pemasukan.
4. Transfer **tidak** menambah total pengeluaran.
5. Transfer **tidak** mengubah total kekayaan/uang pengguna.
6. Source dan destination Money Location **tidak boleh sama**.
7. Nominal transfer harus lebih besar dari nol.
8. Saldo sumber tidak boleh menjadi negatif secara default (kecuali ada pengaturan eksplisit).
9. Proses transfer harus atomic menggunakan database transaction.
10. Edit atau hapus transfer harus memperbarui keduanya secara konsisten.

## 5. Batasan & Asumsi

- Kerja langsung di repositori dasar (tidak ada klon disposable). Jangan mengganti berkas/alihkan cabang kecuali diminta pengguna secara eksplisit.
- `.env` sudah ada dan tidak boleh ditimpa sembarangan.
- Server database harus ada dan dimigrasi sebelum diandalkan (milestone PHASE 1).
- Provider AI (Ollama / vLLM / llama.cpp) eksternal dan opsional; bukan bagian dari repositori ini.
- PostgreSQL adalah target database eksklusif, tetapi tidak dilakukan provisioning dalam task ini.
