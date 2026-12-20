<?php
/**
 * API Berita (halaman Berita + pilihan "Berita" di Upload Surat).
 *   GET  api/berita.php?aksi=daftar&q=&limit=&offset=
 *   GET  api/berita.php?aksi=detail&id=
 *   POST api/berita.php {aksi: tambah | hapus, ...}
 *
 * Gambar berita (opsional) disimpan sebagai link Google Drive, sama seperti surat.
 */
require __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function keluar($data, int $kode = 200): void
{
    http_response_code($kode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function potong(string $v, int $maks): string
{
    return function_exists('mb_substr') ? mb_substr($v, 0, $maks) : substr($v, 0, $maks);
}

/** Satu baris teks (spasi berlebih dirapikan). */
function teks($v, int $maks = 255): string
{
    return potong(trim((string) preg_replace('/\s+/u', ' ', (string) $v)), $maks);
}

/** Teks panjang: baris baru dipertahankan, baris kosong berlebih dirapikan. */
function teks_panjang($v, int $maks): string
{
    $v = str_replace(["\r\n", "\r"], "\n", (string) $v);
    $v = (string) preg_replace("/\n{3,}/", "\n\n", trim($v));
    return potong($v, $maks);
}

/** Validasi isian berita; mengembalikan [data, pesan_error]. */
function baca_form(array $in): array
{
    $judul = teks($in['judul'] ?? '');
    if ($judul === '') return [null, 'Judul berita wajib diisi.'];
    $isi = teks_panjang($in['isi'] ?? '', 5000);
    if ($isi === '') return [null, 'Isi berita wajib diisi.'];
    $link = link_drive_bersih($in['link_gambar'] ?? '');
    if ($link === null) return [null, 'Link gambar harus berupa tautan Google Drive (https://drive.google.com/...).'];
    return [['judul' => $judul, 'isi' => $isi, 'link_gambar' => $link], null];
}

try {
    $pdo = db();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        switch ($_GET['aksi'] ?? 'daftar') {
            case 'daftar':
                $w = []; $p = [];
                if (($q = teks($_GET['q'] ?? '', 80)) !== '') { $w[] = '(judul LIKE ? OR isi LIKE ?)'; array_push($p, "%$q%", "%$q%"); }
                $where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
                $limit = max(1, min(100, (int) ($_GET['limit'] ?? 24)));
                $offset = max(0, (int) ($_GET['offset'] ?? 0));
                $s = $pdo->prepare("SELECT id, judul, isi, link_gambar, tanggal FROM berita$where ORDER BY tanggal DESC, id DESC LIMIT $limit OFFSET $offset");
                $s->execute($p);
                $c = $pdo->prepare("SELECT COUNT(*) FROM berita$where");
                $c->execute($p);
                keluar(['berita' => $s->fetchAll(), 'total' => (int) $c->fetchColumn()]);

            case 'detail':
                $s = $pdo->prepare('SELECT id, judul, isi, link_gambar, tanggal FROM berita WHERE id = ?');
                $s->execute([(int) ($_GET['id'] ?? 0)]);
                $r = $s->fetch();
                if (!$r) keluar(['error' => 'Berita tidak ditemukan.'], 404);
                keluar(['berita' => $r]);

            default:
                keluar(['error' => 'Aksi tidak dikenal.'], 400);
        }
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') keluar(['error' => 'Metode tidak didukung.'], 405);
    $in = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($in)) keluar(['error' => 'Data JSON tidak valid.'], 400);

    switch ($in['aksi'] ?? '') {
        case 'tambah':
            [$d, $err] = baca_form($in);
            if ($err) keluar(['error' => $err], 422);
            $tgl = date('Y-m-d');   // tanggal upload = hari ini
            $pdo->prepare('INSERT INTO berita (judul, isi, link_gambar, tanggal) VALUES (?, ?, ?, ?)')
                ->execute([$d['judul'], $d['isi'], $d['link_gambar'], $tgl]);
            keluar(['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'tanggal' => $tgl], 201);

        case 'hapus':
            $id = (int) ($in['id'] ?? 0);
            $c = $pdo->prepare('SELECT COUNT(*) FROM berita WHERE id = ?');
            $c->execute([$id]);
            if (!$c->fetchColumn()) keluar(['error' => 'Berita tidak ditemukan.'], 404);
            $pdo->prepare('DELETE FROM berita WHERE id = ?')->execute([$id]);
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
