<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI Enable
    |--------------------------------------------------------------------------
    |
    | Set false untuk menonaktifkan semua fitur AI secara halus. Pencatatan
    | transaksi manual dan perhitungan saldo tetap berfungsi sepenuhnya.
    |
    */

    'enabled' => env('AI_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | AI Provider
    |--------------------------------------------------------------------------
    |
    | Provider open-source yang didukung:
    | - ollama        -> Ollama (localhost:11434)
    | - openai-compatible -> vLLM, llama.cpp, atau endpoint OpenAI-compatible lainnya
    |
    */

    'provider' => env('AI_PROVIDER', 'ollama'),

    /*
    |--------------------------------------------------------------------------
    | Base URL & Model
    |--------------------------------------------------------------------------
    |
    | Diatur melalui environment variable. Tidak ada model yang di-hardcode.
    |
    */

    'base_url' => env('AI_BASE_URL', 'http://127.0.0.1:8001'),

    'model' => env('AI_MODEL', 'TinyLlama/TinyLlama-1.1B-Chat-v1.0'),

    /*
    |--------------------------------------------------------------------------
    | API Key (untuk provider OpenAI-compatible / FastAPI)
    |--------------------------------------------------------------------------
    |
    | Isi jika server FastAPI Anda mengaktifkan AI_API_KEY.
    */

    'api_key' => env('AI_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Inference Options
    |--------------------------------------------------------------------------
    */

    'timeout' => env('AI_TIMEOUT', 60),

    'max_tokens' => env('AI_MAX_TOKENS', 2048),

    'temperature' => env('AI_TEMPERATURE', 0.2),

    /*
    |--------------------------------------------------------------------------
    | System Prompt
    |--------------------------------------------------------------------------
    |
    | System prompt untuk asisten keuangan Finora. Ditulis dalam Bahasa
    | Indonesia dan mengikuti aturan guardrail yang sudah ditetapkan.
    |
    */

    'system_prompt' => env(
        'AI_SYSTEM_PROMPT',
        'Anda adalah asisten keuangan pribadi Finora. Tugas Anda membantu pengguna mencatat pemasukan, pengeluaran, dan transfer uang melalui percakapan dalam Bahasa Indonesia. Ekstrak jenis transaksi (income/expense/transfer), nominal Rupiah (integer), tanggal, kategori, deskripsi, dan money location. Jika informasi penting kurang jelas, minta klarifikasi kepada pengguna. Jangan mengarang nominal, tanggal, kategori, atau sumber uang. Jangan menjalankan SQL dan jangan langsung memodifikasi catatan keuangan. Setiap saran harus dikonfirmasi pengguna sebelum disimpan. Gunakan mata uang IDR dan zona waktu Asia/Jakarta.'
    ),

    /*
    |--------------------------------------------------------------------------
    | Receipt Extraction
    |--------------------------------------------------------------------------
    |
    | Konfigurasi untuk ekstraksi struk belanja melalui vision model.
    */

    'receipt' => [
        'enabled' => env('AI_RECEIPT_ENABLED', false),
        'model' => env('AI_RECEIPT_MODEL', null),
    ],

];
