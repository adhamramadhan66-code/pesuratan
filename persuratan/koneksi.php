<?php
// config/koneksi.php : koneksi PDO + helper (dipakai semua file di /api)

declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');

// !!! DEV_MODE hanya untuk uji coba lokal (Laragon) tanpa halaman login.
// Saat true, setiap request dianggap login sebagai role di ?as=admin|pimpinan|staf.
// WAJIB false saat dipakai di server sungguhan; gunakan session hasil login.
const DEV_MODE = true;

const DB_HOST = '127.0.0.1';
const DB_NAME = 'db_persuratan';
const DB_USER = 'root';
const DB_PASS = '';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function body_json(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

/** Ambil user login. Return ['id'=>int,'nama'=>string,'role'=>string] */
function current_user(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (DEV_MODE) {
        $map = [
            'admin'    => ['id' => 1, 'nama' => 'Admin TU',  'role' => 'admin'],
            'pimpinan' => ['id' => 2, 'nama' => 'Pimpinan',  'role' => 'pimpinan'],
            'staf'     => ['id' => 3, 'nama' => 'Staf Satu', 'role' => 'staf'],
        ];
        $as = $_GET['as'] ?? $_SESSION['dev_as'] ?? 'admin';
        if (isset($map[$as])) {
            $_SESSION['dev_as'] = $as;
            return $map[$as];
        }
    }

    if (empty($_SESSION['user'])) {
        json_out(['ok' => false, 'pesan' => 'Belum login.'], 401);
    }
    return $_SESSION['user'];
}

function require_role(string ...$roles): array
{
    $u = current_user();
    if (!in_array($u['role'], $roles, true)) {
        json_out(['ok' => false, 'pesan' => 'Anda tidak berhak melakukan aksi ini.'], 403);
    }
    return $u;
}
