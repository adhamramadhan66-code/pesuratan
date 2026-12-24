<?php
/**
 * API Data Surat.
 *   GET  api/surat.php?aksi=opsi                      -> daftar jenis surat (+jumlah), unit, dan tahun (+jumlah)
 *   GET  api/surat.php?aksi=preview&tanggal=Y-m-d     -> nomor urut berikutnya pada bulan itu
 *   GET  api/surat.php?aksi=daftar&q=&jenis=&unit=&tujuan=&tahun=&bulan=&urut=&limit=&offset=   (halaman Data Surat)
 *   GET  api/surat.php?aksi=detail&id=                -> satu surat (untuk form ubah)
 *   GET  api/surat.php?aksi=terbaru&dari=&sampai=&...  (kotak "Surat terbaru" di dashboard)
 *   (filter daftar: status=berlaku|tidak, kategori=kode,kode)
 *   GET  api/surat.php?aksi=statistik&dari=Y-m-d&sampai=Y-m-d
 *   POST api/surat.php {aksi: tambah | ubah | status | hapus, ...}
 *
 * Surat yang disimpan lewat Upload Surat langsung tercatat di Data Surat.
 */
require __DIR__ . '/db.php';

/** Kategori produk hukum (opsional) untuk filter "Saring hasil"; terpisah dari jenis surat sistem lama. */
const KATEGORI = [
    'keputusan-rektor'   => 'Keputusan Rektor',
    'peraturan-rektor'   => 'Peraturan Rektor',
    'keputusan-yayasan'  => 'Keputusan Yayasan',
    'peraturan-yayasan'  => 'Peraturan Yayasan',
    'keputusan-senat'    => 'Keputusan Senat',
    'peraturan-senat'    => 'Peraturan Senat',
    'undang-undang'      => 'Undang-undang',
    'peraturan'          => 'Peraturan',
    'sop'                => 'SOP',
];

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function keluar($data, int $kode = 200): void
{
    http_response_code($kode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function teks($v, int $maks = 255): string
{
    $v = trim(preg_replace('/\s+/u', ' ', (string) $v));
    return function_exists('mb_substr') ? mb_substr($v, 0, $maks) : substr($v, 0, $maks);
}

function tanggal_valid($v): ?string
{
    $d = DateTime::createFromFormat('Y-m-d', (string) $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : null;
}

function nomor_berikutnya(PDO $pdo, int $tahun, int $bulan): int
{
    $s = $pdo->prepare('SELECT COALESCE(MAX(nomor_urut), 0) FROM surat WHERE tahun = ? AND bulan = ?');
    $s->execute([$tahun, $bulan]);
    return (int) $s->fetchColumn() + 1;
}

function format_nomor(int $urut, string $tujuan, string $jenis, string $unit, int $bulan, int $tahun): string
{
    return sprintf('%03d.%s/%s/%s/%s/%d', $urut, $tujuan, $jenis, $unit, bulan_romawi($bulan), $tahun);
}

/** Validasi isian form Upload Surat; mengembalikan [data, pesan_error]. */
function baca_form(PDO $pdo, array $in): array
{
    // Upload Surat memakai Judul + Jenis surat + Link Google Drive. Kolom lain (wajib di database) diisi nilai bawaan.
    $d = ['judul' => teks($in['judul'] ?? '')];
    if ($d['judul'] === '') return [null, 'Judul surat wajib diisi.'];
    // Pilih salah satu: Jenis surat ATAU Kategori (boleh keduanya, tetapi minimal satu).
    $d['jenis'] = teks($in['jenis'] ?? '', 10);
    $d['kategori'] = teks($in['kategori'] ?? '', 30);
    if ($d['kategori'] !== '' && !isset(KATEGORI[$d['kategori']])) return [null, 'Kategori tidak dikenal.'];
    if ($d['jenis'] === '' && $d['kategori'] === '') return [null, 'Pilih jenis surat atau kategori.'];
    if ($d['jenis'] === '') $d['jenis'] = '-';   // hanya berkategori: tanpa jenis
    else {
        $ada = $pdo->prepare('SELECT COUNT(*) FROM jenis_surat WHERE kode = ?');
        $ada->execute([$d['jenis']]);
        if (!$ada->fetchColumn()) return [null, 'Jenis surat tidak dikenal.'];
    }
    if ($d['kategori'] === '' && $d['jenis'] === 'PR') $d['kategori'] = 'peraturan-rektor';   // jenis Peraturan rektor otomatis berkategori sama
    // Tanggal surat (opsional; bawaan hari ini). Tidak boleh di masa depan.
    $tgl = trim((string) ($in['tanggal'] ?? ''));
    if ($tgl === '') $tgl = date('Y-m-d');
    elseif (tanggal_valid($tgl) === null) return [null, 'Tanggal tidak valid.'];
    elseif ($tgl > date('Y-m-d')) return [null, 'Tanggal tidak boleh melewati hari ini.'];
    $d['tanggal'] = $tgl;
    $link = link_drive_bersih($in['link_drive'] ?? '');
    if ($link === null) return [null, 'Link harus berupa tautan Google Drive (https://drive.google.com/...).'];
    if ($link === '') return [null, 'Link Google Drive wajib diisi.'];
    $d['link_drive'] = $link;
    return [$d, null];
}

function tambah_kat(array $rows): array
{
    foreach ($rows as &$r) $r['kategori_nama'] = KATEGORI[$r['kategori']] ?? '';
    return $rows;
}

const KOLOM_LIST = 'id, kode, nomor_surat, judul, tanggal_surat, perihal, kode_tujuan, jenis_kode, unit_kode, tahun, bulan, nomor_urut, file_nama, link_drive, status_berlaku, catatan_status, kategori,
                    (file_arsip <> \'\' OR link_drive <> \'\') AS ada_file,
                    (SELECT j.nama FROM jenis_surat j WHERE j.kode = surat.jenis_kode) AS jenis_nama,
                    (SELECT u.nama FROM unit u WHERE u.kode = surat.unit_kode) AS unit_nama';

/** Jenis hubungan antarsurat: kode => [label dari sisi surat ini, label dari sisi surat yang dihubungkan] */
const HUBUNGAN = [
    'terkait'  => ['Terkait', 'Terkait'],
    'mencabut' => ['Mencabut', 'Dicabut oleh'],
    'mengubah' => ['Mengubah', 'Diubah oleh'],
    'dasar'    => ['Dasar hukum', 'Menjadi dasar bagi'],
];

/** Syarat pencarian bersama: kata kunci (judul) dan rentang tanggal surat (dari / sampai). */
function syarat_cari(array $g): array
{
    $w = []; $p = [];
    if (($q = teks($g['q'] ?? '', 80)) !== '') { $w[] = '(judul LIKE ? OR link_drive LIKE ?)'; array_push($p, "%$q%", "%$q%"); }
    $jenis = array_values(array_filter(array_map(fn($k) => teks($k, 10), explode(',', (string) ($g['jenis'] ?? '')))));
    if ($jenis) { $w[] = 'jenis_kode IN (' . implode(',', array_fill(0, count($jenis), '?')) . ')'; array_push($p, ...$jenis); }
    $kat = array_values(array_filter(array_map(fn($k) => teks($k, 30), explode(',', (string) ($g['kategori'] ?? '')))));
    if ($kat) { $w[] = 'kategori IN (' . implode(',', array_fill(0, count($kat), '?')) . ')'; array_push($p, ...$kat); }
    if (($g['status'] ?? '') === 'berlaku') $w[] = 'status_berlaku = 1';
    if (($g['status'] ?? '') === 'tidak') $w[] = 'status_berlaku = 0';
    if ((int) ($g['tahun_dari'] ?? 0) > 0)   { $w[] = 'tahun >= ?'; $p[] = (int) $g['tahun_dari']; }
    if ((int) ($g['tahun_sampai'] ?? 0) > 0) { $w[] = 'tahun <= ?'; $p[] = (int) $g['tahun_sampai']; }
    if (($v = tanggal_valid($g['dari'] ?? '')) !== null && $v !== '')   { $w[] = 'tanggal_surat >= ?'; $p[] = $v; }
    if (($v = tanggal_valid($g['sampai'] ?? '')) !== null && $v !== '') { $w[] = 'tanggal_surat <= ?'; $p[] = $v; }
    return [$w, $p];
}

try {
    $pdo = db();
    $metode = $_SERVER['REQUEST_METHOD'];

    if ($metode === 'GET') {
        switch ($_GET['aksi'] ?? 'daftar') {
            case 'opsi':
                $tahun = array_map('intval', $pdo->query('SELECT DISTINCT tahun FROM surat ORDER BY tahun DESC')->fetchAll(PDO::FETCH_COLUMN));
                if (!in_array((int) date('Y'), $tahun, true)) array_unshift($tahun, (int) date('Y'));
                // 'Peraturan rektor' (PR) dikeluarkan dari daftar jenis: sekarang berada di kelompok Produk hukum (kategori).
                // Satu-satunya daftar jenis surat untuk semua halaman (Upload, filter Data Surat, Beranda, Jelajah); n = jumlah surat.
                $jenis = $pdo->query('SELECT j.kode, j.nama, COUNT(s.id) AS n FROM jenis_surat j LEFT JOIN surat s ON s.jenis_kode = j.kode WHERE j.kode <> \'PR\' GROUP BY j.kode, j.nama ORDER BY j.nama')->fetchAll();
                foreach ($jenis as &$j) $j['n'] = (int) $j['n'];
                unset($j);
                $tanpa = (int) $pdo->query("SELECT COUNT(*) FROM surat WHERE jenis_kode NOT IN (SELECT kode FROM jenis_surat)")->fetchColumn();
                $tahunN = $pdo->query('SELECT tahun, COUNT(*) AS n FROM surat GROUP BY tahun ORDER BY tahun DESC')->fetchAll();
                foreach ($tahunN as &$t) { $t['tahun'] = (int) $t['tahun']; $t['n'] = (int) $t['n']; }
                unset($t);
                $katN = $pdo->query("SELECT kategori, COUNT(*) FROM surat WHERE kategori <> '' GROUP BY kategori")->fetchAll(PDO::FETCH_KEY_PAIR);
                $kategori = [];
                foreach (KATEGORI as $kd => $nm) $kategori[] = ['kode' => $kd, 'nama' => $nm, 'n' => (int) ($katN[$kd] ?? 0)];
                keluar([
                    'kategori' => $kategori, 'jenis' => $jenis, 'tanpa_jenis' => $tanpa, 'tahun_n' => $tahunN,
                    'total' => (int) $pdo->query('SELECT COUNT(*) FROM surat')->fetchColumn(),
                    'unit'  => $pdo->query('SELECT kode, nama FROM unit ORDER BY urutan')->fetchAll(),
                    'tahun' => $tahun,
                ]);

            case 'preview':
                $tgl = tanggal_valid($_GET['tanggal'] ?? '') ?? date('Y-m-d');
                [$th, $bl] = [(int) substr($tgl, 0, 4), (int) substr($tgl, 5, 2)];
                keluar(['nomor_urut' => nomor_berikutnya($pdo, $th, $bl), 'bulan' => $bl, 'tahun' => $th,
                        'romawi' => bulan_romawi($bl)]);

            case 'detail':
                $s = $pdo->prepare('SELECT ' . KOLOM_LIST . ' FROM surat WHERE kode = ? AND kode <> \'\'');
                $s->execute([(string) ($_GET['k'] ?? '')]);   // hanya lewat kode acak, bukan nomor urut
                $r = $s->fetch();
                if (!$r) keluar(['error' => 'Surat tidak ditemukan.'], 404);
                $r['kategori_nama'] = KATEGORI[$r['kategori']] ?? '';
                keluar(['surat' => $r]);

            case 'terkait':   // surat yang dihubungkan admin, dari dua arah (label disesuaikan)
                $id = (int) ($_GET['id'] ?? 0);
                $out = [];
                foreach ([['surat_id', 'terkait_id', 0], ['terkait_id', 'surat_id', 1]] as [$kiri, $kanan, $arah]) {
                    $q = $pdo->prepare("SELECT t.id AS rel_id, t.hubungan, s.id, s.kode, s.judul, s.tanggal_surat, s.status_berlaku, s.kategori,
                            (SELECT j.nama FROM jenis_surat j WHERE j.kode = s.jenis_kode) AS jenis_nama
                        FROM surat_terkait t JOIN surat s ON s.id = t.$kanan WHERE t.$kiri = ? ORDER BY t.id");
                    $q->execute([$id]);
                    foreach ($q->fetchAll() as $r) {
                        $r['label'] = (HUBUNGAN[$r['hubungan']] ?? HUBUNGAN['terkait'])[$arah];
                        $r['kategori_nama'] = KATEGORI[$r['kategori']] ?? '';
                        $out[] = $r;
                    }
                }
                usort($out, fn($a, $b) => $a['rel_id'] <=> $b['rel_id']);
                keluar(['terkait' => $out, 'hubungan' => array_map(fn($h) => $h[0], HUBUNGAN)]);

            case 'daftar':
                [$w, $p] = syarat_cari($_GET);
                if ((int) ($_GET['tahun'] ?? 0) > 0) { $w[] = 'tahun = ?'; $p[] = (int) $_GET['tahun']; }
                if ((int) ($_GET['bulan'] ?? 0) > 0) { $w[] = 'bulan = ?'; $p[] = (int) $_GET['bulan']; }
                $urut = ($_GET['urut'] ?? '') === 'lama' ? 'ASC' : 'DESC';
                $limit = max(1, min(200, (int) ($_GET['limit'] ?? 50)));
                $offset = max(0, (int) ($_GET['offset'] ?? 0));
                $where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
                $s = $pdo->prepare('SELECT ' . KOLOM_LIST . " FROM surat$where ORDER BY tanggal_surat $urut, id $urut LIMIT $limit OFFSET $offset");
                $s->execute($p);
                $c = $pdo->prepare("SELECT COUNT(*) FROM surat$where");
                $c->execute($p);
                $thn = array_map('intval', $pdo->query('SELECT DISTINCT tahun FROM surat ORDER BY tahun DESC')->fetchAll(PDO::FETCH_COLUMN));
                keluar(['surat' => tambah_kat($s->fetchAll()), 'total' => (int) $c->fetchColumn(), 'daftar_tahun' => $thn]);

            case 'terbaru':
                // Surat terbaru pada rentang tanggal, dengan filter (dipakai kotak "Surat terbaru" di dashboard).
                $dari   = tanggal_valid($_GET['dari'] ?? '')   ?? date('Y-m-01');
                $sampai = tanggal_valid($_GET['sampai'] ?? '') ?? date('Y-m-t');
                [$w, $p] = syarat_cari(['q' => $_GET['q'] ?? '']);
                array_unshift($w, 'tanggal_surat BETWEEN ? AND ?');
                array_unshift($p, $dari, $sampai);
                $urut = ($_GET['urut'] ?? '') === 'lama' ? 'ASC' : 'DESC';
                $batas = max(1, min(50, (int) ($_GET['limit'] ?? 12)));
                $s = $pdo->prepare('SELECT ' . KOLOM_LIST . ' FROM surat WHERE ' . implode(' AND ', $w) . " ORDER BY tanggal_surat $urut, id $urut LIMIT $batas");
                $s->execute($p);
                $c = $pdo->prepare('SELECT COUNT(*) FROM surat WHERE ' . implode(' AND ', $w));
                $c->execute($p);
                keluar(['surat' => tambah_kat($s->fetchAll()), 'total' => (int) $c->fetchColumn()]);

            case 'statistik':
                $dari   = tanggal_valid($_GET['dari'] ?? '')   ?? date('Y-m-01');
                $sampai = tanggal_valid($_GET['sampai'] ?? '') ?? date('Y-m-t');
                $s = $pdo->prepare('SELECT COUNT(*) AS total,
                        COALESCE(SUM(kode_tujuan = \'A\'), 0) AS internal,
                        COALESCE(SUM(kode_tujuan = \'B\'), 0) AS eksternal
                    FROM surat WHERE tanggal_surat BETWEEN ? AND ?');
                $s->execute([$dari, $sampai]);
                $tot = array_map('intval', $s->fetch());

                $tahun = (int) substr($dari, 0, 4);
                // Grafik bisa disaring per jenis surat (parameter jenis = kode jenis).
                $jenisGrafik = (string) ($_GET['jenis'] ?? '');
                $s = $pdo->prepare('SELECT bulan, COUNT(*) AS n FROM surat WHERE tahun = ?' . ($jenisGrafik !== '' ? ' AND jenis_kode = ?' : '') . ' GROUP BY bulan');
                $s->execute($jenisGrafik !== '' ? [$tahun, $jenisGrafik] : [$tahun]);
                $perBulan = array_fill(1, 12, 0);
                foreach ($s->fetchAll() as $r) $perBulan[(int) $r['bulan']] = (int) $r['n'];

                // Jumlah surat per jenis pada rentang tanggal untuk kotak Jenis surat di dashboard; yang terbanyak di depan.
                $q = $pdo->prepare('SELECT j.kode, j.nama, COUNT(s.id) AS n FROM jenis_surat j
                                    LEFT JOIN surat s ON s.jenis_kode = j.kode AND s.tanggal_surat BETWEEN ? AND ?
                                    GROUP BY j.kode, j.nama ORDER BY n DESC, j.nama');
                $q->execute([$dari, $sampai]);
                $perJenis = $q->fetchAll();

                // Per hari pada bulan dari tanggal awal.
                $awalBulan = substr($dari, 0, 7) . '-01';
                $akhirBulan = date('Y-m-t', strtotime($awalBulan));
                $q = $pdo->prepare('SELECT DAY(tanggal_surat) AS h, COUNT(*) AS n FROM surat WHERE tanggal_surat BETWEEN ? AND ?'
                                   . ($jenisGrafik !== '' ? ' AND jenis_kode = ?' : '') . ' GROUP BY h');
                $q->execute($jenisGrafik !== '' ? [$awalBulan, $akhirBulan, $jenisGrafik] : [$awalBulan, $akhirBulan]);
                $perHari = array_fill(1, (int) date('t', strtotime($awalBulan)), 0);
                foreach ($q->fetchAll() as $r) $perHari[(int) $r['h']] = (int) $r['n'];
                foreach ($perJenis as &$pj) $pj['n'] = (int) $pj['n'];
                unset($pj);

                // Per tahun: 5-10 tahun terakhir sampai tahun ini (parameter jumlah_tahun).
                $jml = max(5, min(10, (int) ($_GET['jumlah_tahun'] ?? 10)));
                $thIni = (int) date('Y');
                $q = $pdo->prepare('SELECT tahun, COUNT(*) AS n FROM surat WHERE tahun BETWEEN ? AND ?'
                                   . ($jenisGrafik !== '' ? ' AND jenis_kode = ?' : '') . ' GROUP BY tahun');
                $q->execute($jenisGrafik !== '' ? [$thIni - $jml + 1, $thIni, $jenisGrafik] : [$thIni - $jml + 1, $thIni]);
                $perTahun = [];
                for ($y = $thIni - $jml + 1; $y <= $thIni; $y++) $perTahun[$y] = 0;
                foreach ($q->fetchAll() as $r) $perTahun[(int) $r['tahun']] = (int) $r['n'];
                keluar(['per_hari' => array_values($perHari), 'per_jenis' => $perJenis, 'total' => $tot, 'tahun' => $tahun, 'per_bulan' => array_values($perBulan),
                        'per_tahun' => array_values($perTahun), 'label_tahun' => array_map('strval', array_keys($perTahun))]);

            default:
                keluar(['error' => 'Aksi tidak dikenal.'], 400);
        }
    }

    if ($metode !== 'POST') keluar(['error' => 'Metode tidak didukung.'], 405);
    $in = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($in)) keluar(['error' => 'Data JSON tidak valid.'], 400);

    switch ($in['aksi'] ?? '') {
        case 'tambah':
            [$d, $err] = baca_form($pdo, $in);
            if ($err) keluar(['error' => $err], 422);
            $tgl = $d['tanggal'];   // bawaan hari ini; admin boleh memilih tanggal lain
            $tahun = (int) substr($tgl, 0, 4); $bulan = (int) substr($tgl, 5, 2);
            for ($coba = 0; $coba < 5; $coba++) {
                $urut = nomor_berikutnya($pdo, $tahun, $bulan);   // hanya untuk menjaga kunci unik tahun-bulan-urut
                try {
                    $pdo->prepare('INSERT INTO surat (tahun, bulan, nomor_urut, kode_tujuan, jenis_kode, unit_kode, nomor_surat,
                            judul, tanggal_surat, perihal, link_drive, kategori, status_arsip)
                        VALUES (?, ?, ?, \'A\', ?, \'-\', \'\', ?, ?, ?, ?, ?, \'diarsipkan\')')
                        ->execute([$tahun, $bulan, $urut, $d['jenis'], $d['judul'], $tgl, $d['judul'], $d['link_drive'], $d['kategori']]);
                    isi_kode_surat($pdo);
                    keluar(['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'tanggal' => $tgl], 201);
                } catch (PDOException $e) {
                    if ($e->getCode() !== '23000') throw $e;
                }
            }
            keluar(['error' => 'Gagal menyimpan surat, silakan coba lagi.'], 409);

        case 'ubah':
            $id = (int) ($in['id'] ?? 0);
            [$d, $err] = baca_form($pdo, $in);
            if ($err) keluar(['error' => $err], 422);
            $lama = $pdo->prepare('SELECT tanggal_surat, tahun, bulan FROM surat WHERE id = ?');
            $lama->execute([$id]);
            $row = $lama->fetch();
            if (!$row) keluar(['error' => 'Surat tidak ditemukan.'], 404);
            $tahun = (int) substr($d['tanggal'], 0, 4); $bulan = (int) substr($d['tanggal'], 5, 2);
            if ($tahun !== (int) $row['tahun'] || $bulan !== (int) $row['bulan']) {
                // Pindah bulan: ambil nomor urut baru agar kunci unik (tahun, bulan, nomor_urut) tetap aman
                $pdo->prepare('UPDATE surat SET tahun = ?, bulan = ?, nomor_urut = ? WHERE id = ?')->execute([$tahun, $bulan, nomor_berikutnya($pdo, $tahun, $bulan), $id]);
            }
            $pdo->prepare('UPDATE surat SET judul = ?, perihal = ?, jenis_kode = ?, link_drive = ?, kategori = ?, tanggal_surat = ? WHERE id = ?')
                ->execute([$d['judul'], $d['judul'], $d['jenis'], $d['link_drive'], $d['kategori'], $d['tanggal'], $id]);
            keluar(['ok' => true]);

        case 'status':   // admin menandai surat masih berlaku / tidak berlaku
            $id = (int) ($in['id'] ?? 0);
            $c = $pdo->prepare('SELECT COUNT(*) FROM surat WHERE id = ?');
            $c->execute([$id]);
            if (!$c->fetchColumn()) keluar(['error' => 'Surat tidak ditemukan.'], 404);
            if (array_key_exists('berlaku', $in)) $pdo->prepare('UPDATE surat SET status_berlaku = ? WHERE id = ?')->execute([!empty($in['berlaku']) ? 1 : 0, $id]);
            if (array_key_exists('catatan', $in)) {   // catatan status ditulis admin (boleh dikosongkan)
                $cat = teks($in['catatan'], 500);
                $pdo->prepare('UPDATE surat SET catatan_status = ? WHERE id = ?')->execute([$cat, $id]);
            }
            keluar(['ok' => true]);

        case 'terkait_tambah':   // admin menghubungkan dua surat
            $id = (int) ($in['id'] ?? 0); $lain = (int) ($in['terkait_id'] ?? 0);
            $hub = (string) ($in['hubungan'] ?? 'terkait');
            if ($id === $lain) keluar(['error' => 'Surat tidak bisa dihubungkan dengan dirinya sendiri.'], 422);
            if (!isset(HUBUNGAN[$hub])) keluar(['error' => 'Jenis hubungan tidak dikenal.'], 422);
            $c = $pdo->prepare('SELECT COUNT(*) FROM surat WHERE id IN (?, ?)');
            $c->execute([$id, $lain]);
            if ((int) $c->fetchColumn() !== 2) keluar(['error' => 'Surat tidak ditemukan.'], 404);
            $c = $pdo->prepare('SELECT COUNT(*) FROM surat_terkait WHERE (surat_id = ? AND terkait_id = ?) OR (surat_id = ? AND terkait_id = ?)');
            $c->execute([$id, $lain, $lain, $id]);
            if ($c->fetchColumn()) keluar(['error' => 'Kedua surat ini sudah dihubungkan.'], 422);
            $pdo->prepare('INSERT INTO surat_terkait (surat_id, terkait_id, hubungan) VALUES (?, ?, ?)')->execute([$id, $lain, $hub]);
            keluar(['ok' => true], 201);

        case 'terkait_hapus':
            $pdo->prepare('DELETE FROM surat_terkait WHERE id = ?')->execute([(int) ($in['rel_id'] ?? 0)]);
            keluar(['ok' => true]);

        case 'hapus':
            $id = (int) ($in['id'] ?? 0);
            $c = $pdo->prepare('SELECT file_arsip FROM surat WHERE id = ?');
            $c->execute([$id]);
            $file = $c->fetchColumn();
            if ($file === false) keluar(['error' => 'Surat tidak ditemukan.'], 404);
            $pdo->prepare('DELETE FROM surat_terkait WHERE surat_id = ? OR terkait_id = ?')->execute([$id, $id]);
            $pdo->prepare('DELETE FROM surat WHERE id = ?')->execute([$id]);
            if ($file !== '' && preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png)$/', $file)) @unlink(FOLDER_ARSIP . '/' . $file);
            keluar(['ok' => true]);

        default:
            keluar(['error' => 'Aksi tidak dikenal.'], 400);
    }
} catch (Throwable $e) {
    $pesan = $e instanceof PDOException && in_array($e->getCode(), [2002, 1045])
        ? 'Tidak dapat terhubung ke MySQL. Pastikan MySQL di Laragon sudah Start.'
        : 'Kesalahan server: ' . $e->getMessage();
    keluar(['error' => $pesan], 500);
}
