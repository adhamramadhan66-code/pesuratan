(function () {
    'use strict';
    const { $, api, toast } = App;
    const API = 'api/surat.php';
    const el = { judul: $('f_judul'), jenis: $('f_jenis'), tanggal: $('f_tanggal'), link: $('f_link') };
    const hariIni = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
    el.tanggal.max = hariIni(); el.tanggal.value = hariIni();
    let editId = null, idBaru = 0;

    const bersihkanGalat = () => document.querySelectorAll('.bad').forEach((e) => e.classList.remove('bad'));

    function keModeTambah() {
        editId = null;
        $('editBanner').classList.remove('show');
        $('btnBatal').style.display = 'none';
        $('btnSimpanTeks').textContent = 'Unggah surat';
        $('formTitle').textContent = 'Unggah surat baru';
        el.judul.value = ''; el.jenis.value = ''; el.tanggal.value = hariIni(); el.link.value = '';
        bersihkanGalat();
    }

    function keModeUbah(r) {
        editId = r.id;
        $('editBanner').classList.add('show');
        $('editBannerNo').textContent = r.judul || '';
        $('btnBatal').style.display = '';
        $('btnSimpanTeks').textContent = 'Unggah perubahan';
        $('formTitle').textContent = 'Ubah surat';
        el.judul.value = r.judul || r.perihal || ''; el.jenis.value = r.kategori ? 'k:' + r.kategori : (r.jenis_kode && r.jenis_kode !== '-' ? 'j:' + r.jenis_kode : ''); el.tanggal.value = r.tanggal_surat || hariIni(); el.link.value = r.link_drive || '';
        bersihkanGalat();
        $('formPanel').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    $('suratForm').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        bersihkanGalat();
        if (!el.judul.value.trim()) { el.judul.classList.add('bad'); el.judul.focus(); toast('Isi judul surat terlebih dahulu.', true); return; }
        if (!el.jenis.value) { el.jenis.classList.add('bad'); el.jenis.focus(); toast('Pilih jenis dokumen terlebih dahulu.', true); return; }
        if (!el.tanggal.value) { el.tanggal.classList.add('bad'); el.tanggal.focus(); toast('Isi tanggal surat.', true); return; }
        if (el.tanggal.value > hariIni()) { el.tanggal.classList.add('bad'); el.tanggal.focus(); toast('Tanggal tidak boleh melewati hari ini.', true); return; }
        const link = el.link.value.trim();
        if (!link) { el.link.classList.add('bad'); el.link.focus(); toast('Link Google Drive wajib diisi.', true); return; }
        if (!/^https:\/\/(drive|docs)\.google\.com\//i.test(link)) {
            el.link.classList.add('bad'); el.link.focus();
            toast('Link harus berupa tautan Google Drive (https://drive.google.com/...).', true); return;
        }
        const btn = $('btnSimpan'); btn.disabled = true;
        try {
            const d = await api(API, { aksi: editId ? 'ubah' : 'tambah', id: editId, judul: el.judul.value, jenis: el.jenis.value.startsWith('j:') ? el.jenis.value.slice(2) : '', kategori: el.jenis.value.startsWith('k:') ? el.jenis.value.slice(2) : '', tanggal: el.tanggal.value, link_drive: link });
            const judul = el.judul.value.trim();
            if (editId) { sukses(judul, true); return; }
            idBaru = d.id;
            sukses(judul, false);
            keModeTambah();
        } catch (e) { toast(e.message, true); }
        finally { btn.disabled = false; }
    });

    // Animasi "berhasil diunggah": lingkaran + centang tergambar, kartu membesar halus
    function sukses(judul, ubah) {
        $('suksesJudul').textContent = ubah ? 'Perubahan berhasil diunggah' : 'Surat berhasil diunggah';
        $('suksesSub').textContent = ubah ? 'Data surat sudah diperbarui di Data Surat.' : 'Surat sudah tersimpan di Data Surat.';
        $('suksesNomor').textContent = judul;
        $('suksesTutup').hidden = ubah; $('btnBatalNomor').hidden = ubah;
        const l = $('suksesLapis'); l.hidden = false;
        l.classList.remove('jalan'); void l.offsetWidth; l.classList.add('jalan');
        (ubah ? $('suksesData') : $('suksesTutup')).focus();
    }
    const tutupSukses = () => { $('suksesLapis').hidden = true; };
    $('suksesTutup').addEventListener('click', tutupSukses);
    $('suksesLapis').addEventListener('click', (e) => { if (e.target === $('suksesLapis') && !editId) tutupSukses(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !$('suksesLapis').hidden && !editId) tutupSukses(); });
    $('btnBatal').addEventListener('click', () => { if (editId) window.location.href = 'data_surat.html'; else keModeTambah(); });
    $('btnReset').addEventListener('click', () => keModeTambah());

    $('btnBatalNomor').addEventListener('click', async () => {
        if (!idBaru || !confirm('Batalkan unggahan "' + $('suksesNomor').textContent + '"? Surat ini akan dihapus.')) return;
        const btn = $('btnBatalNomor'); btn.disabled = true;
        try {
            await api(API, { aksi: 'hapus', id: idBaru });
            toast('Unggahan dibatalkan');
            idBaru = 0; tutupSukses();
        } catch (e) { toast(e.message, true); }
        finally { btn.disabled = false; }
    });

    // Daftar jenis surat: sama persis dengan halaman lain (api/surat.php?aksi=opsi)
    async function isiJenis() {
        try {
            const o = await api(API + '?aksi=opsi');
            const pilih = (v, x) => '<option value="' + v + App.esc(x.kode) + '">' + App.esc(x.nama) + '</option>';
            el.jenis.insertAdjacentHTML('beforeend',
                '<optgroup label="Produk hukum">' + o.kategori.map((x) => pilih('k:', x)).join('') + '</optgroup>' +
                '<optgroup label="Surat">' + o.jenis.map((x) => pilih('j:', x)).join('') + '</optgroup>');
        } catch (e) { toast(e.message, true); }
    }

    // Pilihan jenis dan kategori dimuat dulu, baru form ubah diisi (agar pilihan terpilih benar)
    isiJenis().then(async () => {
        const idUbah = (new URLSearchParams(location.search).get('ubah') || '').replace(/[^a-f0-9]/gi, '');
        if (idUbah) {
            try { keModeUbah((await api(API + '?aksi=detail&k=' + idUbah)).surat); }
            catch (e) { toast(e.message, true); }
        }
    });
})();
