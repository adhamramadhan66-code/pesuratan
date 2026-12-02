<?php
/**
 * Kelola akun (khusus akun utama).
 *   GET  api/akun.php?aksi=daftar
 *   POST api/akun.php {aksi: simpan, id?, nama, email, sandi?, peran, unit_kode, izin: [...], aktif}
 *   POST api/akun.php {aksi: hapus, id}
 */
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function keluar($data, int $kode = 200): void { http_response_code($kode); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }

try {
    $pdo = db();
    $me = izin_wajib($pdo);
    if ($me['peran'] !== 'utama') keluar(['error' => 'Hanya akun utama yang boleh mengelola akun.'], 403);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $baris = $pdo->query('SELECT a.id, a.nama, a.email, a.peran, a.unit_kode, u.nama AS unit_nama, a.izin, a.aktif
                              FROM akun a LEFT JOIN unit u ON u.kode = a.unit_kode ORDER BY a.peran = \'utama\' DESC, a.nama')->fetchAll();
        foreach ($baris as &$b) {
            $b['id'] = (int) $b['id']; $b['aktif'] = (int) $b['aktif'];
            $b['izin'] = $b['peran'] === 'utama' ? MENU_SEMUA : array_values(array_intersect(MENU_SEMUA, array_filter(explode(',', (string) $b['izin']))));
        }
        unset($b);
        $unit = $pdo->query('SELECT kode, nama FROM unit ORDER BY urutan, nama')->fetchAll();
        keluar(['akun' => $baris, 'unit' => $unit, 'menu' => MENU_SEMUA]);
    }

    $in = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($in)) keluar(['error' => 'Data JSON tidak valid.'], 400);

    switch ($in['aksi'] ?? '') {
        case 'simpan':
            $id = (int) ($in['id'] ?? 0);
            $nama = trim((string) ($in['nama'] ?? ''));
            $email = strtolower(trim((string) ($in['email'] ?? '')));
            $sandi = (string) ($in['sandi'] ?? '');
            $peran = ($in['peran'] ?? 'staf') === 'utama' ? 'utama' : 'staf';
            $unit = trim((string) ($in['unit_kode'] ?? '')) ?: null;
            $izin = array_values(array_intersect(MENU_SEMUA, (array) ($in['izin'] ?? [])));
            $aktif = array_key_exists('aktif', $in) ? (empty($in['aktif']) ? 0 : 1) : 1;
            if ($nama === '' || mb_strlen($nama) > 100) keluar(['error' => 'Nama wajib diisi (maks. 100 karakter).'], 422);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) keluar(['error' => 'Email tidak valid.'], 422);
            if (!$id && strlen($sandi) < 6) keluar(['error' => 'Kata sandi akun baru minimal 6 karakter.'], 422);
            if ($id && $sandi !== '' && strlen($sandi) < 6) keluar(['error' => 'Kata sandi minimal 6 karakter.'], 422);
            if ($unit !== null) {
                $c = $pdo->prepare('SELECT 1 FROM unit WHERE kode = ?'); $c->execute([$unit]);
                if (!$c->fetch()) keluar(['error' => 'Unit tidak dikenal.'], 422);
            }
            $dup = $pdo->prepare('SELECT id FROM akun WHERE email = ? AND id <> ?'); $dup->execute([$email, $id]);
            if ($dup->fetch()) keluar(['error' => 'Email itu sudah dipakai akun lain.'], 409);
            if ($id === $me['id'] && ($peran !== 'utama' || !$aktif)) keluar(['error' => 'Anda tidak bisa menurunkan atau menonaktifkan akun Anda sendiri.'], 422);
            if (!$id) {
                $pdo->prepare('INSERT INTO akun (nama, email, sandi, peran, unit_kode, izin, aktif) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$nama, $email, password_hash($sandi, PASSWORD_DEFAULT), $peran, $unit, implode(',', $izin), $aktif]);
                keluar(['ok' => true, 'id' => (int) $pdo->lastInsertId()], 201);
            }
            $pdo->prepare('UPDATE akun SET nama=?, email=?, peran=?, unit_kode=?, izin=?, aktif=? WHERE id=?')
                ->execute([$nama, $email, $peran, $unit, implode(',', $izin), $aktif, $id]);
            if ($sandi !== '') $pdo->prepare('UPDATE akun SET sandi=? WHERE id=?')->execute([password_hash($sandi, PASSWORD_DEFAULT), $id]);
            keluar(['ok' => true]);

        case 'hapus':
            $id = (int) ($in['id'] ?? 0);
            if ($id === $me['id']) keluar(['error' => 'Akun Anda sendiri tidak bisa dihapus.'], 422);
            $pdo->prepare('DELETE FROM akun WHERE id = ?')->execute([$id]);
            keluar(['ok' => true]);

        default:
            keluar(['error' => 'Aksi tidak dikenal.'], 400);
    }
} catch (PDOException $e) {
    keluar(['error' => 'Database tidak dapat dihubungi. Pastikan MySQL di Laragon sudah Start.'], 500);
}
