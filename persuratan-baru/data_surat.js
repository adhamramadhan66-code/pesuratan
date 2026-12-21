(function () {
    'use strict';
    const { $, esc, api, toast } = App;
    const API = 'api/surat.php';
    const URL_AWAL = new URLSearchParams(location.search);
    const FILTER_TGL = { dari: 'dsDari', sampai: 'dsSampai' };
    let baris = [], total = 0, tunggu = 0, halaman = 1;
    const katDipilih = new Set((URL_AWAL.get('kategori') || '').split(',').filter(Boolean));
    const dipilih = new Set((URL_AWAL.get('jenis') || '').split(',').filter(Boolean));

    const perHal = () => parseInt($('dsPerHal').value, 10) || 10;
    const adaFilter = () => dipilih.size || katDipilih.size || $('dsQ').value.trim() || $('dsStatus').value || $('dsTahunDari').value || $('dsTahunSampai').value || Object.values(FILTER_TGL).some((id) => $(id).value);

    function gambar() {
        $('dsList').innerHTML = baris.length ? baris.map(App.kartuSuratDgnHapus).join('')
            : '<p class="galeri-kosong">' + (adaFilter() ? 'Tidak ada surat yang cocok dengan filter.' : 'Belum ada surat yang diupload.') + '</p>';
        const dari = total ? (halaman - 1) * perHal() + 1 : 0, sampai = (halaman - 1) * perHal() + baris.length;
        $('infoJumlah').innerHTML = total ? '<b>' + total + '</b> surat' : 'Belum ada surat';
        $('dsHalInfo').textContent = total ? 'Menampilkan ' + dari + ' sampai ' + sampai + ' dari ' + total + ' hasil' : '';
        nomorHalaman();
    }

    // Nomor halaman: 1 2 3 4 5 … terakhir, dengan panah sebelum/sesudah
    function nomorHalaman() {
        const jml = Math.max(1, Math.ceil(total / perHal()));
        $('dsHal').hidden = total <= perHal();
        const set = new Set([1, jml, halaman - 1, halaman, halaman + 1]);
        if (halaman <= 3) [2, 3, 4, 5].forEach((n) => set.add(n));
        if (halaman >= jml - 2) [jml - 1, jml - 2, jml - 3, jml - 4].forEach((n) => set.add(n));
        const urut = [...set].filter((n) => n >= 1 && n <= jml).sort((a, b) => a - b);
        let h = '<button type="button" data-h="' + (halaman - 1) + '" ' + (halaman <= 1 ? 'disabled' : '') + ' aria-label="Halaman sebelumnya">&lsaquo;</button>';
        urut.forEach((n, i) => {
            if (i && n - urut[i - 1] > 1) h += '<span class="titik">…</span>';
            h += '<button type="button" data-h="' + n + '"' + (n === halaman ? ' class="on" aria-current="page"' : '') + '>' + n + '</button>';
        });
        h += '<button type="button" data-h="' + (halaman + 1) + '" ' + (halaman >= jml ? 'disabled' : '') + ' aria-label="Halaman berikutnya">&rsaquo;</button>';
        $('dsNomor').innerHTML = h;
    }

    async function muat() {
        const my = ++tunggu;
        const p = new URLSearchParams({ aksi: 'daftar', limit: perHal(), offset: (halaman - 1) * perHal() });
        const q = $('dsQ').value.trim(); if (q) p.set('q', q);
        if (katDipilih.size) p.set('kategori', [...katDipilih].join(','));
        if (dipilih.size) p.set('jenis', [...dipilih].join(','));
        if ($('dsTahunDari').value) p.set('tahun_dari', $('dsTahunDari').value);
        if ($('dsTahunSampai').value) p.set('tahun_sampai', $('dsTahunSampai').value);
        if ($('dsUrut').value) p.set('urut', $('dsUrut').value);
        if ($('dsStatus').value) p.set('status', $('dsStatus').value);
        Object.entries(FILTER_TGL).forEach(([k, id]) => { const v = $(id).value.trim(); if (v) p.set(k, v); });
        try {
            const d = await api(API + '?' + p);
            if (my !== tunggu) return;
            const jml = Math.max(1, Math.ceil(d.total / perHal()));
            if (halaman > jml) { halaman = jml; return muat(); }
            baris = d.surat; total = d.total;
            gambar();
        } catch (e) {
            if (my !== tunggu) return;
            toast(e.message, true);
            $('dsList').innerHTML = '<p class="galeri-kosong">' + esc(e.message) + '</p>';
        }
    }
    const dariAwal = () => { halaman = 1; muat(); };

    $('dsCari').addEventListener('submit', (ev) => { ev.preventDefault(); dariAwal(); });
    let tm;
    $('dsQ').addEventListener('input', () => { clearTimeout(tm); tm = setTimeout(dariAwal, 300); });
    ['dsStatus', 'dsTahunDari', 'dsTahunSampai', 'dsUrut', 'dsPerHal', 'dsDari', 'dsSampai'].forEach((id) => $(id).addEventListener('change', dariAwal));
    $('dsReset').addEventListener('click', () => {
        dipilih.clear(); katDipilih.clear(); document.querySelectorAll('#dsJenis input, #dsKategori input').forEach((c) => { c.checked = false; });
        ['dsQ', 'dsStatus', 'dsTahunDari', 'dsTahunSampai', 'dsDari', 'dsSampai'].forEach((id) => { $(id).value = ''; });
        dariAwal();
    });
    $('dsJenis').addEventListener('change', (e) => {
        const c = e.target.closest('input[type="checkbox"]'); if (!c) return;
        if (c.checked) dipilih.add(c.value); else dipilih.delete(c.value);
        dariAwal();
    });
    $('dsKategori').addEventListener('change', (e) => {
        const c = e.target.closest('input[type="checkbox"]'); if (!c) return;
        if (c.checked) katDipilih.add(c.value); else katDipilih.delete(c.value);
        dariAwal();
    });
    $('dsNomor').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-h]'); if (!b || b.disabled) return;
        halaman = parseInt(b.dataset.h, 10); muat();
        window.scrollTo({ top: 0 }); document.querySelector('.main-content').scrollTo({ top: 0, behavior: 'smooth' });
    });
    $('dsSaringTombol').addEventListener('click', () => $('dsFilter').classList.toggle('buka'));

    // Tamu hanya melihat dan mengunduh; Ganti dan Hapus hanya untuk admin
    App.pasangKartuSurat($('dsList'), { hanyaBuka: !App.admin, cari: (id) => baris.find((x) => String(x.id) === id), selesai: muat });

    (async function mulai() {
        if (URL_AWAL.get('q')) $('dsQ').value = URL_AWAL.get('q');
        if (URL_AWAL.get('tahun')) { $('dsTahunDari').dataset.awal = URL_AWAL.get('tahun'); $('dsTahunSampai').dataset.awal = URL_AWAL.get('tahun'); }
        try {
            const o = await api(API + '?aksi=opsi');
            $('dsKategori').innerHTML = o.kategori.map((j) => '<label class="ds-opsi"><input type="checkbox" value="' + esc(j.kode) + '"' + (katDipilih.has(j.kode) ? ' checked' : '') + '><span>' + esc(j.nama) + '</span><em>' + j.n + '</em></label>').join('');
            const jenis = o.jenis.slice();
            if (o.tanpa_jenis) jenis.push({ kode: '-', nama: 'Tanpa jenis', n: o.tanpa_jenis });
            $('dsJenis').innerHTML = jenis.map((j) => '<label class="ds-opsi"><input type="checkbox" value="' + esc(j.kode) + '"' + (dipilih.has(j.kode) ? ' checked' : '') + '><span>' + esc(j.nama) + '</span><em>' + j.n + '</em></label>').join('');
            const th = o.tahun.map((t) => '<option value="' + t + '">' + t + '</option>').join('');
            $('dsTahunDari').insertAdjacentHTML('beforeend', th); $('dsTahunSampai').insertAdjacentHTML('beforeend', th);
            if ($('dsTahunDari').dataset.awal) { $('dsTahunDari').value = $('dsTahunDari').dataset.awal; $('dsTahunSampai').value = $('dsTahunSampai').dataset.awal; }
        } catch (e) { /* galat ditampilkan oleh muat() */ }
        muat();
    })();
})();
