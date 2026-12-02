<?php
/**
 * API Permohonan Surat Keluar: diajukan dari halaman Surat Keluar ("Tambah surat"),
 * diberi nomor oleh akun Penomoran.
 *   GET  api/permohonan.php?status=menunggu|selesai|semua
 *   POST JSON {aksi: ajukan|selesai|hapus, ...}
 *        ajukan : judul, link (Google Drive), jalur (keluar|masuk), unit_tujuan
 *        selesai: id, surat_id   (dipanggil Penomoran setelah nomor diambil)
 *        hapus  : id             (pengaju selama masih menunggu, atau Penomoran)
 */
require __DIR__ . '/db.php';

function keluar($data, int $kode = 200): void
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = db();
    $akun = izin_wajib($pdo, 'surat_keluar', 'penomoran');
    $punyaNomor = in_array('penomoran', $akun['izin'], true);
    $punyaKeluar = in_array('surat_keluar', $akun['izin'], true);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $status = $_GET['status'] ?? 'menunggu';
        $where = []; $par = [];
        if (in_array($status, ['menunggu', 'selesai'], true)) { $where[] = 'p.status = ?'; $par[] = $status; }
        $s = $pdo->prepare('SELECT p.*, s.nomor_surat, (SELECT u.nama FROM unit u WHERE u.kode = p.unit_tujuan) AS unit_tujuan_nama
                            FROM permohonan_keluar p LEFT JOIN surat s ON s.id = p.surat_id'
                           . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY p.id DESC LIMIT 200');
        $s->execute($par);
        keluar(['permohonan' => $s->fetchAll()]);
    }

    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) keluar(['error' => 'Permintaan tidak valid.'], 400);

    switch ($in['aksi'] ?? '') {
        case 'ajukan':
            if (!$punyaKeluar) keluar(['error' => 'Akun Anda tidak boleh mengajukan surat keluar.'], 403);
            $judul = trim(preg_replace('/\s+/', ' ', (string) ($in['judul'] ?? '')));
            if ($judul === '') keluar(['error' => 'Judul permohonan surat wajib diisi.'], 422);
            if (mb_strlen($judul) > 255) keluar(['error' => 'Judul terlalu panjang (maks. 255 karakter).'], 422);
            $link = trim((string) ($in['link'] ?? ''));
            if ($link !== '' && !preg_match('~^https://(drive|docs)\.google\.com/~i', $link)) keluar(['error' => 'Link harus berupa tautan Google Drive (https://drive.google.com/...).'], 422);
            $jalur = ($in['jalur'] ?? 'keluar') === 'masuk' ? 'masuk' : 'keluar';
            $unit = trim((string) ($in['unit_tujuan'] ?? ''));
            if ($unit !== '') {
                $c = $pdo->prepare('SELECT 1 FROM unit WHERE kode = ?'); $c->execute([$unit]);
                if (!$c->fetchColumn()) keluar(['error' => 'Unit tujuan tidak dikenal.'], 422);
            } else $unit = null;
            $pdo->prepare('INSERT INTO permohonan_keluar (judul, link_drive, jalur, unit_tujuan, pemohon, unit_pemohon) VALUES (?,?,?,?,?,?)')
                ->execute([$judul, $link, $jalur, $unit, $akun['nama'], $akun['unit_kode'] ?: null]);
            keluar(['ok' => true, 'id' => (int) $pdo->lastInsertId()], 201);

        case 'selesai':
            if (!$punyaNomor) keluar(['error' => 'Hanya akun Penomoran yang dapat memproses permohonan.'], 403);
            $id = (int) ($in['id'] ?? 0); $sid = (int) ($in['surat_id'] ?? 0);
            $c = $pdo->prepare('SELECT 1 FROM surat WHERE id = ?'); $c->execute([$sid]);
            if (!$c->fetchColumn()) keluar(['error' => 'Surat tidak ditemukan.'], 404);
            $q = $pdo->prepare('SELECT link_drive FROM permohonan_keluar WHERE id = ?'); $q->execute([$id]); $ptr = $q->fetch() ?: [];
            $u = $pdo->prepare('UPDATE permohonan_keluar SET status = \'selesai\', surat_id = ? WHERE id = ? AND status = \'menunggu\'');
            $u->execute([$sid, $id]);
            if (!$u->rowCount()) keluar(['error' => 'Permohonan tidak ditemukan atau sudah diproses.'], 404);
            $pdo->prepare('UPDATE surat SET link_drive = ? WHERE id = ? AND link_drive = \'\'')->execute([$ptr['link_drive'] ?? '', $sid]);
            catat_jejak($pdo, 'k', $sid, 'permohonan', 'Berasal dari permohonan unit (' . $akun['nama'] . ' memproses)');
            keluar(['ok' => true]);

        case 'hapus':
            $id = (int) ($in['id'] ?? 0);
            $s = $pdo->prepare('SELECT status, pemohon FROM permohonan_keluar WHERE id = ?'); $s->execute([$id]);
            $p = $s->fetch();
            if (!$p) keluar(['error' => 'Permohonan tidak ditemukan.'], 404);
            if (!$punyaNomor && ($p['pemohon'] !== $akun['nama'] || $p['status'] !== 'menunggu'))
                keluar(['error' => 'Hanya pengaju (selama masih menunggu) atau akun Penomoran yang dapat menghapus.'], 403);
            $pdo->prepare('DELETE FROM permohonan_keluar WHERE id = ?')->execute([$id]);
            keluar(['ok' => true]);

        default:
            keluar(['error' => 'Aksi tidak dikenal.'], 400);
    }
} catch (Throwable $e) {
    keluar(['error' => 'Kesalahan server: ' . $e->getMessage()], 500);
}
