const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const form = document.querySelector('[data-form-pengajuan]');
const tombolKirim = form?.querySelector('[data-kirim]');
let sedangUnggah = 0;

const format = (byte) => (byte < 1048576
    ? `${Math.max(1, Math.round(byte / 1024))} KB`
    : `${(byte / 1048576).toFixed(1)} MB`);

function tampil(el, kelas, teks) {
    el.className = `small mt-2 ${kelas}`;
    el.textContent = teks; // textContent (bukan innerHTML): nama berkas berasal dari pengguna
}

function perbaruiTombol() {
    if (tombolKirim) {
        tombolKirim.disabled = sedangUnggah > 0;
    }
}

document.querySelectorAll('[data-unggah]').forEach((blok) => {
    const input = blok.querySelector('input[type="file"]');
    const token = blok.querySelector('input[type="hidden"]');
    const status = blok.querySelector('[data-status]');

    input.addEventListener('change', async () => {
        const file = input.files[0];
        token.value = '';

        if (!file) {
            tampil(status, '', '');
            return;
        }

        const data = new FormData();
        data.append('persyaratan_id', blok.dataset.persyaratan);
        data.append('berkas', file);

        sedangUnggah++;
        perbaruiTombol();
        tampil(status, 'text-secondary', 'Mengunggah…');

        try {
            const res = await fetch(blok.dataset.url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                body: data,
            });
            const hasil = await res.json().catch(() => ({}));

            if (!res.ok) {
                const pesan = hasil.errors
                    ? Object.values(hasil.errors)[0][0]
                    : (hasil.message || (res.status === 429
                        ? 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.'
                        : 'Unggahan gagal. Silakan coba lagi.'));
                input.value = '';
                tampil(status, 'text-danger', pesan);
                return;
            }

            token.value = hasil.token;
            const info = `✓ ${hasil.nama_asli} (${format(hasil.ukuran)}) berhasil diunggah.`;
            const a = hasil.analisis;

            if (!a || a.layak) {
                tampil(status, 'text-success', a ? `${info} ${a.pesan}` : info);
            } else {
                // Rekomendasi saja: pemohon boleh mengganti berkas atau tetap mengirim.
                tampil(status, 'text-warning-emphasis', `${info} ⚠ ${a.pesan}`);
            }
        } catch {
            input.value = '';
            tampil(status, 'text-danger', 'Koneksi bermasalah. Silakan coba lagi.');
        } finally {
            sedangUnggah--;
            perbaruiTombol();
        }
    });
});

form?.addEventListener('submit', () => {
    if (tombolKirim) {
        tombolKirim.disabled = true;
        tombolKirim.textContent = 'Mengirim…';
    }
});