// js/penomoran.js : logika halaman penomoran.html (butuh js/api.js)

const els = {
  tbody:        document.getElementById('antrean-body'),
  jumlah:       document.getElementById('jumlah-antrean'),
  pesan:        document.getElementById('pesan-halaman'),

  dlgPreview:   document.getElementById('dlg-preview'),
  frame:        document.getElementById('preview-frame'),
  previewJudul: document.getElementById('preview-judul'),
  btnDariPreview: document.getElementById('btn-nomor-dari-preview'),

  dlgNomor:     document.getElementById('dlg-nomor'),
  formNomor:    document.getElementById('form-nomor'),
  nomorRingkas: document.getElementById('nomor-ringkas'),
  nomorOtomatis: document.getElementById('nomor-otomatis'),
  nomorManual:  document.getElementById('nomor-manual'),
  grupOtomatis: document.getElementById('grup-otomatis'),
  grupManual:   document.getElementById('grup-manual'),
  errNomor:     document.getElementById('err-nomor'),
  btnSimpan:    document.getElementById('btn-simpan'),
};

let antrean = [];        // data surat berstatus menunggu_nomor
let suratAktif = null;   // surat yang sedang dipreview / diberi nomor

/* ---------- Antrean ---------- */

async function muatAntrean() {
  els.tbody.innerHTML = '<tr><td colspan="6" class="kosong">Memuat antrean…</td></tr>';
  try {
    const { data } = await apiFetch(`${API_SK}?action=list&status=menunggu_nomor`);
    antrean = data;
    renderAntrean();
  } catch (err) {
    els.tbody.innerHTML = `<tr><td colspan="6" class="kosong galat">${esc(err.message)}</td></tr>`;
  }
}

function renderAntrean() {
  els.jumlah.textContent = antrean.length;

  if (antrean.length === 0) {
    els.tbody.innerHTML =
      '<tr><td colspan="6" class="kosong">Tidak ada surat yang menunggu nomor. Surat yang sudah di-ACC pimpinan akan muncul di sini.</td></tr>';
    return;
  }

  els.tbody.innerHTML = antrean.map((s, i) => `
    <tr>
      <td>${i + 1}</td>
      <td>${esc(s.perihal)}</td>
      <td>${esc(s.tujuan)}</td>
      <td>${formatTanggal(s.tanggal_surat)}</td>
      <td>${esc(s.pembuat)}</td>
      <td class="aksi">
        <button type="button" class="btn btn-sekunder" data-aksi="preview" data-id="${s.id}">Preview draft</button>
        <button type="button" class="btn btn-utama" data-aksi="nomor" data-id="${s.id}">Beri Nomor &amp; Terbitkan</button>
      </td>
    </tr>`).join('');
}

els.tbody.addEventListener('click', (e) => {
  const tombol = e.target.closest('button[data-aksi]');
  if (!tombol) return;

  suratAktif = antrean.find((s) => s.id === Number(tombol.dataset.id)) || null;
  if (!suratAktif) return;

  if (tombol.dataset.aksi === 'preview') bukaPreview();
  if (tombol.dataset.aksi === 'nomor') bukaFormNomor();
});

/* ---------- Modal Preview Draft ---------- */

function bukaPreview() {
  els.previewJudul.textContent = suratAktif.perihal;
  els.frame.src = `${API_SK}?action=preview&id=${suratAktif.id}`;
  els.dlgPreview.showModal();
}

els.dlgPreview.addEventListener('close', () => {
  els.frame.src = 'about:blank';   // hentikan pemuatan PDF
});

els.btnDariPreview.addEventListener('click', () => {
  els.dlgPreview.close();
  bukaFormNomor();
});

/* ---------- Modal Form Penomoran ---------- */

function modeTerpilih() {
  return els.formNomor.elements['mode'].value; // 'otomatis' | 'manual'
}

async function bukaFormNomor() {
  els.formNomor.reset();
  els.errNomor.textContent = '';
  els.nomorOtomatis.value = 'Mengambil nomor…';
  els.nomorRingkas.textContent = `${suratAktif.perihal} — ${suratAktif.tujuan}`;
  aturTampilanMode();
  els.dlgNomor.showModal();
  await ambilNomorOtomatis();
}

function aturTampilanMode() {
  const manual = modeTerpilih() === 'manual';
  els.grupOtomatis.hidden = manual;
  els.grupManual.hidden = !manual;
  els.nomorManual.required = manual;
  if (manual) els.nomorManual.focus();
}

async function ambilNomorOtomatis() {
  try {
    const hasil = await apiFetch(`${API_SK}?action=generate_nomor`);
    els.nomorOtomatis.value = hasil.nomor;   // contoh: 001/TU/XI/2026
  } catch (err) {
    els.nomorOtomatis.value = '';
    els.errNomor.textContent = err.message;
  }
}

els.formNomor.addEventListener('change', (e) => {
  if (e.target.name === 'mode') aturTampilanMode();
});

els.formNomor.addEventListener('submit', async (e) => {
  e.preventDefault();
  els.errNomor.textContent = '';

  const mode = modeTerpilih();
  const payload = { id: suratAktif.id, mode };

  if (mode === 'manual') {
    payload.nomor_manual = els.nomorManual.value.trim();
    if (!payload.nomor_manual) {
      els.errNomor.textContent = 'Isi nomor manual terlebih dahulu.';
      return;
    }
  }

  const nomorTampil = mode === 'manual' ? payload.nomor_manual : els.nomorOtomatis.value;
  if (!confirm(`Terbitkan surat dengan nomor ${nomorTampil}?\nNomor tidak dapat diubah setelah terbit.`)) return;

  els.btnSimpan.disabled = true;
  els.btnSimpan.textContent = 'Menyimpan…';
  try {
    const hasil = await postJson(`${API_SK}?action=terbitkan`, payload);
    els.dlgNomor.close();
    tampilPesan(`Surat terbit dengan nomor ${hasil.nomor_surat}. Surat kini tampil di menu Surat Keluar.`);
    await muatAntrean();
  } catch (err) {
    // Nomor otomatis bisa berubah jika admin lain menerbitkan lebih dulu
    els.errNomor.textContent = err.message;
    if (mode === 'otomatis') await ambilNomorOtomatis();
  } finally {
    els.btnSimpan.disabled = false;
    els.btnSimpan.textContent = 'Simpan & Terbitkan';
  }
});

document.querySelectorAll('[data-tutup]').forEach((b) =>
  b.addEventListener('click', () => b.closest('dialog').close())
);

/* ---------- Pesan sukses ---------- */

function tampilPesan(teks) {
  els.pesan.textContent = teks;
  els.pesan.hidden = false;
  clearTimeout(tampilPesan.t);
  tampilPesan.t = setTimeout(() => (els.pesan.hidden = true), 6000);
}

muatAntrean();
