# PROJECT OVERVIEW — Finora

**Nama kerja:** Finora (configurable via `APP_NAME`)
**Status:** MVP — Fitur inti keuangan dan AI telah diimplementasikan.
**Cabang target:** `main`

## 1. Tujuan Produk

Finora adalah aplikasi pencatatan keuangan pribadi atau rumah tangga yang praktis untuk pengguna Indonesia. Fokus utamanya adalah kemudahan mencatat pemasukan dan pengeluaran sehari-hari, memahami total uang yang dimiliki, serta mengelola berbagai tempat penyimpanan uang (money locations) secara fleksibel.

AI adalah salah satu cara utama untuk mencatat transaksi (melalui percakapan teks biasa maupun foto struk belanja), tetapi aplikasi harus tetap berfungsi untuk pencatatan manual meski AI tidak tersedia.

Finora **BUKAN** aplikasi akuntansi bisnis, bukan ERP, dan **tidak membutuhkan** implementasi double-entry accounting formal sebagai fondasi utama.

## 2. Kondisi Proyek Saat Ini

| Item | Detail |
|---|---|
| Framework | Laravel 13 (`laravel/framework: ^13.17`) |
| PHP | 8.3.36 (CLI), `pdo_mysql`, `pdo_pgsql`, `pgsql`, `redis`, `mbstring`, `gd`, `bcmath`, `intl`, `zip` terpasang |
| Composer | 2.10.3; `vendor/` terpasang |
| Node | v23.8.0; `node_modules/` terpasang; npm digunakan |
| Frontend stack | Inertia.js, Vue 3.5, TypeScript, Tailwind CSS 4, Vite (via vite-plus), `@lucide/vue`, `@vueuse/core`, `reka-ui`, `class-variance-authority`, `vue-sonner`, `vue-input-otp` |
| Authentication | Laravel Fortify (register, login, logout, password reset, email verification, 2FA, passkeys, profile, security) |
| Authorization | Isolasi data per user pada seluruh operasi finansial |
| Database (dikonsfigurasi) | MySQL (`DB_CONNECTION=mysql`, `DB_DATABASE=finora`); PostgreSQL target eksklusif via `pdo_pgsql` |
| DB CLI client | `mysql` / `psql` tidak tersedia di mesin ini |
| Migrasi yang ada | users, cache, jobs, passkeys, two_factor columns, money_locations, categories, transactions |
| Seeder yang ada | `DatabaseSeeder` membuat data uang dan kategori contoh Indonesia |
| Tes yang ada | PHPUnit 12; 40 tests (Transactions, MoneyLocation, Category, AI) — SQLite in-memory |
| Preview | `http://finora.test/` (Laravel Herd) atau `http://localhost:8000` |
| AI Service | FastAPI terpisah di `ai-service/main.py` (port 8001), OpenAI-compatible |
| Locale / timezone | `APP_LOCALE=id`, `APP_TIMEZONE=Asia/Jakarta` |

## 3. Cakupan Produk (MVP)

| Modul | Tanggung Jawab |
|---|---|
| Authentication & User Management | Registrasi, login, logout, password reset, profil, pengaturan akun |
| Money Locations | Tempat penyimpanan uang (Cash Dompet, Rekening Gaji, BCA, GoPay, OVO, Tabungan, dll.) |
| Categories | Kategori pemasukan dan pengeluaran |
| Transactions | Pemasukan, pengeluaran, dan transfer antar-money location |
| Transfer | Pindahkan saldo antar Money Location (sumber → tujuan, tidak mempengaruhi total pemasukan/pengeluaran) |
| Opening Balance | Saldo awal setiap money location (bukan income bulan berjalan) |
| Dashboard | Total uang, pemasukan/pengeluaran bulanan, selisih, transaksi terbaru, saldo per money location |
| AI Chat Input | Mencatat transaksi melalui percakapan teks alami, draft dikonfirmasi pengguna |
| Receipt OCR | Unggah foto struk (fondasi integrasi, ekstraksi otomatis belum tersedia) |
| Transaction History | Riwayat, detail, edit, hapus |
| AI Financial Assistant | Menjawab pertanyaan keuangan berdasarkan data pengguna |

## 4. Aturan Kehususan Teknis (Non-Negosial)

1. Nominal Rupiah berbasis integer (BIGINT); **tidak pernah** floating-point untuk uang.
2. Saldo dihitung dari transaksi (opening balance + income − expense − transfer out + transfer in); hindari saldo tersimpan redundan tanpa strategi konsistensi.
3. Database transaction untuk semua operasi finansial (termasuk transfer).
4. Transfer menggunakan `lockForUpdate()` pada Money Location sumber dan tujuan dengan urutan kunci konsisten untuk mencegah deadlock.
5. Isolasi data per user; pengguna tidak dapat mengakses data pengguna lain.
6. AI opsional; aplikasi harus berfungsi sepenuhnya tanpa model AI.
7. Tidak ada kredensi/API key dalam source control.
8. Bahasa Indonesia (Bahasa Indonesia), mata uang IDR, zona waktu Asia/Jakarta.
9. Controller tipis; logika bisnis dalam action class; Form Request untuk validasi.
10. Setiap tombol dan formulir memiliki aksi yang benar; tidak ada fitur palsu.
11. Tes terotomasi; tes integritas keuangan (termasuk transfer) adalah gate yang tidak dapat dilewati.

### 4.1 Aturan Khusus Transfer Antar-Money Location

1. Transfer mengurangi saldo Money Location sumber.
2. Transfer menambah saldo Money Location tujuan.
3. Transfer **tidak** menambah total pemasukan.
4. Transfer **tidak** menambah total pengeluaran.
5. Transfer **tidak** mengubah total kekayaan/uang pengguna.
6. Source dan destination Money Location **tidak boleh sama**.
7. Nominal transfer harus lebih besar dari nol.
8. Saldo sumber tidak boleh menjadi negatif secara default.
9. Proses transfer atomic dalam `DB::transaction()` dengan `lockForUpdate()`.
10. Edit atau hapus transfer harus memperbarui saldo secara konsisten.

### 4.2 Aturan Khusus AI

1. AI hanya menghasilkan draft transaksi; tidak ada transaksi yang disimpan tanpa konfirmasi pengguna eksplisit.
2. AI tidak pernah menjalankan arbitrary SQL dan tidak pernah langsung memodifikasi catatan keuangan.
3. Nama Money Location dari AI divalidasi dan dicocokkan dengan data milik pengguna sebelum disimpan.
4. Lokasi ambigu atau tidak ditemukan ditolak atau meminta klarifikasi.
5. Detail exception internal tidak pernah dikirim ke frontend.

## 5. Batasan & Asumsi

- Kerja langsung di repositori dasar.
- `.env` sudah ada dan tidak boleh ditimpa sembarangan.
- Server database harus ada dan dimigrasi sebelum diandalkan.
- Provider AI (FastAPI / Ollama / vLLM / llama.cpp) eksternal dan opsional.
- PostgreSQL adalah target database eksklusif.
- Receipt OCR: fondasi integrasi tersedia, ekstraksi otomatis memerlukan model vision (Donut / TrOCR / LLaVA) yang belum diimplementasikan.
