# FINANCIAL LEDGER DESIGN — Finora (Revisi: Simple Transaction Model)

## 1. Pendekatan: Model Transaksi Sederhana (Bukan Double-Entry Formal)

Finora adalah personal finance tracker, bukan aplikasi akuntansi bisnis/ERP. Oleh karena itu, **double-entry bookkeeping formal tidak digunakan sebagai fondasi utama**.

Setiap transaksi finansial direkam sebagai satu baris di tabel `transactions` dengan:

- `type`: `income`, `expense`, atau `transfer`
- `amount`: nominal Rupiah (BIGINT, integer)
- `money_location_id`: money location yang terkait (untuk income/expense/transfer)
- `transaction_date`: tanggal transaksi
- `category_id`: kategori (untuk income/expense)

Saldo money location dihitung dari agregasi transaksi terkait. Tidak ada jurnal debit/kredit yang harus seimbang.

## 2. Perhitungan Saldo Money Location

Saldo setiap money location dihitung sebagai:

```
saldo = initial_balance
        + SUM(amount WHERE type = 'income' AND money_location_id = X)
        - SUM(amount WHERE type = 'expense' AND money_location_id = X)
        - SUM(amount WHERE type = 'transfer' AND money_location_id = X)           -- X sebagai source
        + SUM(amount WHERE type = 'transfer' AND destination_money_location_id = X)  -- X sebagai destination
```

Transfer dicatat sebagai satu baris transaksi dengan `type = 'transfer'` dan kolom `destination_money_location_id`. Pendekatan alternatif (dua transaksi terpisah dengan tabel pemisah) tidak digunakan untuk kesederhanaan.

Penting: `transactions` adalah sumber kebenaran tunggal. Saldo yang disimpan di `money_locations.current_balance` (jika ada) adalah cache untuk optimasi baca dan harus direkonsiliasi dengan agregasi transaksi secara berkala.

## 3. Aturan Perhitungan Keuangan

### Income (Pemasukan)

- Menambah total uang.
- Menambah total pemasukan.
- Dikaitkan dengan satu money location (tujuan menerima uang).
- Tidak dikaitkan sebagai pengeluaran.

### Expense (Pengeluaran)

- Mengurangi total uang.
- Menambah total pengeluaran.
- Dikaitkan dengan satu money location (sumber uang yang dikeluarkan).
- Tidak dikaitkan sebagai pemasukan.

### Transfer (Transfer Antar-Money Location)

- Mengurangi saldo Money Location sumber.
- Menambah saldo Money Location tujuan.
- **Total uang tidak berubah.**
- **Total pemasukan tidak berubah.**
- **Total pengeluaran tidak berubah.**
- Dicatat sebagai satu baris transaksi dengan `type = 'transfer'` (tidak digandakan menjadi income dan expense).
- Tidak dihitung sebagai income atau expense dalam laporan analitik.
- Kolom `money_location_id` = source, `destination_money_location_id` = destination.

#### Validasi Transfer

1. Source dan destination Money Location **tidak boleh sama**.
2. Nominal transfer harus lebih besar dari nol.
3. Saldo sumber tidak boleh menjadi negatif secara default (kecuali ada pengaturan eksplisit).
4. Setiap transfer harus atomic dalam `DB::transaction()` — pengurangan saldo sumber dan penambahan saldo tujuan harus sukses bersama-sama atau dibatalkan bersama-sama.
5. Edit atau hapus transfer harus memperbarui keduanya secara konsisten (saldo sumber dikembalikan, saldo tujuan dikurangi, atau sebaliknya).

### Opening Balance (Saldo Awal)

- Saldo awal money location adalah nilai awal yang dimiliki pengguna ketika mulai menggunakan Finora.
- Saldo awal **bukan** income bulan berjalan.
- Tidak dihitung sebagai pemasukan atau pengeluaran.
- Disimpan sebagai `initial_balance` pada `money_locations`.

## 4. Edit dan Hapus Transaksi

- Jika transaksi diubah, saldo dan laporan terkait harus diperbarui secara konsisten.
- Jika transaksi dihapus, saldo dan laporan terkait harus diperbarui secara konsisten (transaksi tidak lagi berkontribusi pada saldo).
- Hindari menyimpan saldo terduplikasi yang dapat menjadi tidak sinkron dengan transaksi.
- Jika saldo disimpan untuk optimasi, dokumentasikan mekanisme konsistensi dan rekonsiliasinya (lihat bagian 5).

## 5. Konsistensi Saldo (Jika Disimpan sebagai Cache)

Jika `money_locations.current_balance` disimpan sebagai cache:

- Saldo cache harus diupdate dalam **database transaction yang sama** dengan transaksi finansial.
- Tersedia mekanisme rekonsiliasi (perintah artisan atau service) yang membandingkan saldo cache dengan agregasi transaksi dan memperbaiki selisih.
- Rekonsiliasi dilakukan secara berkala atau saat terjadi indikasi tidak sinkron.
- Semua perubahan saldo dapat ditrace ke transaksi sumber melalui `audit_logs`.

## 6. Database Transactions

Semua operasi finansial (buat/ubah/hapus income, expense, transfer) dibungkus dalam `DB::transaction()`. Jika satu bagian gagal, seluruh operasi dibatalkan (rollback). Tidak ada operasi parsial yang tersimpan.

## 7. Audit Trail

- `audit_logs` mencatat setiap create/update/delete pada transaksi dan money location melalui model observers.
- `old_values` dan `new_values` disimpan sebagai JSON.
- Setiap perubahan saldo dapat ditrace ke transaksi sumber melalui `audit_logs`.

## 8. Pembulatan & Validasi Nominal

- Rupiah tidak memiliki subunit desimal; semua nominal integer BIGINT.
- Tidak ada pembulatan desimal dalam perhitungan.
- Validasi: nominal harus integer positif, tidak nol/negatif, tidak melebihi batas BIGINT.
- Presentasi (format ribuan) dilakukan di lapisan presentasi, bukan perhitungan.
