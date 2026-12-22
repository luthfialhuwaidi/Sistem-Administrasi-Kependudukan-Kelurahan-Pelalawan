"""Pembuat dataset sintetis kualitas gambar dokumen (CNN SIAP PELALAWAN).

Semua dokumen berisi DATA FIKTIF dan diberi tanda CONTOH. Tidak ada dokumen asli warga.
Pemisahan train/val/test dilakukan PER DOKUMEN SUMBER agar tidak ada kebocoran data.

Jalankan dari folder utama project:  python ai/training/buat_dataset.py
"""
import csv
import json
import random
import shutil
from pathlib import Path

import cv2
import numpy as np
from PIL import Image, ImageDraw, ImageFont

BASE = Path(__file__).resolve().parent.parent
OUT = BASE / "dataset" / "processed"
LAPORAN = BASE / "reports"

SEED = 2026
KELAS = ["good", "blurry", "cropped", "low_light", "glare"]
S = 384        # ukuran adegan sebelum diperkecil
FINAL = 192    # ukuran masukan CNN
JUMLAH_DOK = {"ktp": 30, "kk": 30, "surat": 30}
ADEGAN_PER_DOK = 4

NAMA_DEPAN = ["Ahmad", "Budi", "Citra", "Dewi", "Eko", "Fitri", "Gita", "Hendra", "Indah", "Joko",
              "Kartika", "Lukman", "Maya", "Nur", "Oki", "Putri", "Rahmat", "Siti", "Taufik", "Umar",
              "Vina", "Wawan", "Yusuf", "Zahra"]
NAMA_BELAKANG = ["Santoso", "Wijaya", "Pratama", "Lestari", "Hidayat", "Saputra", "Rahayu", "Nugroho",
                 "Siregar", "Harahap", "Putra", "Utami", "Kurniawan", "Setiawan", "Maulana", "Ramadhan"]
JALAN = ["Jl. Merdeka", "Jl. Sudirman", "Jl. Diponegoro", "Jl. Pelita", "Jl. Mawar", "Jl. Melati", "Jl. Cempaka"]
AGAMA = ["ISLAM", "KRISTEN", "KATOLIK", "BUDHA"]
PEKERJAAN = ["PELAJAR/MAHASISWA", "WIRASWASTA", "KARYAWAN SWASTA", "PETANI/PEKEBUN", "PEDAGANG"]
KALIMAT = [
    "Orang tersebut benar berdomisili di wilayah kelurahan kami",
    "dan berkelakuan baik selama tinggal di lingkungan ini.",
    "Surat ini dibuat berdasarkan data yang ada pada kami",
    "serta keterangan dari Ketua RT dan RW setempat.",
    "Yang bersangkutan belum pernah tersangkut perkara apa pun",
    "menurut catatan dan pengetahuan kami.",
    "Surat ini dipergunakan untuk keperluan administrasi",
    "dan berlaku selama tiga bulan sejak tanggal diterbitkan.",
]

DAFTAR_FONT = {
    "biasa": ["arial.ttf", "calibri.ttf", "segoeui.ttf", "DejaVuSans.ttf"],
    "tebal": ["arialbd.ttf", "calibrib.ttf", "segoeuib.ttf", "DejaVuSans-Bold.ttf"],
}
_cache_font = {}


def font(jenis, ukuran):
    kunci = (jenis, ukuran)
    if kunci in _cache_font:
        return _cache_font[kunci]
    hasil = None
    for nama in DAFTAR_FONT[jenis]:
        for folder in ("C:/Windows/Fonts/", ""):
            try:
                hasil = ImageFont.truetype(folder + nama, ukuran)
                break
            except OSError:
                continue
        if hasil is not None:
            break
    if hasil is None:
        hasil = ImageFont.load_default(size=ukuran)
    _cache_font[kunci] = hasil
    return hasil


def nama_acak(rng):
    return f"{rng.choice(NAMA_DEPAN)} {rng.choice(NAMA_BELAKANG)}"


def angka(rng, n):
    return "".join(str(rng.randint(0, 9)) for _ in range(n))


def tanggal(rng):
    return f"{rng.randint(1, 28):02d}-{rng.randint(1, 12):02d}-{rng.randint(1975, 2004)}"


def tengah(g, lebar, y, teks, f, warna=(20, 20, 20)):
    x = (lebar - g.textlength(teks, font=f)) / 2
    g.text((x, y), teks, font=f, fill=warna)


def tanda_contoh(g, x, y, ukuran=20):
    g.text((x, y), "CONTOH - BUKAN DOKUMEN ASLI", font=font("tebal", ukuran), fill=(170, 40, 40))


# ---------------------------------------------------------------- dokumen ---

def buat_ktp(rng):
    w, h = 856, 540
    img = Image.new("RGB", (w, h), rng.choice([(200, 225, 245), (215, 235, 220), (238, 228, 205)]))
    g = ImageDraw.Draw(img)
    g.rectangle([0, 0, w - 1, h - 1], outline=(60, 60, 60), width=4)
    tengah(g, w, 22, "PROVINSI RIAU", font("tebal", 30))
    tengah(g, w, 62, "KABUPATEN PELALAWAN", font("tebal", 30))
    isi = [
        ("NIK", angka(rng, 16)),
        ("Nama", nama_acak(rng).upper()),
        ("Tempat/Tgl Lahir", f"PELALAWAN, {tanggal(rng)}"),
        ("Jenis Kelamin", rng.choice(["LAKI-LAKI", "PEREMPUAN"])),
        ("Alamat", f"{rng.choice(JALAN).upper()} NO {rng.randint(1, 99)}"),
        ("RT/RW", f"00{rng.randint(1, 9)}/00{rng.randint(1, 9)}"),
        ("Kel/Desa", "PELALAWAN"),
        ("Agama", rng.choice(AGAMA)),
        ("Pekerjaan", rng.choice(PEKERJAAN)),
    ]
    y = 118
    for kunci, nilai in isi:
        g.text((30, y), kunci, font=font("biasa", 23), fill=(25, 25, 25))
        g.text((250, y), ": " + nilai, font=font("tebal", 23), fill=(15, 15, 15))
        y += 38
    g.rectangle([650, 130, 820, 340], fill=(165, 165, 175), outline=(80, 80, 80), width=3)
    g.ellipse([695, 150, 775, 235], fill=(115, 115, 125))
    g.ellipse([670, 240, 800, 345], fill=(115, 115, 125))
    tanda_contoh(g, 30, 500, 22)
    return img


def buat_kk(rng):
    w, h = 1000, 700
    img = Image.new("RGB", (w, h), rng.choice([(250, 250, 245), (245, 248, 252), (252, 246, 235)]))
    g = ImageDraw.Draw(img)
    g.rectangle([8, 8, w - 9, h - 9], outline=(40, 40, 40), width=3)
    tengah(g, w, 25, "KARTU KELUARGA", font("tebal", 38))
    tengah(g, w, 75, "No. " + angka(rng, 16), font("biasa", 24))
    kiri = [
        ("Nama Kepala Keluarga", nama_acak(rng).upper()),
        ("Alamat", f"{rng.choice(JALAN)} No. {rng.randint(1, 99)}"),
        ("RT/RW", f"00{rng.randint(1, 9)}/00{rng.randint(1, 9)}"),
        ("Kelurahan", "Pelalawan"),
        ("Kecamatan", "Pelalawan"),
    ]
    y = 125
    for kunci, nilai in kiri:
        g.text((40, y), kunci, font=font("biasa", 22), fill=(25, 25, 25))
        g.text((330, y), ": " + nilai, font=font("tebal", 22), fill=(15, 15, 15))
        y += 34
    kolom = [("No", 60), ("Nama Lengkap", 300), ("NIK", 260), ("Jenis Kelamin", 150), ("Hubungan", 190)]
    x_awal, y_awal, tinggi = 25, 320, 52
    for baris in range(6):
        x = x_awal
        for indeks, (judul, lebar) in enumerate(kolom):
            g.rectangle([x, y_awal + baris * tinggi, x + lebar, y_awal + (baris + 1) * tinggi],
                        outline=(40, 40, 40), width=2, fill=(225, 225, 225) if baris == 0 else None)
            if baris == 0:
                teks = judul
            else:
                teks = [str(baris), nama_acak(rng), angka(rng, 16),
                        rng.choice(["LAKI-LAKI", "PEREMPUAN"]),
                        "KEPALA KELUARGA" if baris == 1 else rng.choice(["ISTRI", "ANAK"])][indeks]
            g.text((x + 8, y_awal + baris * tinggi + 12), teks, font=font("tebal" if baris == 0 else "biasa", 19),
                   fill=(15, 15, 15))
            x += lebar
    tanda_contoh(g, 25, 655, 22)
    return img


def buat_surat(rng):
    w, h = 700, 990
    img = Image.new("RGB", (w, h), (253, 253, 250))
    g = ImageDraw.Draw(img)
    tengah(g, w, 40, "PEMERINTAH KABUPATEN PELALAWAN", font("tebal", 26))
    tengah(g, w, 76, "KECAMATAN PELALAWAN", font("tebal", 26))
    tengah(g, w, 112, "KELURAHAN PELALAWAN", font("tebal", 30))
    g.line([40, 160, w - 40, 160], fill=(20, 20, 20), width=4)
    g.line([40, 168, w - 40, 168], fill=(20, 20, 20), width=1)
    tengah(g, w, 200, rng.choice(["SURAT KETERANGAN DOMISILI", "SURAT PENGANTAR", "SURAT KETERANGAN USAHA"]),
           font("tebal", 28))
    tengah(g, w, 242, f"Nomor: {rng.randint(100, 999)}/KEL-PLW/{rng.randint(1, 12):02d}/2026", font("biasa", 20))
    y = 300
    g.text((50, y), "Yang bertanda tangan di bawah ini menerangkan bahwa:", font=font("biasa", 21), fill=(20, 20, 20))
    y += 50
    for kunci, nilai in [("Nama", nama_acak(rng)), ("NIK", angka(rng, 16)),
                         ("Alamat", f"{rng.choice(JALAN)} No. {rng.randint(1, 99)}")]:
        g.text((70, y), kunci, font=font("biasa", 21), fill=(20, 20, 20))
        g.text((220, y), ": " + nilai, font=font("tebal", 21), fill=(10, 10, 10))
        y += 38
    y += 25
    for kalimat in rng.sample(KALIMAT, 6):
        g.text((50, y), kalimat, font=font("biasa", 21), fill=(20, 20, 20))
        y += 36
    g.text((50, y + 20), "Demikian surat ini dibuat agar dapat dipergunakan seperlunya.",
           font=font("biasa", 21), fill=(20, 20, 20))
    g.text((400, 745), f"Pelalawan, {tanggal(rng)}", font=font("biasa", 21), fill=(20, 20, 20))
    g.text((400, 780), "Lurah Pelalawan", font=font("biasa", 21), fill=(20, 20, 20))
    g.ellipse([430, 815, 540, 925], outline=(40, 60, 160), width=4)
    g.text((400, 935), "( NAMA CONTOH )", font=font("tebal", 20), fill=(20, 20, 20))
    tanda_contoh(g, 50, 955, 18)
    return img


def buat_dokumen(jenis, rng):
    img = {"ktp": buat_ktp, "kk": buat_kk, "surat": buat_surat}[jenis](rng)
    arr = np.array(img).astype(np.float32)
    arr += np.random.normal(0, 2.5, arr.shape)
    return np.clip(arr, 0, 255).astype(np.uint8)


# ----------------------------------------------------------------- adegan ---

def latar(rng):
    pola = rng.choice(["kayu", "abu", "putih", "gelap", "biru"])
    dasar = {"kayu": (150, 105, 70), "abu": (130, 130, 135), "putih": (225, 225, 220),
             "gelap": (45, 45, 50), "biru": (90, 110, 150)}[pola]
    bg = np.ones((S, S, 3), np.float32) * (np.array(dasar, np.float32) * rng.uniform(0.85, 1.15))
    derau = cv2.GaussianBlur(np.random.normal(0, 8, (S, S)).astype(np.float32), (0, 0), 1.2)
    bg += derau[..., None]
    if pola == "kayu":
        serat = np.sin(np.arange(S, dtype=np.float32)[None, :] * rng.uniform(0.15, 0.4)) * 7
        bg += serat[..., None]
    gradien = np.linspace(rng.uniform(0.9, 1.0), rng.uniform(1.0, 1.1), S, dtype=np.float32)[None, :, None]
    return np.clip(bg * gradien, 0, 255)


def buat_adegan(dok, rng):
    """Menempatkan dokumen di atas latar dengan rotasi/perspektif kecil. Mengembalikan (adegan, bbox)."""
    h, w = dok.shape[:2]
    skala = rng.uniform(0.66, 0.80) * S / max(w, h)
    doc = cv2.resize(dok, (int(w * skala), int(h * skala)), interpolation=cv2.INTER_AREA)
    dh, dw = doc.shape[:2]

    cx = S / 2 + rng.uniform(-0.04, 0.04) * S
    cy = S / 2 + rng.uniform(-0.04, 0.04) * S
    sudut = np.deg2rad(rng.uniform(-10, 10))
    sudut_dok = np.array([[-dw / 2, -dh / 2], [dw / 2, -dh / 2], [dw / 2, dh / 2], [-dw / 2, dh / 2]], np.float32)
    rot = np.array([[np.cos(sudut), -np.sin(sudut)], [np.sin(sudut), np.cos(sudut)]], np.float32)
    dst = sudut_dok @ rot.T + np.array([cx, cy], np.float32)
    dst += np.array([[rng.uniform(-1, 1) * 0.02 * S, rng.uniform(-1, 1) * 0.02 * S] for _ in range(4)], np.float32)

    src = np.float32([[0, 0], [dw, 0], [dw, dh], [0, dh]])
    M = cv2.getPerspectiveTransform(src, dst.astype(np.float32))
    warped = cv2.warpPerspective(doc, M, (S, S), flags=cv2.INTER_LINEAR,
                                 borderMode=cv2.BORDER_CONSTANT, borderValue=(0, 0, 0)).astype(np.float32)
    mask = cv2.warpPerspective(np.ones((dh, dw), np.float32), M, (S, S))
    mask = cv2.GaussianBlur(mask, (3, 3), 0)

    bg = latar(rng)
    bayangan = cv2.warpAffine(mask, np.float32([[1, 0, 6], [0, 1, 9]]), (S, S))
    bayangan = cv2.GaussianBlur(bayangan, (0, 0), 9)
    bg = bg * (1 - 0.35 * bayangan[..., None])

    adegan = bg * (1 - mask[..., None]) + warped * mask[..., None]
    x0, y0 = np.clip(dst.min(axis=0), 0, S)
    x1, y1 = np.clip(dst.max(axis=0), 0, S)
    return np.clip(adegan, 0, 255).astype(np.uint8), (int(x0), int(y0), int(x1), int(y1))


# ------------------------------------------------------------- degradasi ---

def kualitas_good(adegan, bbox, rng):
    img = adegan.astype(np.float32)
    kecerahan, kontras = rng.uniform(0.88, 1.12), rng.uniform(0.92, 1.10)
    img = (img * kecerahan - 128) * kontras + 128
    noise = rng.uniform(1.0, 5.0)
    img += np.random.normal(0, noise, img.shape)
    if rng.random() < 0.3:
        img = cv2.GaussianBlur(img, (0, 0), rng.uniform(0.3, 0.7))
    return np.clip(img, 0, 255).astype(np.uint8), {"kecerahan": round(kecerahan, 2), "noise": round(noise, 2)}


def kualitas_blurry(adegan, bbox, rng):
    img = adegan.astype(np.float32)
    if rng.random() < 0.6:
        sigma = rng.uniform(3.0, 8.0)
        img = cv2.GaussianBlur(img, (0, 0), sigma)
        param = {"jenis": "gaussian", "sigma": round(sigma, 2)}
    else:
        panjang = rng.randrange(15, 42, 2)
        sudut = rng.uniform(0, 180)
        kernel = np.zeros((panjang, panjang), np.float32)
        kernel[panjang // 2, :] = 1.0
        rot = cv2.getRotationMatrix2D(((panjang - 1) / 2, (panjang - 1) / 2), sudut, 1.0)
        kernel = cv2.warpAffine(kernel, rot, (panjang, panjang))
        kernel /= max(kernel.sum(), 1e-6)
        img = cv2.filter2D(img, -1, kernel)
        param = {"jenis": "gerak", "panjang": panjang, "sudut": round(sudut, 1)}
    img += np.random.normal(0, rng.uniform(1.0, 3.0), img.shape)
    return np.clip(img, 0, 255).astype(np.uint8), param


def kualitas_low_light(adegan, bbox, rng):
    img = adegan.astype(np.float32) / 255.0
    gamma, skala = rng.uniform(1.2, 2.2), rng.uniform(0.28, 0.60)
    img = (img ** gamma) * skala
    img += np.random.normal(0, rng.uniform(0.02, 0.045), img.shape)
    return np.clip(img * 255, 0, 255).astype(np.uint8), {"gamma": round(gamma, 2), "skala": round(skala, 2)}


def kualitas_glare(adegan, bbox, rng):
    img = adegan.astype(np.float32)
    x0, y0, x1, y1 = bbox
    lebar, tinggi = max(x1 - x0, 20), max(y1 - y0, 20)
    mask = np.zeros((S, S), np.float32)
    jumlah = rng.choice([1, 1, 2])
    for _ in range(jumlah):
        cx = int(rng.uniform(x0 + 0.15 * lebar, x1 - 0.15 * lebar))
        cy = int(rng.uniform(y0 + 0.15 * tinggi, y1 - 0.15 * tinggi))
        ax = max(int(rng.uniform(0.12, 0.30) * lebar), 4)
        ay = max(int(rng.uniform(0.10, 0.28) * tinggi), 4)
        cv2.ellipse(mask, (cx, cy), (ax, ay), rng.uniform(0, 180), 0, 360, 1.0, -1)
    mask = cv2.GaussianBlur(mask, (0, 0), rng.uniform(10, 25))
    kekuatan = rng.uniform(1.8, 3.0)
    mask = np.clip(mask * kekuatan, 0, 1)[..., None]
    img = img * rng.uniform(1.0, 1.1) * (1 - mask) + 255.0 * mask
    return np.clip(img, 0, 255).astype(np.uint8), {"bercak": jumlah, "kekuatan": round(kekuatan, 2)}


def kualitas_cropped(adegan, bbox, rng):
    x0, y0, x1, y1 = bbox
    lebar, tinggi = max(x1 - x0, 20), max(y1 - y0, 20)
    sisi = rng.choice(["kiri", "kanan", "atas", "bawah", "kiri-atas", "kanan-atas", "kiri-bawah", "kanan-bawah"])
    wx0, wy0, wx1, wy1 = 0, 0, S, S
    if "kiri" in sisi:
        wx0 = int(x0 + rng.uniform(0.12, 0.40) * lebar)
    if "kanan" in sisi:
        wx1 = int(x1 - rng.uniform(0.12, 0.40) * lebar)
    if "atas" in sisi:
        wy0 = int(y0 + rng.uniform(0.12, 0.40) * tinggi)
    if "bawah" in sisi:
        wy1 = int(y1 - rng.uniform(0.12, 0.40) * tinggi)
    wx0, wy0 = max(0, min(wx0, S - 150)), max(0, min(wy0, S - 150))
    wx1, wy1 = min(S, max(wx1, wx0 + 150)), min(S, max(wy1, wy0 + 150))
    img = adegan[wy0:wy1, wx0:wx1].astype(np.float32)
    img += np.random.normal(0, rng.uniform(1.0, 4.0), img.shape)
    return np.clip(img, 0, 255).astype(np.uint8), {"sisi": sisi}


DEGRADASI = {
    "good": kualitas_good,
    "blurry": kualitas_blurry,
    "cropped": kualitas_cropped,
    "low_light": kualitas_low_light,
    "glare": kualitas_glare,
}


def letterbox(img, ukuran=FINAL):
    h, w = img.shape[:2]
    s = ukuran / max(h, w)
    nh, nw = max(1, round(h * s)), max(1, round(w * s))
    kecil = cv2.resize(img, (nw, nh), interpolation=cv2.INTER_AREA)
    kanvas = np.full((ukuran, ukuran, 3), 128, np.uint8)
    y, x = (ukuran - nh) // 2, (ukuran - nw) // 2
    kanvas[y:y + nh, x:x + nw] = kecil
    return kanvas


def bingkai_dokumen(img, bbox, rng):
    """Memotong latar tetapi SELURUH dokumen tetap terlihat, dengan margin acak
    (termasuk dokumen yang nyaris memenuhi bingkai)."""
    x0, y0, x1, y1 = bbox
    lebar, tinggi = max(x1 - x0, 20), max(y1 - y0, 20)
    pilihan = [0.0, 0.01, 0.03, 0.06, 0.12, 0.25]
    wx0 = int(max(0, x0 - rng.choice(pilihan) * lebar))
    wx1 = int(min(S, x1 + rng.choice(pilihan) * lebar))
    wy0 = int(max(0, y0 - rng.choice(pilihan) * tinggi))
    wy1 = int(min(S, y1 + rng.choice(pilihan) * tinggi))
    return img[wy0:wy1, wx0:wx1]


def simpan(img_rgb, path, rng):
    final = letterbox(img_rgb)
    kualitas = rng.randint(70, 95)
    cv2.imwrite(str(path), cv2.cvtColor(final, cv2.COLOR_RGB2BGR), [cv2.IMWRITE_JPEG_QUALITY, kualitas])
    return final


def bagi_dokumen(rng):
    daftar = []
    for jenis, jumlah in JUMLAH_DOK.items():
        ids = [f"{jenis}{i:02d}" for i in range(1, jumlah + 1)]
        rng.shuffle(ids)
        n_val = n_uji = max(2, round(jumlah * 0.15))
        for i, doc_id in enumerate(ids):
            split = "test" if i < n_uji else ("val" if i < n_uji + n_val else "train")
            daftar.append((split, doc_id, jenis))
    return daftar


def lembar_contoh(contoh):
    baris = []
    for per_kelas in contoh:
        kolom = []
        for kelas in KELAS:
            im = cv2.cvtColor(per_kelas[kelas], cv2.COLOR_RGB2BGR).copy()
            cv2.rectangle(im, (0, 0), (FINAL, 20), (0, 0, 0), -1)
            cv2.putText(im, kelas, (4, 15), cv2.FONT_HERSHEY_SIMPLEX, 0.5, (255, 255, 255), 1)
            kolom.append(im)
        baris.append(cv2.hconcat(kolom))
    LAPORAN.mkdir(parents=True, exist_ok=True)
    cv2.imwrite(str(LAPORAN / "contoh_dataset.jpg"), cv2.vconcat(baris))


def main():
    rng = random.Random(SEED)
    np.random.seed(SEED)
    if OUT.exists():
        shutil.rmtree(OUT)

    manifest, contoh, hitung = [], [], {}
    for split, doc_id, jenis in bagi_dokumen(rng):
        dok = buat_dokumen(jenis, rng)
        for s in range(1, ADEGAN_PER_DOK + 1):
            adegan, bbox = buat_adegan(dok, rng)
            per_kelas = {}
            for kelas in KELAS:
                img, param = DEGRADASI[kelas](adegan, bbox, rng)
                if kelas != "cropped" and rng.random() < 0.8:
                    img = bingkai_dokumen(img, bbox, rng)
                folder = OUT / split / kelas
                folder.mkdir(parents=True, exist_ok=True)
                nama = f"{doc_id}_s{s}_{kelas}.jpg"
                per_kelas[kelas] = simpan(img, folder / nama, rng)
                manifest.append([split, doc_id, jenis, s, kelas, f"{split}/{kelas}/{nama}", json.dumps(param)])
                hitung[(split, kelas)] = hitung.get((split, kelas), 0) + 1
            if split == "train" and s == 1 and len(contoh) < 3:
                contoh.append(per_kelas)

    with open(OUT / "manifest.csv", "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f)
        w.writerow(["split", "dokumen_sumber", "jenis", "adegan", "kelas", "berkas", "parameter"])
        w.writerows(manifest)

    lembar_contoh(contoh)
    print("Dataset selesai:", OUT)
    for split in ("train", "val", "test"):
        print(f"  {split}: " + ", ".join(f"{k}={hitung.get((split, k), 0)}" for k in KELAS))
    print("Lembar contoh visual:", LAPORAN / "contoh_dataset.jpg")
if __name__ == "__main__":
    main()