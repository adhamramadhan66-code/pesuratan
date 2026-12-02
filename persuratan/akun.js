(function () {
    'use strict';
    const { $, esc, api, toast } = App;
    const API = 'api/akun.php';
    const NAMA_MENU = { dashboard: 'Dashboard', penomoran: 'Penomoran', disposisi: 'Disposisi', surat_masuk: 'Surat Masuk', surat_keluar: 'Surat Keluar', pengarsipan: 'Pengarsipan' };
    let data = { akun: [], unit: [], menu: [] }, edit = null;

    async function muat() {
        try { data = await api(API + '?aksi=daftar'); render(); }
        catch (e) { $('daftarAkun').innerHTML = '<p class="galeri-kosong">' + esc(e.message) + '</p>'; }
    }

    function render() {
        $('hitungNomor').textContent = data.akun.filter((a) => a.aktif && a.izin.includes('penomoran')).length;
        $('a_unit').innerHTML = '<option value="">- Tanpa unit -</option>' + data.unit.map((u) => '<option value="' + esc(u.kode) + '">' + esc(u.nama) + ' (' + esc(u.kode) + ')</option>').join('');
        $('a_izin').innerHTML = data.menu.map((m) => '<label class="cek"><input type="checkbox" value="' + m + '"> ' + esc(NAMA_MENU[m] || m) + '</label>').join('');
        $('daftarAkun').innerHTML = data.akun.map((a) => {
            const menu = a.peran === 'utama' ? 'Semua menu + kelola akun' : (a.izin.map((m) => NAMA_MENU[m] || m).join(', ') || 'Belum ada menu');
            return '<div class="akun-baris' + (a.aktif ? '' : ' nonaktif') + '">' +
                '<div class="akun-info"><b>' + esc(a.nama) + '</b> <span class="badge ' + (a.peran === 'utama' ? 'ok' : '') + '">' + (a.peran === 'utama' ? 'Utama' : 'Staf') + '</span>' + (a.aktif ? '' : ' <span class="badge warn">Nonaktif</span>') +
                '<div class="muted">' + esc(a.email) + (a.unit_nama ? ' · ' + esc(a.unit_nama) : '') + '</div><div class="muted">' + esc(menu) + '</div></div>' +
                '<div class="akun-aksi"><button class="btn sm" data-ubah="' + a.id + '">Ubah</button>' +
                (a.id === (App.user && App.user.id) ? '' : '<button class="btn sm merah-garis" data-hapus="' + a.id + '">Hapus</button>') + '</div></div>';
        }).join('') || '<p class="galeri-kosong">Belum ada akun.</p>';
    }

    function bukaForm(a) {
        edit = a || null;
        $('aJudul').textContent = a ? 'Ubah akun' : 'Tambah akun';
        $('a_nama').value = a ? a.nama : ''; $('a_email').value = a ? a.email : ''; $('a_sandi').value = '';
        $('a_sandiOpt').textContent = a ? '(kosongkan bila tidak diganti)' : '*';
        $('a_unit').value = a && a.unit_kode ? a.unit_kode : '';
        document.querySelectorAll('input[name=a_peran]').forEach((r) => { r.checked = r.value === (a ? a.peran : 'staf'); });
        $('a_aktif').checked = a ? !!a.aktif : true;
        document.querySelectorAll('#a_izin input').forEach((c) => { c.checked = !!a && a.izin.includes(c.value); });
        aturIzin();
        $('dlgAkun').showModal();
    }
    function aturIzin() {
        const utama = document.querySelector('input[name=a_peran]:checked').value === 'utama';
        $('a_izinBox').style.display = utama ? 'none' : '';
    }
    document.querySelectorAll('input[name=a_peran]').forEach((r) => r.addEventListener('change', aturIzin));
    $('btnTambah').addEventListener('click', () => bukaForm(null));
    $('aBatal').addEventListener('click', () => $('dlgAkun').close());
    $('dlgAkun').addEventListener('click', (e) => { if (e.target === $('dlgAkun')) $('dlgAkun').close(); });

    $('akunForm').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const btn = $('aSimpan'); btn.disabled = true;
        try {
            await api(API, {
                aksi: 'simpan', id: edit ? edit.id : 0, nama: $('a_nama').value, email: $('a_email').value, sandi: $('a_sandi').value,
                peran: document.querySelector('input[name=a_peran]:checked').value, unit_kode: $('a_unit').value,
                izin: [...document.querySelectorAll('#a_izin input:checked')].map((c) => c.value), aktif: $('a_aktif').checked ? 1 : 0,
            });
            $('dlgAkun').close(); toast('Akun disimpan'); muat();
        } catch (e) { toast(e.message, true); }
        finally { btn.disabled = false; }
    });

    $('daftarAkun').addEventListener('click', async (ev) => {
        const b = ev.target.closest('button'); if (!b) return;
        if (b.dataset.ubah) { bukaForm(data.akun.find((x) => x.id === +b.dataset.ubah)); return; }
        if (b.dataset.hapus) {
            const a = data.akun.find((x) => x.id === +b.dataset.hapus); if (!a) return;
            if (!confirm('Hapus akun ' + a.nama + '? Akun tidak bisa masuk lagi.')) return;
            try { await api(API, { aksi: 'hapus', id: a.id }); toast('Akun dihapus'); muat(); } catch (e) { toast(e.message, true); }
        }
    });
    muat();
})();
