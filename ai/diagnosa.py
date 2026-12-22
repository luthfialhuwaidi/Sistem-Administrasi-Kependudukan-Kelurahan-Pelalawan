"""Membandingkan cara memperkecil gambar. Hapus setelah dipakai."""
import json
import sys
from pathlib import Path

import cv2
import numpy as np
import onnxruntime as ort

BASE = Path(__file__).resolve().parent
meta = json.loads((BASE / "models" / "labels.json").read_text(encoding="utf-8"))
kelas, U = meta["kelas"], int(meta["ukuran"])
sesi = ort.InferenceSession(str(BASE / "models" / meta["berkas_onnx"]), providers=["CPUExecutionProvider"])
nama = sesi.get_inputs()[0].name


def prediksi(img):
    p = sesi.run(None, {nama: img.astype("float32")[None, ...]})[0].reshape(-1)
    i = int(p.argmax())
    return f"{kelas[i]} ({p[i] * 100:.1f}%)"


def peras(img):
    return cv2.resize(img, (U, U), interpolation=cv2.INTER_AREA)


def letterbox(img):
    h, w = img.shape[:2]
    s = U / max(h, w)
    nh, nw = max(1, round(h * s)), max(1, round(w * s))
    kecil = cv2.resize(img, (nw, nh), interpolation=cv2.INTER_AREA)
    kanvas = np.full((U, U, 3), 128, np.uint8)
    y, x = (U - nh) // 2, (U - nw) // 2
    kanvas[y:y + nh, x:x + nw] = kecil
    return kanvas


def tengah(img):
    h, w = img.shape[:2]
    m = min(h, w)
    y, x = (h - m) // 2, (w - m) // 2
    return cv2.resize(img[y:y + m, x:x + m], (U, U), interpolation=cv2.INTER_AREA)


for path in sys.argv[1:]:
    data = np.fromfile(path, dtype=np.uint8)
    img = cv2.cvtColor(cv2.imdecode(data, cv2.IMREAD_COLOR), cv2.COLOR_BGR2RGB)
    print(f"\n{Path(path).name}  ({img.shape[1]} x {img.shape[0]})")
    print("  diperas jadi persegi (cara sekarang):", prediksi(peras(img)))
    print("  letterbox (rasio dijaga)            :", prediksi(letterbox(img)))
    print("  potong tengah persegi               :", prediksi(tengah(img)))