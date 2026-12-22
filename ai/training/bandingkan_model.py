import json
import numpy as np
import keras
import onnxruntime as ort
from pathlib import Path
from sklearn.metrics import accuracy_score, confusion_matrix, classification_report

KELAS = ["good", "blurry", "cropped", "low_light", "glare"]
UKURAN = 192

model = keras.models.load_model("ai/models/siap_cnn_v1.keras")
session = ort.InferenceSession(
    "ai/models/siap_cnn_v1.onnx",
    providers=["CPUExecutionProvider"]
)
input_name = session.get_inputs()[0].name

dataset = keras.utils.image_dataset_from_directory(
    "ai/dataset/processed/test",
    labels="inferred",
    label_mode="int",
    class_names=KELAS,
    image_size=(UKURAN, UKURAN),
    batch_size=32,
    shuffle=False
)

y_true, pred_keras, pred_onnx = [], [], []
max_diff = 0.0

for x, y in dataset:
    x_np = x.numpy().astype("float32")
    out_keras = model.predict(x_np, verbose=0)
    out_onnx = session.run(None, {input_name: x_np})[0]

    max_diff = max(max_diff, float(np.abs(out_keras - out_onnx).max()))
    y_true.extend(y.numpy().tolist())
    pred_keras.extend(out_keras.argmax(axis=1).tolist())
    pred_onnx.extend(out_onnx.argmax(axis=1).tolist())

print("\n=== PERBANDINGAN DATA UJI ===")
print("Jumlah gambar       :", len(y_true))
print("Akurasi Keras       :", f"{accuracy_score(y_true, pred_keras)*100:.2f}%")
print("Akurasi ONNX        :", f"{accuracy_score(y_true, pred_onnx)*100:.2f}%")
print("Prediksi sama       :", f"{np.mean(np.array(pred_keras)==np.array(pred_onnx))*100:.2f}%")
print("Selisih maksimum    :", f"{max_diff:.10g}")

print("\n=== LAPORAN ONNX ===")
print(classification_report(
    y_true, pred_onnx, labels=list(range(len(KELAS))),
    target_names=KELAS, digits=4, zero_division=0
))

print("=== CONFUSION MATRIX ONNX ===")
print(confusion_matrix(y_true, pred_onnx, labels=list(range(len(KELAS)))))
