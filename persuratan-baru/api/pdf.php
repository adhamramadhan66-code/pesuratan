<?php
/**
 * Tampilkan PDF surat langsung di tab baru (seperti JDIH UNS), tanpa memaksa unduh.
 *   GET api/pdf.php?id=<id surat>
 * Server mengambil file dari Google Drive lalu menampilkannya "inline" supaya dibuka oleh penampil PDF peramban.
 * Hanya surat yang ada di database yang bisa diambil (bukan proxy bebas). Bila gagal, dialihkan ke penampil Drive.
 */
require __DIR__ . '/db.php';

$id = (int) ($_GET['id'] ?? 0);
$s = db()->prepare('SELECT judul, link_drive FROM surat WHERE id = ?');
$s->execute([$id]);
$r = $s->fetch();
if (!$r) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Surat tidak ditemukan.'); }

$link = (string) $r['link_drive'];
if ($link === '') { header('Location: arsip.php?aksi=file&id=' . $id); exit; }   // arsip lama di server

// Tanpa ?raw=1: tampilkan halaman pembungkus berisi PDF tertanam (seperti JDIH), supaya
// pengelola unduhan (mis. Free Download Manager) tidak mencegat file PDF mentah di tab.
if (!isset($_GET['raw'])) {
    header('Content-Type: text/html; charset=utf-8');
    $jdl = htmlspecialchars((string) $r['judul'], ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . $jdl . '</title><style>html,body{margin:0;height:100%;background:#323639}iframe{border:0;width:100%;height:100%;display:block}</style></head>'
       . '<body><iframe src="pdf.php?id=' . $id . '&amp;raw=1" title="' . $jdl . '"></iframe></body></html>';
    exit;
}

if (!preg_match('~/d/([A-Za-z0-9_-]{10,})~', $link, $m) && !preg_match('~[?&]id=([A-Za-z0-9_-]{10,})~', $link, $m)) { header('Location: ' . $link); exit; }
$fid = $m[1];
$cadangan = 'https://drive.google.com/file/d/' . $fid . '/view';

if (preg_match('~docs\.google\.com/(document|spreadsheets|presentation)/~', $link, $d)) {
    $dasar = 'https://docs.google.com/' . $d[1] . '/d/' . $fid;
    $url = $dasar . ($d[1] === 'presentation' ? '/export/pdf' : '/export?format=pdf');
    $cadangan = $dasar . '/preview';
} else {
    $url = 'https://drive.usercontent.google.com/download?id=' . $fid . '&export=download&confirm=t';
}

if (!function_exists('curl_init')) { header('Location: ' . $cadangan); exit; }

$nama = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $r['judul']);
$nama = trim($nama, '-') ?: 'surat';
$mulai = false; $tipe = '';
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 6, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_USERAGENT => 'Mozilla/5.0', CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$tipe) {
        if (stripos($h, 'HTTP/') === 0) $tipe = '';   // tiap pengalihan mengulang header
        if (stripos($h, 'content-type:') === 0) $tipe = strtolower(trim(substr($h, 13)));
        return strlen($h);
    },
    CURLOPT_WRITEFUNCTION => function ($c, $data) use (&$mulai, &$tipe, $nama) {
        if (!$mulai) {
            if ($tipe === '' || strpos($tipe, 'text/html') !== false) return -1;   // halaman galat/izin Drive, bukan file
            $mulai = true;
            header('Content-Type: ' . (strpos($tipe, 'pdf') !== false ? 'application/pdf' : $tipe));
            header('Content-Disposition: inline; filename="' . $nama . '.pdf"');
            header('Cache-Control: private, max-age=300');
            header('X-Content-Type-Options: nosniff');
        }
        echo $data;
        return strlen($data);
    },
]);
curl_exec($ch);
curl_close($ch);
if (!$mulai) { header('Location: ' . $cadangan); }
