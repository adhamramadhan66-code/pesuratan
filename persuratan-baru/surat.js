(function () {
    'use strict';
    const { $, esc, tglIndo, api, toast, driveId } = App;
    const API = 'api/surat.php';
    const kode = (new URLSearchParams(location.search).get('k') || '').replace(/[^a-f0-9]/gi, '');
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
            return { unduh: pdf, buka: 'api/pdf.php?k=' + r.kode, pratinjau: dasar + '/preview' };
        }
        return { unduh: 'https://drive.google.com/uc?export=download&id=' + fid, buka: 'api/pdf.php?k=' + r.kode, pratinjau: 'https://drive.google.com/file/d/' + fid + '/preview' };
    }

    const baris = (k, v) => '<tr><th scope="row">' + k + '</th><td>' + v + '</td></tr>';

    function tampil() {
        const judul = r.judul || r.perihal || 'Surat';
        const berlaku = +r.status_berlaku !== 0;
        const t = r.link_drive ? tautan(r.link_drive) : { unduh: +r.ada_file ? App.unduhUrl(r) : '', buka: +r.ada_file ? 'api/arsip.php?aksi=file&k=' + r.kode : '', pratinjau: +r.ada_file ? 'api/arsip.php?aksi=file&k=' + r.kode : '' };
        document.title = judul + ' | Jaringan Dokumentasi TSU';
        $('dtJudul').textContent = judul;
        $('dtMateri').textContent = judul.toUpperCase();
        $('dtKrumJenis').textContent = r.jenis_nama || r.kategori_nama || 'Surat';
        $('dtSub').textContent = (r.jenis_nama || 'Surat') + ' · ' + tglIndo(r.tanggal_surat);
        const b = $('dtBadge'); b.className = 'sr-st dt-badge ' + (berlaku ? 'berlaku' : 'tidak'); b.textContent = berlaku ? 'Masih berlaku' : 'Tidak berlaku';
        $('dtStatusTeks').textContent = berlaku ? 'Masih berlaku' : 'Tidak berlaku';
        const cat = $('dtCatatan'); cat.textContent = r.catatan_status || ''; cat.hidden = !r.catatan_status;
        if ($('dtCatatanIn') && document.activeElement !== $('dtCatatanIn')) $('dtCatatanIn').value = r.catatan_status || '';
        if ($('dtToggle')) $('dtToggle').textContent = berlaku ? 'Tandai tidak berlaku' : 'Tandai masih berlaku';

        if (!fileSiap) {   // tombol file & pratinjau cukup disiapkan sekali (tampil() dipanggil lagi setelah status/keterangan diubah)
            fileSiap = true;
            ['dtUnduh'].forEach((i) => { $(i).href = t.unduh || '#'; if (!t.unduh) $(i).setAttribute('aria-disabled', 'true'); });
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
        $('dtUbah').href = 'upload_surat.html?ubah=' + r.kode;
        $('dtHero').hidden = false; $('dtIsi').hidden = false; $('dtPesan').hidden = true;
        if (App.admin) { ['dtAdmin', 'dtUbah', 'dtHapus'].forEach((i) => { if ($(i)) $(i).hidden = false; }); }
        if (window.lucide) lucide.createIcons();
    }

    // Surat terkait = rekomendasi otomatis: surat lain dengan kategori (atau jenis) yang sama
    async function terkait() {
        try {
            const p = new URLSearchParams({ aksi: 'daftar', limit: 6 });
            if (r.kategori) p.set('kategori', r.kategori);
            else if (r.jenis_kode && r.jenis_kode !== '-') p.set('jenis', r.jenis_kode);
            else { $('dtTerkait').innerHTML = '<p class="muted">Belum ada surat terkait.</p>'; return; }
            const d = await api(API + '?' + p);
            const lain = d.surat.filter((x) => x.id !== r.id).slice(0, 5);
            $('dtTerkait').innerHTML = lain.length ? lain.map((x) =>
                '<a class="dt-rek" href="surat.html?k=' + x.kode + '"><span class="dt-rek-meta">' + esc(x.jenis_nama || x.kategori_nama || 'Surat') + ' &middot; ' + esc(tglIndo(x.tanggal_surat)) + '</span>' +
                '<span class="dt-rek-judul">' + esc(x.judul) + '</span></a>').join('')
                : '<p class="muted">Belum ada surat terkait.</p>';
        } catch (e) { /* abaikan */ }
    }

    if ($('dtCatatanSimpan')) $('dtCatatanSimpan').addEventListener('click', async () => {
        try { const c = $('dtCatatanIn').value.trim(); await api(API, { aksi: 'status', id: r.id, catatan: c }); r.catatan_status = c; tampil(); toast('Alasan disimpan'); }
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
        if (!kode) { $('dtPesan').textContent = 'Surat tidak ditemukan.'; return; }
        try { r = (await api(API + '?aksi=detail&k=' + kode)).surat; tampil(); terkait(); }
        catch (e) { $('dtPesan').textContent = e.message; }
    })();
})();
