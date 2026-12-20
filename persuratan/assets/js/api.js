// js/api.js : helper fetch bersama untuk semua halaman

const API_SK = 'api/surat_keluar.php';

/** Fetch + parse JSON. Melempar Error berisi pesan dari server jika gagal. */
async function apiFetch(url, options = {}) {
  let res;
  try {
    res = await fetch(url, { credentials: 'same-origin', ...options });
  } catch {
    throw new Error('Tidak dapat terhubung ke server.');
  }

  let data = null;
  try { data = await res.json(); } catch { /* respons bukan JSON */ }

  if (!res.ok || !data || data.ok === false) {
    throw new Error((data && data.pesan) || `Permintaan gagal (${res.status}).`);
  }
  return data;
}

function postJson(url, payload) {
  return apiFetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
}

/** Dipakai di halaman pimpinan: tombol "ACC" pada draft berstatus menunggu_acc. */
async function accSurat(id) {
  if (!confirm('ACC surat ini? Surat akan masuk antrean penomoran.')) return null;
  try {
    const hasil = await postJson(`${API_SK}?action=acc`, { id });
    alert(hasil.pesan);
    return hasil;
  } catch (err) {
    alert(err.message);
    return null;
  }
}

/** Mencegah XSS saat menyisipkan teks dari database ke innerHTML. */
function esc(teks) {
  const el = document.createElement('div');
  el.textContent = teks ?? '';
  return el.innerHTML;
}

function formatTanggal(ymd) {
  if (!ymd) return '-';
  const d = new Date(ymd.slice(0, 10) + 'T00:00:00');
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
}
