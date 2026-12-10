PERSURATAN TSU - VERSI BARU
===========================
Navigasi di bar atas (seperti situs JDIH UNS): logo + nama di kiri, menu berikon di tengah
(menu aktif = kapsul biru muda), tombol Masuk / foto profil dan tombol tema di kanan.
Di HP menu jadi tombol hamburger.

- Dashboard    : video, tabel Surat terbaru, lalu grafik surat (Hari / Bulan / Tahun).
- Upload Surat : form hanya berisi Judul surat dan Link Google Drive (keduanya wajib).
                 Tanggal upload tercatat otomatis (hari ini).
- Data Surat   : semua surat yang sudah diupload. Satu-satunya kategori/filter adalah
                 tanggal upload (dari - sampai). Surat bisa dibuka, diganti link-nya, atau dihapus.

Surat Masuk dan Surat Keluar sudah tidak ada. Alurnya sekarang: Upload Surat -> otomatis
masuk ke Data Surat -> tampil di Dashboard.

Login        : tidak ada halaman login di awal. Dashboard langsung terbuka. Begitu pengunjung
               menekan tombol, tautan, atau isian apa pun (kecuali tombol tema dan menu hamburger), muncul popup login berlatar putih. Setelah login, halaman dimuat ulang
               atau langsung membuka tautan yang tadi ditekan. Pengaturan dan Keluar ada di
               popup foto profil (pojok kanan atas).
Akun demo    : admin@tsu.ac.id / tsu12345
Menjalankan  : Laragon (Start All), lalu buka http://localhost/<folder repo>/persuratan-baru/
               atau jalankan jalankan.bat. Database "persuratan" dibuat otomatis. Database
               lama dari versi sebelumnya otomatis ditambah kolom "judul" (data tidak hilang).

Dashboard (pembaruan):
- Kotak pencarian di paling atas (di atas video). Saat diketik, dashboard berubah menjadi daftar surat yang cocok
  (cari di semua tanggal); hapus teks / tombol x / tekan Esc untuk kembali.
- Surat terbaru tanpa filter. Kotak Jenis surat sudah dihapus.
- Grafik: Hari (tanggal 1..akhir bulan, pilih bulan), Bulan (Januari-Desember tahun ini), Tahun (5 atau 10 tahun sampai sekarang).

--- Struktur halaman (mengikuti contoh JDIH UNS) ---
Beranda (dashboard.html)  : hero + cari, klasifikasi jenis surat, surat terbaru, grafik, footer.
Data Surat (data_surat.html): filter kiri (jenis, tahun, tanggal upload), urutan, nomor halaman. Klik kartu -> Buka / Unduh (admin: Ganti link, Hapus).
Jelajah (jelajah.html)    : tab Per jenis dan Per tahun; klik baris -> Data Surat yang sudah tersaring.
Upload Surat              : judul + jenis surat + link Google Drive.
Aktor: hanya admin (admin@tsu.ac.id). Tamu boleh melihat dan mengunduh semua halaman; hanya Upload Surat (serta ganti/hapus) yang meminta login.
Daftar jenis surat: satu sumber, api/master.php -> tabel jenis_surat -> api/surat.php?aksi=opsi (dipakai semua halaman).

--- Daftar teks, status, dan halaman detail ---
- Daftar surat (Beranda, hasil cari, Data Surat) berupa baris teks: jenis + tanggal upload, judul, dan status
  "Masih berlaku" / "Tidak berlaku". Klik judul -> halaman detail (surat.html?id=...).
- Halaman detail (seperti JDIH): ringkasan + tombol Unduh PDF / Buka di Drive / Salin tautan, Materi pokok, Metadata,
  Pratinjau dokumen (dari Google Drive), Status surat, dan Surat terkait.
- Status berlaku hanya bisa diubah admin (tombol di kartu "Status surat"); Data Surat bisa disaring menurut status.
- Catatan: pembatasan admin saat ini di sisi tampilan (prototipe); API belum memeriksa sesi di server.
