
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('loginForm');

    if (!form) return;

    const emailInput = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const message = document.getElementById('loginMessage');

    const params = new URLSearchParams(window.location.search);
    const nextPage = params.get('next');

    const allowedNext = [
        'booking.html',
        'booking-saya.html',
        'transaksi.html',
        'pengembalian.html',
        'pembayaran.html',
        'denda.html',
        'riwayat.html',
        'profil.html'
    ];

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        const email = emailInput.value.trim().toLowerCase();
        const password = passwordInput.value;

        if (
            email === 'pelanggan@rentalku.com' &&
            password === 'pelanggan123'
        ) {
            sessionStorage.setItem(
                'rentalku_demo_user',
                JSON.stringify({
                    email: email,
                    nama: 'Pelanggan Demo'
                })
            );

            message.textContent = 'Login berhasil!';

            window.location.href = allowedNext.includes(nextPage)
                ? nextPage
                : 'booking-saya.html';

        } else {
            message.textContent =
                'Email atau password yang kamu masukkan salah!';

            passwordInput.value = '';
            passwordInput.focus();
        }
    });
});
