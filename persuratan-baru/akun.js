/* Akun demo prototipe (tanpa server). Dipakai oleh nav.js, app.js, dan login-modal.js.
   Untuk menambah akun, tambahkan satu baris di daftar AKUN. */
(function () {
    'use strict';
    var KEY = 'kampuslyCurrentUser';
    var AKUN = [
        { email: 'admin@tsu.ac.id', password: 'tsu12345',  name: 'Admin TSU', role: 'admin' },
        { email: 'user@tsu.ac.id',  password: 'user12345', name: 'User TSU',  role: 'user' }
    ];
    function cari(email) {
        email = String(email || '').trim().toLowerCase();
        for (var i = 0; i < AKUN.length; i++) if (AKUN[i].email === email) return AKUN[i];
        return null;
    }
    window.AkunDemo = {
        key: KEY,
        daftar: AKUN,
        cari: cari,
        /* Sesi login saat ini ({email, name, role}) atau null bila belum login. */
        sesi: function () {
            try {
                var u = JSON.parse(sessionStorage.getItem(KEY) || 'null');
                var a = u && cari(u.email);
                return a ? { email: a.email, name: a.name, role: a.role } : null;
            } catch (e) { return null; }
        }
    };
})();
