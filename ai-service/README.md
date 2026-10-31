# Finora AI Service (FastAPI)

Backend AI terpisah untuk aplikasi Finora (Laravel). Menyediakan endpoint
kompatibel OpenAI sehingga Laravel dapat memanggilnya tanpa Ollama.

## Cara Menjalankan

1. Buat virtual environment:

   ```bash
   python -m venv venv
   venv\Scripts\activate   # Windows
   ```

2. Install dependencies:

   ```bash
   pip install -r requirements.txt
   ```

   Jika hanya ingin CPU-only dan lebih ringan, install torch dari wheel CPU:

   ```bash
   pip install --index-url https://download.pytorch.org/whl/cpu torch==2.3.0
   pip install -r requirements.txt
   ```

3. Salin `.env.example` ke `.env` dan sesuaikan `MODEL_NAME` jika diperlukan.

4. Jalankan server:

   ```bash
   python main.py
   # atau
   uvicorn main:app --host 0.0.0.0 --port 8001
   ```

5. Endpoint yang tersedia:

   - `GET  /health` — cek ketersediaan model
   - `GET  /v1/models` — daftar model
   - `POST /v1/chat/completions` — chat AI (kompatibel OpenAI)
   - `POST /v1/receipt/extract` — ekstraksi struk (placeholder)

## Integrasi dengan Laravel Finora

Di `.env` Laravel:

```ini
AI_ENABLED=true
AI_PROVIDER=openai-compatible
AI_BASE_URL=http://127.0.0.1:8001
AI_MODEL=TinyLlama/TinyLlama-1.1B-Chat-v1.0
AI_API_KEY=          # isi jika AI_API_KEY di FastAPI diisi
AI_TIMEOUT=60
AI_MAX_TOKENS=2048
AI_TEMPERATURE=0.2
```

Jika model belum terdownload, FastAPI akan menjawab dengan fallback
(teks penjelasan dalam Bahasa Indonesia) agar aplikasi tetap bisa diuji.
