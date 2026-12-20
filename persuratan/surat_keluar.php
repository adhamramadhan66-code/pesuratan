<?php
// api/surat_keluar.php
//
// Endpoint (semua lewat ?action=...):
//   GET  list            ?status=menunggu_acc|menunggu_nomor|terbit   (semua role)
//   POST create          multipart: tujuan, perihal, tanggal_surat, file_draft (PDF)   (staf)
//   GET  preview         ?id=..   -> stream PDF draft                                    (semua role)
//   POST acc             JSON {id}                -> menunggu_acc  => menunggu_nomor     (pimpinan)
//   GET  generate_nomor                           -> usulan nomor berikutnya             (admin)
//   POST terbitkan       JSON {id, mode:'otomatis'|'manual', nomor_manual?}
//                                                 -> menunggu_nomor => terbit            (admin)

declare(strict_types=1);

require_once __DIR__ . '/../config/koneksi.php';

const STATUS_VALID  = ['menunggu_acc', 'menunggu_nomor', 'terbit'];
const FOLDER_DRAFT  = __DIR__ . '/../storage/draft';
const MAX_UKURAN    = 5 * 1024 * 1024; // 5 MB

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($action) {
        case 'list':
            wajib_method('GET', $method);
            aksi_list();
            break;
        case 'create':
            wajib_method('POST', $method);
            aksi_create();
            break;
        case 'preview':
            wajib_method('GET', $method);
            aksi_preview();
            break;
        case 'acc':
            wajib_method('POST', $method);
            aksi_acc();
            break;
        case 'generate_nomor':
            wajib_method('GET', $method);
            aksi_generate_nomor();
            break;
        case 'terbitkan':
            wajib_method('POST', $method);
            aksi_terbitkan();
            break;
        default:
            json_out(['ok' => false, 'pesan' => 'Action tidak dikenal.'], 400);
    }
} catch (Throwable $e) {
    error_log('[surat_keluar] ' . $e->getMessage());
    json_out(['ok' => false, 'pesan' => 'Terjadi kesalahan pada server.'], 500);
}

/* ===================== Helper ===================== */

function wajib_method(string $diminta, string $aktual): void
{
    if ($diminta !== $aktual) {
        json_out(['ok' => false, 'pesan' => "Gunakan method $diminta."], 405);
    }
}

function bulan_romawi(int $bulan): string
{
    return ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$bulan];
}

function format_nomor(int $urut, int $bulan, int $tahun): string
{
    // 001/TU/XI/2026
    return sprintf('%03d/TU/%s/%d', $urut, bulan_romawi($bulan), $tahun);
}

/* ===================== Aksi ===================== */

function aksi_list(): void
{
    current_user();
    $status = $_GET['status'] ?? '';

    $sql = "SELECT sk.id, sk.nomor_surat, sk.tujuan, sk.perihal, sk.tanggal_surat, sk.status,
                   sk.acc_at, sk.terbit_at, u.nama AS pembuat
            FROM surat_keluar sk
            JOIN users u ON u.id = sk.dibuat_oleh";
    $param = [];

    if ($status !== '') {
        if (!in_array($status, STATUS_VALID, true)) {
            json_out(['ok' => false, 'pesan' => 'Status tidak valid.'], 422);
        }
        $sql .= ' WHERE sk.status = ?';
        $param[] = $status;
    }
    $sql .= ' ORDER BY sk.updated_at DESC, sk.id DESC';

    $st = db()->prepare($sql);
    $st->execute($param);
    json_out(['ok' => true, 'data' => $st->fetchAll()]);
}

function aksi_create(): void
{
    $user = require_role('staf');

    $tujuan  = trim((string)($_POST['tujuan'] ?? ''));
    $perihal = trim((string)($_POST['perihal'] ?? ''));
    $tanggal = trim((string)($_POST['tanggal_surat'] ?? ''));

    if ($tujuan === '' || $perihal === '' || $tanggal === '') {
        json_out(['ok' => false, 'pesan' => 'Tujuan, perihal, dan tanggal surat wajib diisi.'], 422);
    }
    $tgl = DateTime::createFromFormat('Y-m-d', $tanggal);
    if (!$tgl || $tgl->format('Y-m-d') !== $tanggal) {
        json_out(['ok' => false, 'pesan' => 'Format tanggal harus YYYY-MM-DD.'], 422);
    }

    $f = $_FILES['file_draft'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        json_out(['ok' => false, 'pesan' => 'File draft PDF wajib diunggah.'], 422);
    }
    if ($f['size'] > MAX_UKURAN) {
        json_out(['ok' => false, 'pesan' => 'Ukuran file maksimal 5 MB.'], 422);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if ($mime !== 'application/pdf') {
        json_out(['ok' => false, 'pesan' => 'File harus berformat PDF.'], 422);
    }

    if (!is_dir(FOLDER_DRAFT)) {
        mkdir(FOLDER_DRAFT, 0775, true);
    }
    $namaFile = bin2hex(random_bytes(16)) . '.pdf';
    if (!move_uploaded_file($f['tmp_name'], FOLDER_DRAFT . '/' . $namaFile)) {
        json_out(['ok' => false, 'pesan' => 'Gagal menyimpan file.'], 500);
    }

    $st = db()->prepare(
        "INSERT INTO surat_keluar (tujuan, perihal, tanggal_surat, file_draft, status, dibuat_oleh)
         VALUES (?, ?, ?, ?, 'menunggu_acc', ?)"
    );
    $st->execute([$tujuan, $perihal, $tanggal, $namaFile, $user['id']]);

    json_out(['ok' => true, 'pesan' => 'Draft dikirim, menunggu ACC pimpinan.', 'id' => (int)db()->lastInsertId()], 201);
}

function aksi_preview(): void
{
    current_user();
    $id = (int)($_GET['id'] ?? 0);

    $st = db()->prepare('SELECT file_draft FROM surat_keluar WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();

    $path = $row ? FOLDER_DRAFT . '/' . basename($row['file_draft']) : '';
    if (!$row || !is_file($path)) {
        json_out(['ok' => false, 'pesan' => 'File draft tidak ditemukan.'], 404);
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="draft-surat-' . $id . '.pdf"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

function aksi_acc(): void
{
    $user = require_role('pimpinan');
    $id = (int)(body_json()['id'] ?? 0);

    // Kondisi status di WHERE mencegah ACC ganda / loncat alur
    $st = db()->prepare(
        "UPDATE surat_keluar
            SET status = 'menunggu_nomor', acc_oleh = ?, acc_at = NOW()
          WHERE id = ? AND status = 'menunggu_acc'"
    );
    $st->execute([$user['id'], $id]);

    if ($st->rowCount() === 0) {
        json_out(['ok' => false, 'pesan' => 'Surat tidak ditemukan atau sudah di-ACC.'], 409);
    }
    json_out(['ok' => true, 'pesan' => 'Surat di-ACC dan masuk antrean penomoran.']);
}

function aksi_generate_nomor(): void
{
    require_role('admin');

    $now   = new DateTimeImmutable();
    $tahun = (int)$now->format('Y');
    $bulan = (int)$now->format('n');

    $st = db()->prepare('SELECT terakhir FROM nomor_counter WHERE tahun = ?');
    $st->execute([$tahun]);
    $terakhir = (int)($st->fetchColumn() ?: 0);
    $urut = $terakhir + 1;

    // Hanya usulan untuk ditampilkan. Nomor final diambil ulang di dalam
    // transaksi saat "terbitkan", jadi aman walau 2 admin bekerja bersamaan.
    json_out([
        'ok'            => true,
        'nomor_urut'    => $urut,
        'bulan_romawi'  => bulan_romawi($bulan),
        'tahun'         => $tahun,
        'nomor'         => format_nomor($urut, $bulan, $tahun),
    ]);
}

function aksi_terbitkan(): void
{
    $user  = require_role('admin');
    $input = body_json();

    $id   = (int)($input['id'] ?? 0);
    $mode = (string)($input['mode'] ?? 'otomatis');

    if (!in_array($mode, ['otomatis', 'manual'], true)) {
        json_out(['ok' => false, 'pesan' => 'Mode penomoran tidak valid.'], 422);
    }

    $nomorManual = '';
    if ($mode === 'manual') {
        $nomorManual = trim((string)($input['nomor_manual'] ?? ''));
        if ($nomorManual === '') {
            json_out(['ok' => false, 'pesan' => 'Nomor manual wajib diisi.'], 422);
        }
        if (mb_strlen($nomorManual) > 100 || !preg_match('/^[\p{L}\p{N}\/.\-\s]+$/u', $nomorManual)) {
            json_out(['ok' => false, 'pesan' => 'Nomor manual hanya boleh huruf, angka, / . - dan spasi (maks. 100 karakter).'], 422);
        }
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        // Kunci baris surat agar tidak diterbitkan dua kali
        $st = $pdo->prepare('SELECT status FROM surat_keluar WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $row = $st->fetch();

        if (!$row) {
            $pdo->rollBack();
            json_out(['ok' => false, 'pesan' => 'Surat tidak ditemukan.'], 404);
        }
        if ($row['status'] !== 'menunggu_nomor') {
            $pdo->rollBack();
            json_out(['ok' => false, 'pesan' => 'Surat tidak berada di antrean penomoran.'], 409);
        }

        $now   = new DateTimeImmutable();
        $tahun = (int)$now->format('Y');
        $bulan = (int)$now->format('n');

        if ($mode === 'otomatis') {
            // Naikkan counter secara atomik, lalu baca nilainya (baris sudah terkunci)
            $pdo->prepare(
                'INSERT INTO nomor_counter (tahun, terakhir) VALUES (?, 1)
                 ON DUPLICATE KEY UPDATE terakhir = terakhir + 1'
            )->execute([$tahun]);

            $st = $pdo->prepare('SELECT terakhir FROM nomor_counter WHERE tahun = ?');
            $st->execute([$tahun]);
            $urut        = (int)$st->fetchColumn();
            $nomorSurat  = format_nomor($urut, $bulan, $tahun);
            $nomorUrut   = $urut;
            $tahunNomor  = $tahun;
        } else {
            $nomorSurat = $nomorManual;
            $nomorUrut  = null;   // nomor khusus tidak memakai counter
            $tahunNomor = null;
        }

        $up = $pdo->prepare(
            "UPDATE surat_keluar
                SET nomor_surat = ?, nomor_urut = ?, tahun_nomor = ?,
                    status = 'terbit', diterbitkan_oleh = ?, terbit_at = NOW()
              WHERE id = ? AND status = 'menunggu_nomor'"
        );
        $up->execute([$nomorSurat, $nomorUrut, $tahunNomor, $user['id'], $id]);

        $pdo->commit();
        json_out(['ok' => true, 'pesan' => 'Surat berhasil diterbitkan.', 'nomor_surat' => $nomorSurat]);

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();   // counter ikut dibatalkan
        }
        if ($e->getCode() === '23000') { // duplicate key pada nomor_surat
            json_out(['ok' => false, 'pesan' => 'Nomor surat tersebut sudah dipakai.'], 409);
        }
        throw $e;
    }
}
