"""Inference CNN kualitas gambar dokumen via ONNX Runtime (tanpa TensorFlow).

Dipanggil Laravel:  python ai/predict.py <gambar1> [<gambar2> ...]
Keluaran: SATU objek JSON di stdout. Pesan lain tidak boleh ke stdout.
"""
import json
import sys
import time
from pathlib import Path

BASE = Path(__file__).resolve().parent
MODELS = BASE / "models"

def letterbox(img, ukuran):
    """Memperkecil dengan menjaga rasio, sisanya diisi abu-abu (sama dengan pembuatan dataset)."""
    import cv2
    import numpy as np

    h, w = img.shape[:2]
    s = ukuran / max(h, w)
    nh, nw = max(1, round(h * s)), max(1, round(w * s))
    kecil = cv2.resize(img, (nw, nh), interpolation=cv2.INTER_AREA)
    kanvas = np.full((ukuran, ukuran, 3), 128, np.uint8)
    y, x = (ukuran - nh) // 2, (ukuran - nw) // 2
    kanvas[y:y + nh, x:x + nw] = kecil
    return kanvas

def keluar(data, kode=0):
    sys.stdout.write(json.dumps(data))
    sys.stdout.flush()
    sys.exit(kode)


def main():
    mulai = time.perf_counter()
    paths = sys.argv[1:]
    if not paths:
        keluar({"ok": False, "error": "tidak ada gambar yang diberikan"}, 2)

    try:
        import cv2
        import numpy as np
        import onnxruntime as ort

        ort.set_default_logger_severity(3)
        meta = json.loads((MODELS / "labels.json").read_text(encoding="utf-8"))
        if not meta.get("berkas_onnx"):
            keluar({"ok": False, "error": "model ONNX belum tersedia"}, 3)

        kelas, ukuran = meta["kelas"], int(meta["ukuran"])
        sesi = ort.InferenceSession(str(MODELS / meta["berkas_onnx"]), providers=["CPUExecutionProvider"])
        nama_input = sesi.get_inputs()[0].name

        hasil = []
        for path in paths:
            data = np.fromfile(path, dtype=np.uint8)
            img = cv2.imdecode(data, cv2.IMREAD_COLOR) if data.size else None
            if img is None:
                hasil.append({"path": path, "ok": False, "error": "gambar tidak dapat dibaca"})
                continue

            img = cv2.cvtColor(img, cv2.COLOR_BGR2RGB)
            img = letterbox(img, ukuran)
            x = img.astype("float32")[None, ...]          # 0-255, bentuk (1, H, W, 3)

            t0 = time.perf_counter()
            prob = np.asarray(sesi.run(None, {nama_input: x})[0]).reshape(-1)
            indeks = int(prob.argmax())
            hasil.append({
                "path": path,
                "ok": True,
                "label": kelas[indeks],
                "confidence": round(float(prob[indeks]), 4),
                "probabilitas": {k: round(float(p), 4) for k, p in zip(kelas, prob)},
                "inference_ms": int((time.perf_counter() - t0) * 1000),
            })

        keluar({"ok": True, "model_version": meta["versi"], "hasil": hasil,
                "total_ms": int((time.perf_counter() - mulai) * 1000)})
    except SystemExit:
        raise
    except Exception as e:  # noqa: BLE001
        keluar({"ok": False, "error": f"{type(e).__name__}: {e}"}, 1)


if __name__ == "__main__":
    main()