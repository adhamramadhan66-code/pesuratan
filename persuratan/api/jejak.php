<?php
/**
 * API Rekam Jejak: perjalanan sebuah surat (nomor -> disposisi -> ACC -> surat masuk -> arsip).
 *   GET api/jejak.php?disposisi_id=ID      jejak surat milik sebuah disposisi
 *   GET api/jejak.php?jenis=k|m&id=ID      jejak surat bernomor (k) / surat masuk (m)
 * Hasil: { jejak: [{aksi, keterangan, oleh, waktu}], posisi: "teks posisi surat saat ini" }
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
    izin_wajib($pdo, 'disposisi', 'surat_masuk', 'surat_keluar', 'pengarsipan');

    $pasang = [];                                   // pasangan (jenis, ref) yang digabung
    if (!empty($_GET['disposisi_id'])) {
        $s = $pdo->prepare('SELECT surat_id, surat_masuk_id FROM disposisi WHERE id = ?');
        $s->execute([(int) $_GET['disposisi_id']]);
        $d = $s->fetch();
        if (!$d) keluar(['error' => 'Disposisi tidak ditemukan.'], 404);
        if ($d['surat_id']) $pasang[] = ['k', (int) $d['surat_id']];
        if ($d['surat_masuk_id']) $pasang[] = ['m', (int) $d['surat_masuk_id']];
    } else {
        $jenis = ($_GET['jenis'] ?? '') === 'm' ? 'm' : 'k';
        $pasang[] = [$jenis, (int) ($_GET['id'] ?? 0)];
    }
    // surat bernomor yang sudah menjadi surat masuk: gabungkan jejak keduanya
    foreach ($pasang as [$j, $r]) {
        if ($j === 'k') {
            $s = $pdo->prepare('SELECT id FROM surat_masuk WHERE dari_surat_id = ?'); $s->execute([$r]);
            if ($m = $s->fetchColumn()) $pasang[] = ['m', (int) $m];
        }
    }

    $jejak = [];
    $st = $pdo->prepare('SELECT aksi, keterangan, oleh, waktu FROM jejak_surat WHERE jenis = ? AND ref_id = ?');
    foreach ($pasang as [$j, $r]) { $st->execute([$j, $r]); foreach ($st->fetchAll() as $row) $jejak[] = $row; }
    usort($jejak, fn($a, $b) => strcmp($a['waktu'], $b['waktu']));

    $posisi = $jejak ? 'Belum ada kejadian.' : 'Belum ada rekam jejak.';
    if ($jejak) {
        $akhir = end($jejak);
        $posisi = $akhir['keterangan'];
        $peta = ['arsip' => 'Sudah diarsipkan', 'acc' => 'Sudah di-ACC', 'surat_masuk' => 'Berada di Surat Masuk'];
        if (isset($peta[$akhir['aksi']])) $posisi = $peta[$akhir['aksi']] . ' — ' . $akhir['keterangan'];
    }
    keluar(['jejak' => $jejak, 'posisi' => $posisi]);
} catch (Throwable $e) {
    keluar(['error' => 'Kesalahan server: ' . $e->getMessage()], 500);
}
