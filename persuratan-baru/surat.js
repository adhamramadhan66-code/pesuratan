(function () {
    'use strict';
    const { $, esc, tglIndo, api, toast, driveId } = App;
    const API = 'api/surat.php';
    const id = parseInt(new URLSearchParams(location.search).get('id'), 10) || 0;
    let r = null;
    let fileSiap = false;

    // Alamat unduh PDF & pratinjau dari link Google Drive / Docs
    function tautan(link) {   // buka = lewat api/pdf.php supaya tampil langsung sebagai PDF, tidak diunduh
        const fid = driveId(link);
        if (!fid) return { unduh: link, pratinjau: '' };
        const m = String(link).match(/docs\.google\.com\/(document|spreadsheets|presentation)\//);
        if (m) {
            const dasar = 'https://docs.google.com/' + m[1] + '/d/' + fid;
            const pdf = dasar + (m[1] === 'presentation' ? '/export/pdf' : '/export?format=pdf');
            return { unduh: pdf, buka: 'api/pdf.php?id=' + r.id, pratinjau: dasar + '/preview' };
        }
        return { unduh: 'https://drive.google.com/uc?export=download&id=' + fid, buka: 'api/pdf.php?id=' + r.id, pratinjau: 'https://drive.google.com/file/d/' + fid + '/preview' };
    }

    const baris = (k, v) => '<tr><th scope="row">' + k + '</th><td>' + v + '</td></tr>';

    function tampil() {
        const judul = r.judul || r.perihal || 'Surat';
        const berlaku = +r.status_berlaku !== 0;
        const t = r.link_drive ? tautan(r.link_drive) : { unduh: +r.ada_file ? App.unduhUrl(r) : '', buka: +r.ada_file ? 'api/arsip.php?aksi=file&id=' + r.id : '', pratinjau: +r.ada_file ? 'api/arsip.php?aksi=file&id=' + r.id : '' };
        document.title = judul + ' | Jaringan Dokumentasi TSU';
        $('dtJudul').textContent = judul;
        $('dtMateri').textContent = judul.toUpperCase();
        $('dtKrumJenis').textContent = r.jenis_nama || r.kategori_nama || 'Surat';
        $('dtSub').textContent = (r.jenis_nama || 'Surat') + ' · ' + tglIndo(r.tanggal_surat);
        const b = $('dtBadge'); b.className = 'sr-st dt-badge ' + (berlaku ? 'berlaku' : 'tidak'); b.textContent = berlaku ? 'Masih berlaku' : 'Tidak berlaku';
        $('dtStatusTeks').textContent = berlaku ? 'Surat ini masih berlaku. Belum ada pencabutan atau penggantian yang dicatat admin.' : 'Surat ini sudah dinyatakan tidak berlaku oleh admin. Gunakan hanya sebagai arsip.';
        const cat = $('dtCatatan'); cat.textContent = r.catatan_status || ''; cat.hidden = !r.catatan_status;
        if ($('dtCatatanIn') && document.activeElement !== $('dtCatatanIn')) $('dtCatatanIn').value = r.catatan_status || '';
        if ($('dtToggle')) $('dtToggle').textContent = berlaku ? 'Tandai tidak berlaku' : 'Tandai masih berlaku';

        if (!fileSiap) {   // tombol file & pratinjau cukup disiapkan sekali (tampil() dipanggil lagi setelah status/keterangan diubah)
            fileSiap = true;
            ['dtUnduh', 'dtUnduh2'].forEach((i) => { $(i).href = t.unduh || '#'; if (!t.unduh) $(i).setAttribute('aria-disabled', 'true'); });
            ['dtBuka', 'dtBuka2'].forEach((i) => { if (t.buka) $(i).href = t.buka; else $(i).hidden = true; });
            if (t.pratinjau) $('dtFrame').src = /^api\/pdf\.php/.test(t.buka || '') ? t.buka + '&embed=1' : t.pratinjau; else $('dtFrame').parentNode.innerHTML = '<p class="galeri-kosong">Belum ada file untuk surat ini.</p>';
        }

        $('dtMeta').innerHTML =
            (r.jenis_nama ? baris('Jenis surat', esc(r.jenis_nama)) : '') + (r.kategori_nama ? baris('Kategori', esc(r.kategori_nama)) : '') + (r.jenis_nama ? baris('Kode jenis', esc(r.jenis_kode)) : '') +
            baris('Judul', esc(judul)) + baris('Tahun', esc(r.tahun)) + baris('Tanggal surat', esc(tglIndo(r.tanggal_surat))) +
            baris('Status', berlaku ? 'Masih berlaku' : 'Tidak berlaku') +
            baris('Sumber', r.link_drive ? '<a href="' + esc(r.link_drive) + '" target="_blank" rel="noopener">Google Drive</a>' : 'Arsip lokal') +
            baris('Bahasa', 'Indonesia');
        $('dtInput').textContent = 'Tanggal surat ' + tglIndo(r.tanggal_surat);
        $('dtUbah').href = 'upload_surat.html?ubah=' + r.id;
        $('dtHero').hidden = false; $('dtIsi').hidden = false; $('dtPesan').hidden = true;
        if (App.admin) { ['dtAdmin', 'dtTerkaitAdmin', 'dtUbah', 'dtHapus'].forEach((i) => { if ($(i)) $(i).hidden = false; }); }
        if (window.lucide) lucide.createIcons();
    }

    // Surat terkait: diisi admin (hubungan dua arah, label menyesuaikan)
    let pilih = null;   // surat yang dipilih admin dari hasil pencarian
    async function terkait() {
        try {
            const d = await api(API + '?aksi=terkait&id=' + id);
            if ($('dtHub') && !$('dtHub').options.length) $('dtHub').innerHTML = Object.entries(d.hubungan).map(([k, v]) => '<option value="' + k + '">' + esc(v) + '</option>').join('');
            $('dtTerkait').innerHTML = d.terkait.length ? d.terkait.map((x) =>
                '<div class="dt-rel"><a class="sr" href="surat.html?id=' + x.id + '"><span class="sr-meta">' + esc(x.label) + '</span>' +
                '<span class="sr-judul">' + esc(x.judul) + '</span>' + App.labelStatus(x) + '</a>' +
                (App.admin ? '<button type="button" class="dt-hapus-rel" data-rel="' + x.rel_id + '" title="Lepas hubungan" aria-label="Lepas hubungan">&times;</button>' : '') + '</div>').join('')
                : '<p class="muted">Belum ada surat terkait.</p>';
        } catch (e) { /* abaikan */ }
    }
    if ($('dtTerkait')) $('dtTerkait').addEventListener('click', async (e) => {
        const b = e.target.closest('[data-rel]'); if (!b) return;
        if (!confirm('Lepas hubungan dengan surat ini?')) return;
        try { await api(API, { aksi: 'terkait_hapus', rel_id: +b.dataset.rel }); terkait(); toast('Hubungan dilepas'); } catch (er) { toast(er.message, true); }
    });
    let tunda = null;
    if ($('dtCari')) $('dtCari').addEventListener('input', () => {
        clearTimeout(tunda); pilih = null; $('dtTambah').disabled = true;
        const q = $('dtCari').value.trim(); const h = $('dtHasil');
        if (q.length < 2) { h.hidden = true; return; }
        tunda = setTimeout(async () => {
            try {
                const d = await api(API + '?' + new URLSearchParams({ aksi: 'daftar', q, limit: 6 }));
                const lain = d.surat.filter((x) => x.id !== r.id);
                h.innerHTML = lain.length ? lain.map((x) => '<button type="button" data-pilih="' + x.id + '" data-judul="' + esc(x.judul) + '">' + esc(x.judul) + ' <small>' + esc(x.jenis_nama || x.kategori_nama || '') + '</small></button>').join('') : '<p class="muted">Tidak ada surat yang cocok.</p>';
                h.hidden = false;
            } catch (er) { /* abaikan */ }
        }, 250);
    });
    if ($('dtHasil')) $('dtHasil').addEventListener('click', (e) => {
        const b = e.target.closest('[data-pilih]'); if (!b) return;
        pilih = +b.dataset.pilih; $('dtCari').value = b.dataset.judul; $('dtHasil').hidden = true; $('dtTambah').disabled = false;
    });
    if ($('dtTambah')) $('dtTambah').addEventListener('click', async () => {
        if (!pilih) return;
        try { await api(API, { aksi: 'terkait_tambah', id: r.id, terkait_id: pilih, hubungan: $('dtHub').value }); pilih = null; $('dtCari').value = ''; $('dtTambah').disabled = true; terkait(); toast('Surat terkait ditambahkan'); }
        catch (er) { toast(er.message, true); }
    });
    if ($('dtCatatanSimpan')) $('dtCatatanSimpan').addEventListener('click', async () => {
        try { const c = $('dtCatatanIn').value.trim(); await api(API, { aksi: 'status', id: r.id, catatan: c }); r.catatan_status = c; tampil(); toast('Keterangan status disimpan'); }
        catch (er) { toast(er.message, true); }
    });

    if ($('dtToggle')) $('dtToggle').addEventListener('click', async () => {
        const baru = +r.status_berlaku === 0;   // yang tidak berlaku -> berlaku, dan sebaliknya
        try { await api(API, { aksi: 'status', id: r.id, berlaku: baru }); r.status_berlaku = baru ? 1 : 0; tampil(); toast(baru ? 'Surat ditandai masih berlaku' : 'Surat ditandai tidak berlaku'); }
        catch (e) { toast(e.message, true); }
    });
    if ($('dtHapus')) $('dtHapus').addEventListener('click', async () => {
        if (!confirm('Hapus surat "' + (r.judul || '') + '"? File di Google Drive tidak ikut terhapus.')) return;
        try { await api(API, { aksi: 'hapus', id: r.id }); location.href = 'data_surat.html'; }
        catch (e) { toast(e.message, true); }
    });

    (async function mulai() {
        if (!id) { $('dtPesan').textContent = 'Surat tidak ditemukan.'; return; }
        try { r = (await api(API + '?aksi=detail&id=' + id)).surat; tampil(); terkait(); }
        catch (e) { $('dtPesan').textContent = e.message; }
    })();
})();
