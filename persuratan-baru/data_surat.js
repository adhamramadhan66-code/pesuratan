(function () {
    'use strict';
    const { $, esc, api, toast } = App;
    const API = 'api/surat.php';
    const BATAS = 50;
    // Satu-satunya kategori: tanggal upload (rentang dari - sampai)
    const FILTER = { dari: 'dsDari', sampai: 'dsSampai' };
    let baris = [], total = 0, tunggu = 0;

    function gambar() {
        const ada = Object.values(FILTER).some((id) => $(id).value);
        $('dsList').innerHTML = baris.length ? baris.map(App.kartuSuratDgnHapus).join('')
            : '<p class="galeri-kosong">' + (ada ? 'Tidak ada surat yang diupload pada rentang tanggal ini.' : 'Belum ada surat yang diupload.') + '</p>';
        $('infoJumlah').textContent = total ? 'Menampilkan ' + baris.length + ' dari ' + total + ' surat' : 'Belum ada surat';
        $('dsLagi').hidden = baris.length >= total;
    }

    async function muat(tambah) {
        const my = ++tunggu;
        const p = new URLSearchParams({ aksi: 'daftar', limit: BATAS, offset: tambah ? baris.length : 0 });
        Object.entries(FILTER).forEach(([k, id]) => { const v = $(id).value.trim(); if (v) p.set(k, v); });
        try {
            const d = await api(API + '?' + p);
            if (my !== tunggu) return;
            baris = tambah ? baris.concat(d.surat) : d.surat;
            total = d.total;
            gambar();
        } catch (e) {
            if (my !== tunggu) return;
            toast(e.message, true);
            $('dsList').innerHTML = '<p class="galeri-kosong">' + esc(e.message) + '</p>';
        }
    }

    Object.values(FILTER).forEach((id) => $(id).addEventListener('change', () => muat(false)));
    $('dsReset').addEventListener('click', () => { Object.values(FILTER).forEach((id) => { $(id).value = ''; }); muat(false); });
    $('dsLagi').addEventListener('click', () => muat(true));

    App.pasangKartuSurat($('dsList'), { cari: (id) => baris.find((x) => String(x.id) === id), selesai: () => muat(false) });
    muat(false);
})();
