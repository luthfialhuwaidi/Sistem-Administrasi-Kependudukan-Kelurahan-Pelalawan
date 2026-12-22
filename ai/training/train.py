"""Melatih CNN kualitas gambar dokumen (SIAP PELALAWAN), mengevaluasi, lalu mengekspor ke ONNX.

Jalankan dari folder utama project:
  python ai/training/train.py --cepat     (2 epoch, untuk menguji seluruh rantai)
  python ai/training/train.py             (training penuh, maks 40 epoch dengan early stopping)
"""
import json
import os
import sys
import time
from pathlib import Path

os.environ["KERAS_BACKEND"] = "tensorflow"
os.environ["TF_CPP_MIN_LOG_LEVEL"] = "2"

import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt
import numpy as np
import tensorflow as tf
import keras
from keras import layers
from sklearn.metrics import classification_report, confusion_matrix

BASE = Path(__file__).resolve().parent.parent
DATA = BASE / "dataset" / "processed"
MODELS = BASE / "models"
REPORTS = BASE / "reports"

KELAS = ["good", "blurry", "cropped", "low_light", "glare"]
UKURAN = 192
BATCH = 32
EPOCH = 2 if "--cepat" in sys.argv else 40
VERSI = "v1"


def muat(split, acak):
    ds = keras.utils.image_dataset_from_directory(
        str(DATA / split), labels="inferred", label_mode="int", class_names=KELAS,
        image_size=(UKURAN, UKURAN), batch_size=BATCH, shuffle=acak, seed=42,
    )
    return ds.cache().prefetch(tf.data.AUTOTUNE)


def bangun_model():
    return keras.Sequential([
        keras.Input(shape=(UKURAN, UKURAN, 3)),
        layers.Rescaling(1.0 / 255),
        layers.Conv2D(32, 3, padding="same", activation="relu"),
        layers.MaxPooling2D(),
        layers.Conv2D(64, 3, padding="same", activation="relu"),
        layers.MaxPooling2D(),
        layers.Conv2D(128, 3, padding="same", activation="relu"),
        layers.MaxPooling2D(),
        layers.Conv2D(128, 3, padding="same", activation="relu"),
        layers.MaxPooling2D(),
        layers.Flatten(),
        layers.Dropout(0.4),
        layers.Dense(128, activation="relu"),
        layers.Dropout(0.3),
        layers.Dense(len(KELAS), activation="softmax"),
    ], name="siap_cnn")


def simpan_kurva(riwayat):
    fig, (a, b) = plt.subplots(1, 2, figsize=(10, 4))
    a.plot(riwayat.history["accuracy"], label="train")
    a.plot(riwayat.history["val_accuracy"], label="validasi")
    a.set_title("Akurasi")
    a.set_xlabel("Epoch")
    a.legend()
    b.plot(riwayat.history["loss"], label="train")
    b.plot(riwayat.history["val_loss"], label="validasi")
    b.set_title("Loss")
    b.set_xlabel("Epoch")
    b.legend()
    fig.tight_layout()
    fig.savefig(REPORTS / "kurva_training.png", dpi=150)
    plt.close(fig)


def simpan_matriks(cm):
    fig, ax = plt.subplots(figsize=(6, 5))
    im = ax.imshow(cm, cmap="Blues")
    ax.set_xticks(range(len(KELAS)))
    ax.set_xticklabels(KELAS, rotation=45, ha="right")
    ax.set_yticks(range(len(KELAS)))
    ax.set_yticklabels(KELAS)
    ax.set_xlabel("Prediksi")
    ax.set_ylabel("Sebenarnya")
    ax.set_title("Confusion Matrix (data uji)")
    for i in range(len(KELAS)):
        for j in range(len(KELAS)):
            ax.text(j, i, int(cm[i, j]), ha="center", va="center",
                    color="white" if cm[i, j] > cm.max() / 2 else "black")
    fig.colorbar(im)
    fig.tight_layout()
    fig.savefig(REPORTS / "confusion_matrix.png", dpi=150)
    plt.close(fig)


def main():
    keras.utils.set_random_seed(42)
    MODELS.mkdir(parents=True, exist_ok=True)
    REPORTS.mkdir(parents=True, exist_ok=True)

    if not (DATA / "train").exists():
        print("Dataset belum ada. Jalankan dulu: python ai/training/buat_dataset.py")
        sys.exit(1)

    train, val, uji = muat("train", True), muat("val", False), muat("test", False)

    model = bangun_model()
    model.summary()
    model.compile(optimizer=keras.optimizers.Adam(1e-3), loss="sparse_categorical_crossentropy",
                  metrics=["accuracy"])

    mulai = time.time()
    riwayat = model.fit(train, validation_data=val, epochs=EPOCH, callbacks=[
        keras.callbacks.EarlyStopping(monitor="val_loss", patience=6, restore_best_weights=True),
        keras.callbacks.ReduceLROnPlateau(monitor="val_loss", factor=0.5, patience=3),
    ])
    print(f"Training selesai dalam {(time.time() - mulai) / 60:.1f} menit")
    simpan_kurva(riwayat)

    # ---- evaluasi pada data uji (dokumen sumber yang tidak pernah dilihat model)
    y_benar, y_duga = [], []
    for x, y in uji:
        p = model.predict(x, verbose=0)
        y_benar.extend(y.numpy().tolist())
        y_duga.extend(np.argmax(p, axis=1).tolist())

    laporan_teks = classification_report(y_benar, y_duga, target_names=KELAS, digits=4)
    laporan_json = classification_report(y_benar, y_duga, target_names=KELAS, digits=4, output_dict=True)
    cm = confusion_matrix(y_benar, y_duga, labels=list(range(len(KELAS))))
    simpan_matriks(cm)

    (REPORTS / "classification_report.txt").write_text(laporan_teks, encoding="utf-8")
    (REPORTS / "metrics.json").write_text(
        json.dumps({"versi": VERSI, "epoch_dijalankan": len(riwayat.history["loss"]),
                    "akurasi_uji": laporan_json["accuracy"], "laporan": laporan_json,
                    "confusion_matrix": cm.tolist()}, indent=2), encoding="utf-8")
    print("\n=== HASIL PADA DATA UJI ===")
    print(laporan_teks)
    print("Confusion matrix (baris = sebenarnya, kolom = prediksi):")
    print(cm)

    # ---- simpan model
    path_keras = MODELS / f"siap_cnn_{VERSI}.keras"
    model.save(path_keras)
    print("Model Keras tersimpan:", path_keras)

    # ---- ekspor ONNX + verifikasi
    path_onnx = MODELS / f"siap_cnn_{VERSI}.onnx"
    onnx_ok = False
    try:
        model.export(str(path_onnx), format="onnx")
        import onnxruntime as ort

        sesi = ort.InferenceSession(str(path_onnx), providers=["CPUExecutionProvider"])
        nama = sesi.get_inputs()[0].name
        x, _ = next(iter(uji))
        x_np = x.numpy().astype("float32")
        keras_out = model.predict(x_np, verbose=0)
        onnx_out = np.concatenate([sesi.run(None, {nama: x_np[i:i + 1]})[0] for i in range(len(x_np))])
        selisih = float(np.abs(keras_out - onnx_out).max())
        sama = float((keras_out.argmax(1) == onnx_out.argmax(1)).mean())

        sampel = x_np[:1]
        t0 = time.perf_counter()
        for _ in range(20):
            sesi.run(None, {nama: sampel})
        ms = (time.perf_counter() - t0) / 20 * 1000

        ringkas = (f"Selisih maksimum Keras vs ONNX: {selisih:.6f}\n"
                   f"Kesesuaian prediksi: {sama * 100:.1f}%\n"
                   f"Waktu prediksi ONNX per gambar: {ms:.1f} ms\n")
        (REPORTS / "verifikasi_onnx.txt").write_text(ringkas, encoding="utf-8")
        print("\n=== VERIFIKASI ONNX ===\n" + ringkas)
        onnx_ok = True
    except Exception as e:  # noqa: BLE001
        print("\n!!! GAGAL mengekspor/memverifikasi ONNX:", repr(e))
        print("Model Keras tetap tersimpan. Kirim pesan error di atas.")

    (MODELS / "labels.json").write_text(json.dumps({
        "versi": VERSI, "kelas": KELAS, "ukuran": UKURAN,
        "berkas_onnx": path_onnx.name if onnx_ok else None,
    }, indent=2), encoding="utf-8")


if __name__ == "__main__":
    main()