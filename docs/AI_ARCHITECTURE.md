# AI ARCHITECTURE — Finora (Revisi Produk Personal Finance Tracker)

## 1. Design Goals

AI merupakan **fitur utama** untuk kemudahan pencatatan di Finora, tetapi:

- AI adalah salah satu cara input (dampingi formulir manual), bukan satu-satunya cara.
- Aplikasi harus tetap berfungsi untuk pencatatan manual meski AI tidak tersedia (`AI_ENABLED=false`).
- Tidak ada provider atau model yang di-hardcode ke dalam business logic; semuanya diatur via environment variables.
- Tidak ada data keuangan yang dikirim ke layanan eksternal secara default; **local inference adalah prioritas**.
- AI **tidak pernah menjalankan arbitrary SQL** dan **tidak pernah langsung memodifikasi catatan keuangan**.
- Setiap transaksi hasil AI harus melalui **confirmation flow pengguna** sebelum disimpan.
- Laravel bertanggung jawab untuk validasi, perhitungan saldo, penyimpanan, dan otorisasi.

## 2. Environment Configuration (`config/ai.php` + `.env`)

```ini
AI_ENABLED=true
AI_PROVIDER=ollama                 # ollama | openai-compatible
AI_BASE_URL=http://127.0.0.1:11434
AI_MODEL=your-open-source-model
AI_TIMEOUT=60
AI_MAX_TOKENS=2048
AI_TEMPERATURE=0.2
```

- `AI_ENABLED=false` → fitur AI ditangani secara halus, pencatatan manual tetap berfungsi.
- Kredensi/API key **tidak pernah disimpan di source control**.

## 3. Component Diagram

```
Vue.js Chat UI (AIChatPanel)
        ↓ (Inertia/XHR)
Laravel AI Controller (AIController)
        ↓
AI Service (AIService) — orkestrasi, guardrails, format respons Bahasa Indonesia
        ↓
Financial Context Service (FinancialContextService) — baca-saja, workspace-scoped
        ↓
AI Provider Interface (AIProviderInterface)
        ├─ OllamaProvider
        └─ OpenAICompatibleProvider (vLLM, llama.cpp, OpenAI-compatible lainnya)
        ↓ (HTTP, env-configured)
Local LLM (Ollama / vLLM / llama.cpp)

Receipt Upload Path:
Vue.js Receipt Upload
        ↓
ReceiptExtractionService (vision model → JSON terstruktur)
        ↓
Draft transaction ditampilkan untuk diedit/dikonfirmasi pengguna
        ↓
Disimpan melalui jalur Laravel normal (controller/form-request/service)
```

## 4. Class Responsibilities

| Class | Tanggung Jawab |
|---|---|
| `AIProviderInterface` | Kontrak: `chat(array $messages, array $options)` |
| `OllamaProvider` | Memanggil Ollama `/api/chat` (streaming jika didukung) |
| `OpenAICompatibleProvider` | Memanggil endpoint OpenAI-compatible `/v1/chat/completions` |
| `AIService` | Memilih provider, membangun system prompt, menangani fallback, mencegah PII |
| `FinancialContextService` | Mengambil hanya data yang dibutuhkan untuk pertanyaan; read-only, workspace-scoped |
| `ReceiptExtractionService` | Menerima gambar struk, memanggil vision model, mengembalikan JSON terstruktur (nama toko, tanggal, total, item, kategori saran) |

## 5. AI Chat Transaction Parsing

Pengguna dapat mencatat transaksi melalui kalimat natural Bahasa Indonesia, contoh:

- "Saya gajian tanggal 28 sebesar Rp7.000.000 masuk rekening gaji." → income
- "Tadi beli makan siang 35 ribu." → expense
- "Kemarin beli bensin 50 ribu pakai cash." → expense
- "Pindahkan 500 ribu dari rekening gaji ke dompet." → transfer
- "Saya tarik uang 1 juta dari BCA untuk uang cash." → transfer
- "Transfer 200 ribu dari GoPay ke BRI." → transfer

AI mengekstrak:

- Jenis transaksi (income/expense/transfer)
- Nominal (BIGINT Rupiah)
- Tanggal
- Kategori
- Deskripsi
- Money location (dengan fallback jika tidak disebutkan)
- Rincian item (jika tersedia, untuk pengeluaran belanja)

#### Khusus Transfer

Untuk transfer, AI mengekstrak tambahan:

- Source Money Location (dari mana uang dipindahkan)
- Destination Money Location (ke mana uang dipindahkan)

Jika source atau destination ambigu (tidak jelas atau belum disebutkan), AI **harus meminta klarifikasi** kepada pengguna sebelum menampilkan draft.

Jika informasi penting belum disebutkan, AI gunakan default atau tanyakan kepada pengguna.

**AI tidak boleh mengarang nominal, tanggal, kategori, atau sumber uang.**

Hasil ekstraksi ditampilkan sebagai **draft transaksi** yang dapat diperiksa, diedit, dan dikonfirmasi pengguna. Tidak ada transaksi yang disimpan otomatis tanpa konfirmasi.

## 6. Receipt OCR / Vision Processing

Pengguna dapat mengunggah atau memfoto nota belanja. AI/OCR mengekstrak:

- Nama toko
- Tanggal
- Total pembayaran
- Item belanja (jika tersedia)
- Harga item (jika tersedia)
- Kategori pengeluaran (saran)

Hasil OCR/AI ditampilkan sebagai draft transaksi yang dapat diperiksa, diedit, dan dikonfirmasi pengguna.

Jika foto tidak terbaca dengan jelas, minta pengguna memasukkan atau mengoreksi informasi yang tidak terbaca.

## 7. Data-Flow Rules

1. **Konteks minimal**: hanya data keuangan yang dibutuhkan untuk pertanyaan; tidak pernah seluruh buku besar.
2. **Isolasi workspace**: konteks hanya mencakup workspace aktif pengguna; data workspace lain tidak pernah masuk ke prompt.
3. **Tanpa rahasia**: kredensi, password, token, API key dikecualikan dari konteks.
4. **Query read-only**: FinancialContextService hanya menggunakan Eloquent SELECT.
5. **Guardrail tulis**: saran transaksi dari AI ditampilkan sebagai preview; pengguna mengonfirmasi; disimpan melalui jalur Laravel normal (controller/form-request/service).
6. **Degradasi halus**: jika `AI_ENABLED=false` atau provider tidak terjangkau, balas dalam Bahasa Indonesia bahwa advisor AI tidak tersedia; perhitungan dan pencatatan manual tetap berfungsi.

## 8. AI Capabilities

| Kemampuan | Pendukung |
|---|---|
| Pencatatan transaksi via chat (income/expense/transfer) | AIService + FinancialContextService |
| Pencatatan via foto struk (OCR/vision) | ReceiptExtractionService + konfirmasi pengguna |
| Pertanyaan keuangan alami (Bahasa Indonesia) | AIService + FinancialContextService |
| Ringkasan keuangan bulanan | AIService + data aktual dari aplikasi |
| Jawaban pertanyaan keuangan | AIService + FinancialContextService (read-only) |

## 9. Fallback Behavior

- Provider tidak terjangkau / `AI_ENABLED=false`: assistant menjawab dalam Bahasa Indonesia bahwa fitur AI tidak tersedia; pencatatan manual, formulir, dan perhitungan saldo tetap berfungsi sepenuhnya.
- Gambar bukan struk: ReceiptExtractionService mengembalikan indikasi bukan struk; pengguna diberitahu, tidak ada preview transaksi yang dibuat.
