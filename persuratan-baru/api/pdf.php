<?php
/**
 * Tampilkan PDF surat langsung di tab baru (seperti JDIH UNS), tanpa memaksa unduh.
 *   GET api/pdf.php?k=<kode acak surat>
 * Server mengambil file dari Google Drive lalu menampilkannya "inline" supaya dibuka oleh penampil PDF peramban.
 * Hanya surat yang ada di database yang bisa diambil (bukan proxy bebas). Bila gagal, dialihkan ke penampil Drive.
 */
require __DIR__ . '/db.php';

$kd = (string) ($_GET['k'] ?? '');
$s = db()->prepare('SELECT id, judul, link_drive FROM surat WHERE kode = ? AND kode <> \'\'');
$s->execute([$kd]);
$r = $s->fetch();
if (!$r) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Surat tidak ditemukan.'); }

$link = (string) $r['link_drive'];
if ($link === '') { header('Location: arsip.php?aksi=file&k=' . rawurlencode($kd)); exit; }   // arsip lama di server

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

// Tanpa ?raw=1: halaman penampil. PDF digambar sendiri lewat PDF.js (fetch + canvas), seperti JDIH,
// sehingga pengelola unduhan (mis. Free Download Manager) tidak mencegatnya sebagai file PDF.
if (!isset($_GET['raw'])) {
    header('Content-Type: text/html; charset=utf-8');
    $jdl = htmlspecialchars((string) $r['judul'], ENT_QUOTES, 'UTF-8');
    $raw = json_encode('pdf.php?k=' . rawurlencode($kd) . '&raw=1');
    $cad = json_encode($cadangan);
    $bar = isset($_GET['embed']) ? '' : '<div id="bar">' . $jdl . '</div>';
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $jdl . '</title>'
       . '<style>html,body{margin:0;background:#525659;font-family:system-ui,sans-serif}#bar{position:sticky;top:0;z-index:2;background:#323639;color:#fff;padding:10px 16px;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
       . '#st{color:#fff;text-align:center;padding:40px 16px}#st a{color:#8ab4f8}#hal{display:flex;flex-direction:column;align-items:center;gap:10px;padding:12px 8px}canvas{background:#fff;box-shadow:0 2px 8px rgba(0,0,0,.4);max-width:100%}</style></head>'
       . '<body>' . $bar . '<div id="st">Memuat dokumen…</div><div id="hal"></div>'
       . '<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>'
       . '<script>(async()=>{const box=document.getElementById("hal"),st=document.getElementById("st");'
       . 'try{pdfjsLib.GlobalWorkerOptions.workerSrc="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js";'
       . 'const res=await fetch(' . $raw . ',{credentials:"same-origin"});if(!res.ok)throw 0;'
       . 'const pdf=await pdfjsLib.getDocument({data:await res.arrayBuffer()}).promise;'
       . 'const w=Math.min(box.clientWidth-16,1000),d=window.devicePixelRatio||1;'
       . 'const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){io.unobserve(e.target);e.target.__r();}}),{rootMargin:"800px"});'
       . 'for(let i=1;i<=pdf.numPages;i++){const p=await pdf.getPage(i),sc=w/p.getViewport({scale:1}).width,v=p.getViewport({scale:sc*d}),c=document.createElement("canvas");'
       . 'c.style.width=w+"px";c.style.height=(v.height/d)+"px";c.__r=()=>{c.width=v.width;c.height=v.height;p.render({canvasContext:c.getContext("2d"),viewport:v});};box.appendChild(c);io.observe(c);if(i===1)st.remove();}'
       . '}catch(e){st.innerHTML="Tidak bisa menampilkan PDF di sini. <a target=\"_blank\" href=\""+' . $cad . '+"\">Buka di Google Drive</a>";}})();</script></body></html>';
    exit;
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
