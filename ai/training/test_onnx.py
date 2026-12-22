
from pathlib import Path

import numpy as np
import onnxruntime as ort
from PIL import Image

BASE_DIR = Path(__file__).resolve().parents[2]
MODEL_PATH = BASE_DIR / "ai" / "models" / "siap_cnn_v1.onnx"

CLASSES = [
    "good",
    "blurry",
    "cropped",
    "low_light",
    "glare",
]


def predict(image_path):
    image_path = Path(image_path)

    if not image_path.is_file():
        raise FileNotFoundError(
            f"Gambar tidak ditemukan: {image_path}"
        )

    session = ort.InferenceSession(
        str(MODEL_PATH),
        providers=["CPUExecutionProvider"],
    )

    input_info = session.get_inputs()[0]

    with Image.open(image_path) as img:
        img = img.convert("RGB").resize((192, 192))
        image = np.asarray(img, dtype=np.float32)

    # Model memiliki layer Rescaling di dalam jaringan.
    # Karena itu, input tetap menggunakan rentang 0–255.
    image = np.expand_dims(image, axis=0)

    outputs = session.run(
        None,
        {input_info.name: image},
    )

    scores = np.asarray(outputs[0])[0]

    # Menampilkan skor mentah; pastikan interpretasinya
    # sesuai aktivasi output model sebelum menyebutnya probabilitas.
    predicted_index = int(np.argmax(scores))

    print("Prediksi :", CLASSES[predicted_index])
    print("Skor     :", scores[predicted_index])
    print("\nSeluruh skor:")

    for name, score in zip(CLASSES, scores):
        print(f"{name:12s}: {score:.4f}")


if __name__ == "__main__":
    import sys

    if len(sys.argv) != 2:
        print(
            "Penggunaan: py ai\\training\\test_onnx.py "
            '"path\\ke\\gambar.jpg"'
        )
        raise SystemExit(1)

    predict(sys.argv[1])
