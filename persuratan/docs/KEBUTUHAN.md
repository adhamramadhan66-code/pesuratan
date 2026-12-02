# Kebutuhan Tambahan e-Office Persuratan TSU

Hasil wawancara, dirapikan, beserta usulan tambahan. Status: ✅ sudah dikerjakan di web.

## A. Dari hasil wawancara

| # | Kebutuhan | Penerapan | Status |
|---|-----------|-----------|--------|
| 1 | **Disposisi berisi rekam jejak** — surat sudah sampai di mana dan ke mana | Tombol **Rekam jejak** di tiap kotak Disposisi: timeline (nomor diambil → unggah → disalurkan → ACC → masuk Surat Masuk → diarsipkan) dan "Posisi sekarang". Disimpan di tabel `jejak_surat`. | ✅ |
| 2 | **Surat Masuk punya inbox unit** | Kolom `unit_tujuan`. Diisi di form Disposisi ("Inbox unit tujuan") atau form Surat Masuk. Akun staf yang terikat unit hanya melihat surat unitnya; akun utama bisa memfilter semua unit. | ✅ |
| 3 | **Disposisi hanya terlihat beberapa unit** | Menu Disposisi hanya muncul untuk akun yang diberi izin "Disposisi" oleh akun utama (Kelola Akun). Server menolak (403) akun tanpa izin. | ✅ |
| 4 | **Surat Keluar → Tambah surat (popup)** | Popup: judul permohonan, link surat (Google Drive), dropdown "Dikirim ke" (Surat Keluar / Surat Masuk) + unit tujuan. Permohonan masuk antrean di Penomoran. | ✅ |
| 5 | **Penomoran terpisah, hanya 5 akun** | Menu Penomoran hanya untuk akun yang diberi izin Penomoran. Kelola Akun menampilkan jumlah akun Penomoran (target maksimal 5) — tidak dikunci keras agar bisa disesuaikan. | ✅ |

## B. Peran akun

- **Akun utama (boss)**: akses semua menu, mengelola akun lain (tambah/ubah/nonaktifkan/hapus), mengatur izin menu dan unit tiap akun.
- **Staf**: hanya menu yang diizinkan; boleh terikat ke satu unit (membatasi inbox Surat Masuk).
- Akun awal: `admin@tsu.ac.id` / `tsu12345` — **segera ganti sandi**.

## C. Alur permohonan surat keluar

1. Unit membuka **Surat Keluar → + Tambah surat**, mengisi judul, link Drive, tujuan.
2. Akun Penomoran melihat antrean "Permohonan menunggu nomor" → **Proses** → form terisi → simpan & ambil nomor.
3. Link Drive otomatis terpasang di surat; selanjutnya ACC → Pengarsipan seperti biasa.

## D. Usulan tambahan (belum dikerjakan)

- Notifikasi/badge jumlah surat baru di inbox unit.
- Batas 5 akun Penomoran yang bisa dikunci keras bila diinginkan.
- Log aktivitas akun (siapa login/ubah akun) untuk akun utama.
- Tenggat tindak lanjut disposisi dan pengingat surat yang menggantung.
- Ekspor rekam jejak ke PDF untuk lampiran berita acara.
