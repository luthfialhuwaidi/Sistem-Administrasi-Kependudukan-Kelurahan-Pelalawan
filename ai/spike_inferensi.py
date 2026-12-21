"""Mengukur biaya inference ONNX tanpa TensorFlow. Hapus setelah dipakai."""
import time
from pathlib import Path

t0 = time.perf_counter()
import numpy as np
import onnxruntime as ort

t1 = time.perf_counter()
sesi = ort.InferenceSession(str(Path(__file__).parent / "spike.onnx"), providers=["CPUExecutionProvider"])
nama = sesi.get_inputs()[0].name
x = np.random.randint(0, 256, size=(1, 128, 128, 3)).astype("float32")

t2 = time.perf_counter()
sesi.run(None, {nama: x})
t3 = time.perf_counter()

print(f"import: {t1 - t0:.2f} dtk | muat model: {t2 - t1:.2f} dtk | prediksi: {t3 - t2:.3f} dtk")