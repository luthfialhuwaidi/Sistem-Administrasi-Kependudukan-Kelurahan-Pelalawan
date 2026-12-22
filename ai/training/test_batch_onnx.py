
from pathlib import Path

import numpy as np
import onnxruntime as ort
from PIL import Image
from sklearn.metrics import classification_report, confusion_matrix

BASE_DIR = Path(__file__).resolve().parents[2]
TEST_DIR = BASE_DIR / "ai" / "dataset" / "processed" / "test"
MODEL_PATH = BASE_DIR / "ai" / "models" / "siap_cnn_v1.onnx"

# Harus sama dengan urutan kelas pada saat training.
CLASSES = ["good", "blurry", "cropped", "low_light", "glare"]

session = ort.InferenceSession(
    str(MODEL_PATH),
    providers=["CPUExecutionProvider"],
)
input_name = session.get_inputs()[0].name

y_true = []
y_pred = []
skipped = 0

for label_index, label in enumerate(CLASSES):
    folder = TEST_DIR / label

    if not folder.is_dir():
        print(f"PERINGATAN: folder tidak ditemukan: {folder}")
        continue

    files = [
        p for p in folder.iterdir()
        if p.is_file() and p.suffix.lower() in {
            ".jpg", ".jpeg", ".png", ".webp"
        }
    ]

    print(f"Menguji kelas {label}: {len(files)} gambar")

    for path in files:
        try:
            with Image.open(path) as img:
                img = img.convert("RGB").resize((192, 192))
                array = np.asarray(img, dtype=np.float32)

            array = np.expand_dims(array, axis=0)
            output = session.run(None, {input_name: array})[0]
            scores = np.asarray(output)[0]

            if len(scores) != len(CLASSES):
                raise ValueError(
                    f"Output model berisi {len(scores)} nilai, "
                    f"seharusnya {len(CLASSES)}"
                )

            y_true.append(label_index)
            y_pred.append(int(np.argmax(scores)))

        except Exception as exc:
            skipped += 1
            print(f"Gagal membaca {path.name}: {exc}")

if not y_true:
    raise SystemExit(
        "Tidak ada gambar berhasil diuji. Periksa folder dataset."
    )

print("\n=== LAPORAN PENGUJIAN ONNX ===")
print(f"Total berhasil diuji: {len(y_true)}")
print(f"Gagal dilewati      : {skipped}")
print(f"Akurasi keseluruhan : "
      f"{np.mean(np.array(y_true) == np.array(y_pred)):.2%}")

print("\n=== CLASSIFICATION REPORT ===")
print(classification_report(
    y_true,
    y_pred,
    labels=list(range(len(CLASSES))),
    target_names=CLASSES,
    zero_division=0,
    digits=4,
))

print("=== CONFUSION MATRIX ===")
print("Urutan kelas:", CLASSES)
print(confusion_matrix(
    y_true,
    y_pred,
    labels=list(range(len(CLASSES))),
))
