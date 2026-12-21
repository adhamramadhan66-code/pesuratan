/* Navigasi atas (seperti situs JDIH UNS): logo + nama di kiri, menu berikon (menu aktif = kapsul biru muda),
   tombol Masuk / profil dan tombol tema di kanan. Disisipkan sebelum halaman digambar, jadi tanpa kedip.
   Dipasang di halaman: dashboard, upload_surat, data_surat. */
(function () {
    'use strict';
    var ic = function (d) { return '<svg class="tn-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; };
    var MENU = [
        { href: 'dashboard.html', teks: 'Beranda', ikon: '<path d="M3 11.2 12 3.5l9 7.7"/><path d="M5.5 9.6V20a1 1 0 0 0 1 1H10v-5.5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1V21h3.5a1 1 0 0 0 1-1V9.6"/>' },
        { href: 'data_surat.html', teks: 'Data Surat', ikon: '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>' },
        { href: 'jelajah.html', teks: 'Jelajah', ikon: '<circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/>' },
        { href: 'upload_surat.html', teks: 'Upload Surat', ikon: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>' }
    ];
    var ini = (location.pathname.split('/').pop() || 'dashboard.html').toLowerCase();
    if (ini === 'index.html') ini = 'dashboard.html';
    if (ini === 'surat.html') ini = 'data_surat.html';

    var masuk = false;
    try { var u = JSON.parse(sessionStorage.getItem('kampuslyCurrentUser') || 'null'); masuk = !!(u && u.email === 'admin@tsu.ac.id'); } catch (e) {}

    // Upload Surat hanya untuk admin: pengunjung tidak melihat menunya sama sekali
    MENU = MENU.filter(function (m) { return masuk || m.href !== 'upload_surat.html'; });

    var links = MENU.map(function (m) {
        return '<a class="tn-link' + (m.href === ini ? ' aktif' : '') + '" href="' + m.href + '"' + (m.href === ini ? ' aria-current="page"' : '') + '>' + ic(m.ikon) + '<span>' + m.teks + '</span></a>';
    }).join('');

    var kanan =
        (masuk
            ? '<span id="currentUserLabel" class="user-label">Admin TSU</span><img src="avatar-default.jpg" alt="Profil" class="profile-img">'
            : '<button type="button" class="tn-masuk" id="tnMasuk">' + ic('<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>') + '<span>Masuk</span></button>') +
        '<button class="btn-icon tn-tema" type="button" id="themeToggle" aria-label="Ganti tema gelap/terang" title="Ganti tema">' +
        '<svg class="theme-icon icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>' +
        '<svg class="theme-icon icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>' +
        '</button>';

    var el = document.createElement('header');
    el.className = 'topnav'; el.id = 'topNav';
    el.innerHTML =
        '<div class="tn-in">' +
        '<a class="tn-brand" href="dashboard.html" aria-label="JDTSU - Jaringan Dokumentasi TSU"><img src="logo-tsu.png" alt="" class="tn-logo"><span class="tn-nama"><b>JDTSU</b><small>Universitas Tiga Serangkai</small></span></a>' +
        '<button type="button" class="tn-burger" id="tnBurger" aria-label="Buka menu" aria-expanded="false" aria-controls="tnMenu"><span></span><span></span><span></span></button>' +
        '<nav class="tn-menu" id="tnMenu" aria-label="Menu utama">' + links + '</nav>' +
        '<div class="tn-kanan header-right">' + kanan + '</div>' +
        '</div>';
    document.body.insertBefore(el, document.body.firstChild);

    // Footer biru di akhir isi halaman (seperti JDIH): ringkasan, tautan, dan catatan
    var pasangFooter = function () {
        var main = document.querySelector('main.main-content'); if (!main || main.querySelector('.ft')) return;
        var f = document.createElement('footer'); f.className = 'ft';
        f.innerHTML =
            '<div class="ft-in"><div class="ft-grid">' +
            '<div class="ft-brand"><div class="ft-merk"><img src="logo-tsu.png" alt="" class="ft-logo"><div><b>Jaringan Dokumentasi TSU</b><span>Arsip dan data surat</span></div></div>' +
            '<p>Temukan surat dengan mudah dan cepat. Cari berdasarkan judul, jenis, atau tahun, lalu buka atau unduh langsung dari arsip Google Drive.</p></div>' +
            '<div><h4>Tautan</h4><ul><li><a href="dashboard.html">Beranda</a></li><li><a href="data_surat.html">Data Surat</a></li><li><a href="jelajah.html">Jelajah per jenis</a></li><li><a href="jelajah.html?tab=tahun">Jelajah per tahun</a></li></ul></div>' +
            '<div><h4>Akses</h4><p>Siapa saja dapat melihat dan mengunduh surat. Mengunggah, mengganti, dan menghapus surat hanya dapat dilakukan admin.</p></div>' +
            '</div><p class="ft-catatan">Dokumen di sini adalah salinan untuk keperluan informasi. Rujukan resmi adalah naskah asli yang ditandatangani.</p>' +
            '<div class="ft-bawah">&copy; ' + new Date().getFullYear() + ' Jaringan Dokumentasi TSU. Hak cipta dilindungi.</div></div>';
        main.appendChild(f);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', pasangFooter); else pasangFooter();

    var burger = el.querySelector('#tnBurger');
    var tutup = function () { el.classList.remove('buka'); burger.setAttribute('aria-expanded', 'false'); burger.setAttribute('aria-label', 'Buka menu'); };
    burger.addEventListener('click', function () {
        var b = el.classList.toggle('buka');
        burger.setAttribute('aria-expanded', String(b)); burger.setAttribute('aria-label', b ? 'Tutup menu' : 'Buka menu');
    });
    document.addEventListener('click', function (e) { if (!el.contains(e.target)) tutup(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(); });
    window.addEventListener('resize', function () { if (window.innerWidth > 820) tutup(); });
})();
