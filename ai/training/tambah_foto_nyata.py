"""Menambahkan foto SUNGGUHAN (kelas good) ke dataset: empat kelas lain dibuat dari foto itu.
Jalankan SETELAH buat_dataset.py dan SEBELUM train.py.
Foto sumber: ai/dataset/real_base/*.jpg  (hanya foto yang BAGUS).
"""
import csv
import json
import random
import sys
from pathlib import Path

import cv2
import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent))
import buat_dataset as bd

if not hasattr(bd, "bingkai_dokumen"):
    sys.exit("buat_dataset.py belum diperbarui (fungsi bingkai_dokumen tidak ditemukan). Terapkan patch dulu.")

SUMBER = bd.BASE / "dataset" / "real_base"
VARIAN = {"train": 6, "val": 2, "test": 2}


def adegan_dari_foto(rgb):
    h, w = rgb.shape[:2]
    s = bd.S / max(h, w)
    nh, nw = max(1, round(h * s)), max(1, round(w * s))
    kecil = cv2.resize(rgb, (nw, nh), interpolation=cv2.INTER_AREA)
    kanvas = np.full((bd.S, bd.S, 3), 128, np.uint8)
    y, x = (bd.S - nh) // 2, (bd.S - nw) // 2
    kanvas[y:y + nh, x:x + nw] = kecil
    return kanvas, (x, y, x + nw, y + nh)


def main():
    berkas = sorted(p for p in SUMBER.glob("*") if p.suffix.lower() in {".jpg", ".jpeg", ".png"})
    if len(berkas) < 10:
        sys.exit(f"Butuh minimal 10 foto bagus di {SUMBER} (ditemukan {len(berkas)}).")
    if not (bd.OUT / "train").exists():
        sys.exit("Jalankan dulu: python ai/training/buat_dataset.py")

    rng = random.Random(bd.SEED + 1)
    np.random.seed(bd.SEED + 1)
    rng.shuffle(berkas)
    n = len(berkas)
    n_uji = n_val = max(2, round(n * 0.15))

    manifest, hitung = [], {}
    for i, path in enumerate(berkas):
        split = "test" if i < n_uji else ("val" if i < n_uji + n_val else "train")
        bgr = cv2.imdecode(np.fromfile(str(path), dtype=np.uint8), cv2.IMREAD_COLOR)
        if bgr is None:
            print("Dilewati (tidak terbaca):", path.name)
            continue
        adegan, bbox = adegan_dari_foto(cv2.cvtColor(bgr, cv2.COLOR_BGR2RGB))
        doc_id = f"real{i + 1:02d}"
        for v in range(1, VARIAN[split] + 1):
            for kelas in bd.KELAS:
                img, param = bd.DEGRADASI[kelas](adegan, bbox, rng)
                if kelas != "cropped" and rng.random() < 0.8:
                    img = bd.bingkai_dokumen(img, bbox, rng)
                folder = bd.OUT / split / kelas
                folder.mkdir(parents=True, exist_ok=True)
                nama = f"{doc_id}_v{v}_{kelas}.jpg"
                bd.simpan(img, folder / nama, rng)
                manifest.append([split, doc_id, "foto_nyata", v, kelas, f"{split}/{kelas}/{nama}", json.dumps(param)])
                hitung[(split, kelas)] = hitung.get((split, kelas), 0) + 1

    with open(bd.OUT / "manifest_nyata.csv", "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f)
        w.writerow(["split", "dokumen_sumber", "jenis", "varian", "kelas", "berkas", "parameter"])
        w.writerows(manifest)

    print(f"Foto nyata dipakai: {n} (train/val/test dibagi PER FOTO)")
    for split in ("train", "val", "test"):
        print(f"  tambahan {split}: " + ", ".join(f"{k}={hitung.get((split, k), 0)}" for k in bd.KELAS))


if __name__ == "__main__":
    main()