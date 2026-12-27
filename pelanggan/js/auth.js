
(function () {

    const STORAGE_KEY = 'rentalku_demo_user';

    const protectedPages = [
        'booking.html',
        'booking-saya.html',
        'transaksi.html',
        'pengembalian.html',
        'pembayaran.html',
        'denda.html',
        'riwayat.html',
        'profil.html'
    ];

    function isLoggedIn() {
        try {
            const user = JSON.parse(
                sessionStorage.getItem(STORAGE_KEY)
            );

            return user && user.email === 'pelanggan@rentalku.com';

        } catch (error) {
            return false;
        }
    }

    function logout() {
        sessionStorage.removeItem(STORAGE_KEY);
        window.location.href = 'index.html';
    }

    document.addEventListener('DOMContentLoaded', function () {

        const page = window.location.pathname.split('/').pop()
            || 'index.html';

        // Cek halaman yang membutuhkan login
        if (protectedPages.includes(page) && !isLoggedIn()) {
            window.location.replace(
                'login.html?next=' + encodeURIComponent(page)
            );
            return;
        }

        const nav = document.getElementById('mainNav');
        const actions = document.querySelector('.nav-actions');

        // Ubah navbar ketika sudah login
        if (isLoggedIn()) {

            if (nav) {
                nav.innerHTML = `
                    <a href="index.html">Beranda</a>
                    <a href="kendaraan.html">Kendaraan</a>
                    <a href="booking.html">Booking</a>
                    <a href="transaksi.html">Transaksi</a>
                    <a href="riwayat.html">Riwayat Rental</a>
                    <a href="profil.html">Profil Saya</a>
                `;
            }

            if (actions) {
                actions.innerHTML = `
                    <span class="login-link">Pelanggan</span>
                    <a class="btn btn-small"
                       href="#"
                       data-logout>
                       Keluar ↗
                    </a>
                `;
            }
        }

        // Tombol logout
        document.querySelectorAll('[data-logout]')
            .forEach(function (button) {

                button.addEventListener('click', function (event) {
                    event.preventDefault();
                    logout();
                });

            });

    });

    window.RentalKuAuth = {
        isLoggedIn,
        logout
    };

})();
