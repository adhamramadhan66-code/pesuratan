<?php
/**
 * Login / logout / data akun yang sedang masuk.
 *   GET  api/auth.php?aksi=me
 *   POST api/auth.php {aksi: login, email, sandi} | {aksi: logout} | {aksi: ganti_sandi, sandi_lama, sandi_baru}
 */
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function keluar($data, int $kode = 200): void { http_response_code($kode); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }

function data_akun(array $a): array
{
    return ['id' => $a['id'], 'nama' => $a['nama'], 'email' => $a['email'], 'peran' => $a['peran'],
            'unit_kode' => $a['unit_kode'], 'unit_nama' => $a['unit_nama'], 'izin' => $a['izin']];
}

try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $a = akun_aktif($pdo);
        if (!$a) keluar(['error' => 'Belum masuk.'], 401);
        keluar(['akun' => data_akun($a)]);
    }
    $in = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($in)) keluar(['error' => 'Data JSON tidak valid.'], 400);

    switch ($in['aksi'] ?? '') {
        case 'login':
            $email = strtolower(trim((string) ($in['email'] ?? '')));
            $sandi = (string) ($in['sandi'] ?? '');
            $st = $pdo->prepare('SELECT id, sandi, aktif FROM akun WHERE email = ?');
            $st->execute([$email]);
            $r = $st->fetch();
            if (!$r || !password_verify($sandi, $r['sandi'])) { usleep(300000); keluar(['error' => 'Email atau kata sandi salah.'], 401); }
            if (!(int) $r['aktif']) keluar(['error' => 'Akun ini dinonaktifkan. Hubungi akun utama.'], 403);
            mulai_sesi();
            session_regenerate_id(true);
            $_SESSION['akun_id'] = (int) $r['id'];
            keluar(['akun' => data_akun(akun_aktif($pdo))]);

        case 'logout':
            mulai_sesi();
            $_SESSION = [];
            session_destroy();
            keluar(['ok' => true]);

        case 'ganti_sandi':
            $a = izin_wajib($pdo);
            $baru = (string) ($in['sandi_baru'] ?? '');
            if (strlen($baru) < 6) keluar(['error' => 'Kata sandi baru minimal 6 karakter.'], 422);
            $st = $pdo->prepare('SELECT sandi FROM akun WHERE id = ?'); $st->execute([$a['id']]);
            if (!password_verify((string) ($in['sandi_lama'] ?? ''), (string) $st->fetchColumn())) keluar(['error' => 'Kata sandi lama salah.'], 422);
            $pdo->prepare('UPDATE akun SET sandi = ? WHERE id = ?')->execute([password_hash($baru, PASSWORD_DEFAULT), $a['id']]);
            keluar(['ok' => true]);

        default:
            keluar(['error' => 'Aksi tidak dikenal.'], 400);
    }
} catch (PDOException $e) {
    keluar(['error' => 'Database tidak dapat dihubungi. Pastikan MySQL di Laragon sudah Start.'], 500);
}
