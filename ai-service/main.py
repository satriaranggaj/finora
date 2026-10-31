import os
import json
import uuid
import time
from typing import List, Optional, Dict, Any
from datetime import datetime, timezone
from fastapi import FastAPI, HTTPException, File, UploadFile, Form, Header, Depends
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
from PIL import Image
import io

app = FastAPI(title="Finora AI Service", version="1.0.0")

# ---------- Konfigurasi via Environment ----------
API_KEY = os.getenv("AI_API_KEY", "")
AI_BASE_URL = os.getenv("AI_BASE_URL", "http://localhost:8001")
ENVIRONMENT = os.getenv("ENVIRONMENT", "development")

# CORS: jangan menggunakan wildcard bersama credentials.
# Dalam production, tentukan origin Laravel secara eksplisit.
_cors_origins = os.getenv("AI_CORS_ORIGINS", "")
cors_origins = [o.strip() for o in _cors_origins.split(",") if o.strip()] if _cors_origins else ["http://localhost:8000"]

app = FastAPI(title="Finora AI Service", version="1.0.0")

app.add_middleware(
    CORSMiddleware,
    allow_origins=cors_origins,
    allow_credentials=bool(API_KEY),  # Hanya enable credentials jika API key dikonfigurasi
    allow_methods=["GET", "POST", "OPTIONS"],
    allow_headers=["Content-Type", "Authorization", "X-API-Key"],
)

# ---------- Validasi keamanan ----------
if ENVIRONMENT == "production" and not API_KEY:
    import logging
    logging.getLogger("uvicorn").warning(
        "PERINGATAN: AI_API_KEY tidak dikonfigurasi di production. "
        "Endpoint AI tidak dilindungi otentikasi."
    )
MODEL_NAME = os.getenv("MODEL_NAME", "TinyLlama/TinyLlama-1.1B-Chat-v1.0")
DEVICE = os.getenv("DEVICE", "cpu")  # cpu | cuda | auto
MAX_TOKENS = int(os.getenv("MAX_TOKENS", "2048"))
TEMPERATURE = float(os.getenv("TEMPERATURE", "0.2"))
SYSTEM_PROMPT = os.getenv(
    "AI_SYSTEM_PROMPT",
    "Anda adalah asisten keuangan pribadi Finora. Tugas Anda membantu pengguna mencatat pemasukan, pengeluaran, dan transfer uang melalui percakapan dalam Bahasa Indonesia. Ekstrak jenis transaksi (income/expense/transfer), nominal Rupiah (integer), tanggal, kategori, deskripsi, dan money location. Jika informasi penting kurang jelas, minta klarifikasi kepada pengguna. Jangan mengarang nominal, tanggal, kategori, atau sumber uang. Gunakan mata uang IDR dan zona waktu Asia/Jakarta.",
)

# ---------- Model (lazy load) ----------
model = None
tokenizer = None
model_loaded = False
model_error: Optional[str] = None


def load_model():
    """Muat model open-source saat startup (opsional)."""
    global model, tokenizer, model_loaded, model_error
    try:
        from transformers import AutoModelForCausalLM, AutoTokenizer
        import torch

        tokenizer = AutoTokenizer.from_pretrained(MODEL_NAME)
        model_kwargs: Dict[str, Any] = {}
        if DEVICE != "cpu":
            model_kwargs["device_map"] = "auto"
        else:
            model_kwargs["torch_dtype"] = "auto"

        model = AutoModelForCausalLM.from_pretrained(MODEL_NAME, **model_kwargs)
        model_loaded = True
    except Exception as exc:  # noqa: BLE001
        model_loaded = False
        model_error = str(exc)


@app.on_event("startup")
async def _startup():
    load_model()


# ---------- Auth helper ----------
def verify_api_key(x_api_key: Optional[str] = Header(default=None, alias="X-API-Key")):
    if API_KEY and x_api_key != API_KEY:
        raise HTTPException(status_code=401, detail="Invalid API key")


# ---------- Skema OpenAI-compatible ----------
class ChatMessage(BaseModel):
    role: str
    content: str


class ChatCompletionRequest(BaseModel):
    model: Optional[str] = None
    messages: List[ChatMessage]
    temperature: Optional[float] = None
    max_tokens: Optional[int] = None
    stream: Optional[bool] = False


class ChatCompletionResponse(BaseModel):
    id: str
    object: str = "chat.completion"
    created: int
    model: str
    choices: List[Dict[str, Any]]


# ---------- Endpoint: models ----------
@app.get("/v1/models", dependencies=[Depends(verify_api_key)])
async def list_models():
    return {
        "object": "list",
        "data": [
            {
                "id": MODEL_NAME,
                "object": "model",
                "created": int(datetime.now(timezone.utc).timestamp()),
                "owned_by": "finora-ai",
            }
        ],
    }


# ---------- Endpoint: chat/completions ----------
@app.post("/v1/chat/completions", dependencies=[Depends(verify_api_key)])
async def chat_completions(req: ChatCompletionRequest):
    user_message = ""
    for m in reversed(req.messages):
        if m.role == "user":
            user_message = m.content
            break

    temperature = req.temperature if req.temperature is not None else TEMPERATURE
    max_tokens = req.max_tokens if req.max_tokens is not None else MAX_TOKENS
    model_id = req.model or MODEL_NAME

    # Fallback jika model tidak berhasil dimuat (demo / development)
    if not model_loaded:
        fallback = (
            f"Maaf, model AI ({MODEL_NAME}) belum tersedia di server FastAPI ini. "
            f"Error: {model_error or 'tidak diketahui'}. "
            f"Pesan Anda: '{user_message[:120]}...'\n\n"
            "Anda masih dapat mencatat transaksi secara manual melalui formulir."
        )
        return {
            "id": f"chatcmpl-{uuid.uuid4().hex[:12]}",
            "object": "chat.completion",
            "created": int(time.time()),
            "model": model_id,
            "choices": [
                {
                    "index": 0,
                    "message": {"role": "assistant", "content": fallback},
                    "finish_reason": "stop",
                }
            ],
        }

    # ---------- Inferensi model sebenarnya ----------
    try:
        import torch

        # Susun prompt dalam format chat sederhana
        prompt = SYSTEM_PROMPT + "\n\n"
        for m in req.messages:
            role = m.role
            content = m.content
            if role == "system":
                prompt += f"System: {content}\n"
            elif role == "user":
                prompt += f"Pengguna: {content}\n"
            elif role == "assistant":
                prompt += f"Asisten: {content}\n"
        prompt += "Asisten: "

        inputs = tokenizer(prompt, return_tensors="pt")
        if DEVICE != "cpu" and torch.cuda.is_available():
            inputs = {k: v.to("cuda") for k, v in inputs.items()}

        output = model.generate(
            **inputs,
            max_new_tokens=max_tokens,
            temperature=temperature,
            do_sample=True,
            pad_token_id=tokenizer.eos_token_id,
        )

        generated = tokenizer.decode(output[0], skip_special_tokens=True)
        # Ambil hanya bagian setelah "Asisten: " terakhir
        if "Asisten: " in generated:
            answer = generated.split("Asisten: ")[-1].strip()
        else:
            answer = generated.strip()

        return {
            "id": f"chatcmpl-{uuid.uuid4().hex[:12]}",
            "object": "chat.completion",
            "created": int(time.time()),
            "model": model_id,
            "choices": [
                {
                    "index": 0,
                    "message": {"role": "assistant", "content": answer},
                    "finish_reason": "stop",
                }
            ],
        }
    except Exception:  # noqa: BLE001
        raise HTTPException(status_code=500, detail="Layanan AI mengalami gangguan internal.")


# ---------- Endpoint: receipt / extraction ----------
@app.post("/v1/receipt/extract", dependencies=[Depends(verify_api_key)])
async def receipt_extract(
    image: UploadFile = File(...),
):
    """Endpoint placeholder untuk ekstraksi struk belanja.

    Jika model vision (Donut / TrOCR / LLaVA) dimuat, ganti logika di bawah
    dengan inferensi sebenarnya. Saat ini mengembalikan indikasi bahwa
    gambar diterima tetapi ekstraksi otomatis belum tersedia.
    """
    try:
        contents = await image.read()
        img = Image.open(io.BytesIO(contents)).convert("RGB")
        width, height = img.size
    except Exception:
        raise HTTPException(status_code=400, detail="Gambar tidak valid atau tidak dapat dibaca.")

    return {
        "is_receipt": True,
        "store": None,
        "date": None,
        "total": None,
        "items": [],
        "category": None,
        "message": (
            "Gambar struk diterima. Untuk ekstraksi otomatis, muat model vision "
            "(Donut / TrOCR / LLaVA) di endpoint ini."
        ),
        "image_size": {"width": width, "height": height},
    }


# ---------- Health check ----------
@app.get("/health")
async def health():
    return {
        "status": "ok",
        "model_loaded": model_loaded,
        "model": MODEL_NAME,
        "device": DEVICE,
    }


if __name__ == "__main__":
    import uvicorn

    uvicorn.run(app, host="0.0.0.0", port=int(os.getenv("PORT", "8001")))
