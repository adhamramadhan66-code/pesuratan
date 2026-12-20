(function () {
    'use strict';
    const { $, esc, tglIndo, api, toast, driveId } = App;
    const API = 'api/berita.php', BATAS = 24;
    const sesi = window.AkunDemo ? window.AkunDemo.sesi() : null;
    const admin = !!sesi && sesi.role === 'admin';   // hanya admin yang boleh menghapus berita
    let baris = [], total = 0, tunggu = 0, tmCari;

    const IKON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/><path d="M18 14h-8"/><path d="M15 18h-5"/><path d="M10 6h8v4h-8V6Z"/></svg>';
    const ringkas = (t, n) => { t = String(t || '').replace(/\s+/g, ' ').trim(); return t.length > n ? t.slice(0, n).trimEnd() + '…' : t; };
    const gambarUrl = (r) => { const id = r.link_gambar && driveId(r.link_gambar); return id ? 'https://drive.google.com/thumbnail?id=' + encodeURIComponent(id) + '&sz=w1000' : ''; };
    const thumb = (r) => { const u = gambarUrl(r); return u ? '<img src="' + esc(u) + '" alt="" loading="lazy" referrerpolicy="no-referrer">' : '<span class="bt-ikon">' + IKON + '</span>'; };

    // Bila gambar sampul gagal dimuat (mis. akses Drive belum dibuka), ganti dengan ikon berita
    document.addEventListener('error', (e) => {
        const im = e.target;
        if (!im || im.tagName !== 'IMG' || !im.closest || !im.closest('.bt-gambar, .bt-d-gambar')) return;
        const s = document.createElement('span'); s.className = 'bt-ikon'; s.innerHTML = IKON; im.replaceWith(s);
    }, true);

    const kartu = (r) => '<article class="bt-card" tabindex="0" role="button" data-id="' + esc(r.id) + '" aria-label="' + esc('Baca berita ' + r.judul) + '">' +
        '<div class="bt-gambar">' + thumb(r) + '</div>' +
        '<div class="bt-isi"><time>' + esc(tglIndo(r.tanggal)) + '</time><h3>' + esc(r.judul) + '</h3><p>' + esc(ringkas(r.isi, 160)) + '</p></div></article>';

    function gambar() {
        const q = $('btCari').value.trim();
        $('btList').innerHTML = baris.length ? baris.map(kartu).join('')
            : '<p class="bt-kosong">' + (q ? 'Tidak ada berita yang cocok dengan “' + esc(q) + '”.' : 'Belum ada berita.') + '</p>';
        $('btInfo').textContent = total ? 'Menampilkan ' + baris.length + ' dari ' + total + ' berita' : 'Belum ada berita';
        $('btLagi').hidden = baris.length >= total;
    }

    async function muat(tambah) {
        const my = ++tunggu;
        const p = new URLSearchParams({ aksi: 'daftar', limit: BATAS, offset: tambah ? baris.length : 0 });
        const q = $('btCari').value.trim(); if (q) p.set('q', q);
        try {
            const d = await api(API + '?' + p);
            if (my !== tunggu) return;
            baris = tambah ? baris.concat(d.berita) : d.berita; total = d.total;
            gambar();
        } catch (e) {
            if (my !== tunggu) return;
            toast(e.message, true);
            $('btList').innerHTML = '<p class="bt-kosong">' + esc(e.message) + '</p>';
            $('btInfo').textContent = 'Gagal memuat';
        }
    }

    // Klik kartu -> dialog baca berita (admin: ada tombol Hapus)
    function buka(r) {
        const d = document.createElement('dialog');
        d.className = 'modal bt-dialog';
        d.innerHTML = (gambarUrl(r) ? '<div class="bt-d-gambar">' + thumb(r) + '</div>' : '') +
            '<div class="modal-head"><time>' + esc(tglIndo(r.tanggal)) + '</time><h3>' + esc(r.judul) + '</h3></div>' +
            '<div class="modal-body"><div class="bt-teks">' + esc(r.isi) + '</div></div>' +
            '<div class="modal-foot">' + (admin ? '<button type="button" class="btn bt-hapus" data-x="hapus">Hapus berita</button>' : '') +
            '<button type="button" class="btn primary" data-x="tutup">Tutup</button></div>';
        document.body.appendChild(d);
        d.addEventListener('close', () => d.remove());
        d.addEventListener('click', async (e) => {
            if (e.target === d) { d.close(); return; }
            const x = e.target.closest('button[data-x]'); if (!x) return;
            if (x.dataset.x === 'tutup') { d.close(); return; }
            if (!confirm('Hapus berita "' + r.judul + '"? Berita ini akan dihapus permanen.')) return;
            x.disabled = true;
            try { await api(API, { aksi: 'hapus', id: r.id }); d.close(); toast('Berita dihapus'); muat(false); }
            catch (err) { toast(err.message, true); x.disabled = false; }
        });
        d.showModal();
    }
    const cari = (el) => baris.find((x) => String(x.id) === el.dataset.id);
    $('btList').addEventListener('click', (e) => { const k = e.target.closest('.bt-card'); if (k) { const r = cari(k); if (r) buka(r); } });
    $('btList').addEventListener('keydown', (e) => {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('bt-card')) { e.preventDefault(); const r = cari(e.target); if (r) buka(r); }
    });

    $('btCari').addEventListener('input', () => { clearTimeout(tmCari); tmCari = setTimeout(() => muat(false), 300); });
    $('btLagi').addEventListener('click', () => muat(true));
    muat(false);
})();
