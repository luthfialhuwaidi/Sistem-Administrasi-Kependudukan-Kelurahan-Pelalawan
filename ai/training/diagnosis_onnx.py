import numpy as np
import tensorflow as tf
import keras
import onnxruntime as ort
from pathlib import Path

root = Path(".")
model_path = root / "ai/models/siap_cnn_v1.keras"
onnx_path = root / "ai/models/siap_cnn_v1.onnx"

try:
    print("1. Memuat model Keras...")
    model = keras.models.load_model(model_path)

    print("2. Memuat model ONNX...")
    session = ort.InferenceSession(
        str(onnx_path),
        providers=["CPUExecutionProvider"]
    )

    print("Input ONNX:", session.get_inputs()[0].shape)
    print("Output ONNX:", session.get_outputs()[0].shape)

    print("3. Membandingkan prediksi...")
    x = np.random.randint(
        0, 256, size=(2, 192, 192, 3)
    ).astype("float32")

    keras_out = model.predict(x, verbose=0)
    input_name = session.get_inputs()[0].name
    onnx_out = session.run(None, {input_name: x})[0]

    print("Bentuk keluaran Keras:", keras_out.shape)
    print("Bentuk keluaran ONNX:", onnx_out.shape)
    print("Selisih maksimum:", np.abs(keras_out - onnx_out).max())
    print("Prediksi Keras:", keras_out.argmax(axis=1))
    print("Prediksi ONNX:", onnx_out.argmax(axis=1))
    print("VERIFIKASI SELESAI")

except Exception:
    import traceback
    traceback.print_exc()
