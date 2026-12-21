"""Uji kelayakan: Keras -> ONNX -> onnxruntime. Bukan bagian produk; hapus setelah dipakai."""
import os
from pathlib import Path

os.environ["KERAS_BACKEND"] = "tensorflow"
os.environ["TF_CPP_MIN_LOG_LEVEL"] = "3"

import numpy as np
import keras
from keras import layers

model = keras.Sequential([
    keras.Input(shape=(128, 128, 3)),
    layers.Rescaling(1.0 / 255),
    layers.Conv2D(16, 3, activation="relu"),
    layers.MaxPooling2D(),
    layers.Conv2D(32, 3, activation="relu"),
    layers.MaxPooling2D(),
    layers.GlobalAveragePooling2D(),
    layers.Dense(5, activation="softmax"),
])

contoh = np.random.randint(0, 256, size=(1, 128, 128, 3)).astype("float32")
hasil_keras = model(contoh, training=False).numpy()

tujuan = Path(__file__).parent / "spike.onnx"
model.export(str(tujuan), format="onnx")
print("Ekspor ONNX berhasil:", tujuan)

import onnxruntime as ort

sesi = ort.InferenceSession(str(tujuan), providers=["CPUExecutionProvider"])
nama_input = sesi.get_inputs()[0].name
hasil_onnx = sesi.run(None, {nama_input: contoh})[0]

print("Selisih maksimum Keras vs ONNX:", float(np.abs(hasil_keras - hasil_onnx).max()))