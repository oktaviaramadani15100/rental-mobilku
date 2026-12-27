
document.addEventListener("DOMContentLoaded", function () {

    // =====================================
    // DATA KENDARAAN DARI DATABASE
    // =====================================

    let current = 0;
    let filteredFleet = fleet.map((_, index) => index);

    const featuredImage = document.getElementById("featuredImage");
    const thumbnails = document.querySelectorAll(".car-thumb");
    const filters = document.querySelectorAll(".filter");


    function showCar(index) {

        if (filteredFleet.length === 0) return;

        current = (index + filteredFleet.length) % filteredFleet.length;

        const carIndex = filteredFleet[current];
        const car = fleet[carIndex];

        document.getElementById("featuredName").textContent =
            car.nama_kendaraan;

        document.getElementById("featuredCategory").textContent =
            car.nama_jenis;

        document.getElementById("featuredDescription").textContent =
            car.deskripsi || "Kendaraan pilihan RentalKu.";

        document.getElementById("featuredPrice").innerHTML =
            "Rp " + Number(car.harga_sewa_per_hari).toLocaleString("id-ID") +
            ' <small>/ hari</small>';

        document.getElementById("featuredStatus").innerHTML =
            "<i></i>" + car.status_kendaraan.toUpperCase();

        featuredImage.src = "../" + car.foto;

        featuredImage.alt = car.nama_kendaraan;

        // Link detail kendaraan
        document.getElementById("detailCar").href =
            "kendaraan.php?id=" + car.id_kendaraan;

        // Link booking kendaraan
        document.getElementById("bookingCar").href =
            isLogin
                ? "booking.php?id=" + car.id_kendaraan
                : "login.php";

        // Thumbnail aktif
        thumbnails.forEach((thumb, i) => {
            thumb.classList.toggle("active", i === carIndex);
        });
    }

    // =====================================
    // TOMBOL SEBELUMNYA DAN BERIKUTNYA
    // =====================================

    const prevButton = document.getElementById("prevCar");
    const nextButton = document.getElementById("nextCar");

    if (prevButton) {
        prevButton.addEventListener("click", function () {
            showCar(current - 1);
        });
    }

    if (nextButton) {
        nextButton.addEventListener("click", function () {
            showCar(current + 1);
        });
    }

    // =====================================
    // KLIK THUMBNAIL
    // =====================================

    thumbnails.forEach((thumb, index) => {

        thumb.addEventListener("click", function () {

            const posisi = filteredFleet.indexOf(index);

            if (posisi !== -1) {
                showCar(posisi);
            }

        });

    });

    // =====================================
    // FILTER KATEGORI DARI DATABASE
    // =====================================

    filters.forEach(button => {

        button.addEventListener("click", function () {

            filters.forEach(item => item.classList.remove("active"));

            button.classList.add("active");

            const category = button.dataset.filter;

            filteredFleet = fleet
                .map((car, index) => ({ car, index }))
                .filter(item =>
                    category === "Semua" ||
                    item.car.nama_jenis === category
                )
                .map(item => item.index);

            // Sembunyikan thumbnail yang tidak sesuai kategori
            thumbnails.forEach((thumb, index) => {

                thumb.style.display =
                    filteredFleet.includes(index) ? "" : "none";

            });

            current = 0;

            if (filteredFleet.length > 0) {
                showCar(0);
            } else {
                document.getElementById("featuredName").textContent =
                    "Belum Ada Kendaraan";

                document.getElementById("featuredCategory").textContent = "";

                document.getElementById("featuredDescription").textContent =
                    "Belum ada kendaraan pada kategori ini.";

                document.getElementById("featuredPrice").textContent = "";

                featuredImage.src = getFotoKendaraan(car.foto);

                document.getElementById("detailCar").href = "#";
                document.getElementById("bookingCar").href = "#";
            }

        });

    });

    // Tampilkan kendaraan pertama
    if (fleet.length > 0) {
        showCar(0);
    }

    // =====================================
    // MENU NAVBAR MOBILE
    // =====================================

    const menuToggle = document.getElementById("menuToggle");
    const mainNav = document.getElementById("mainNav");

    if (menuToggle && mainNav) {

        menuToggle.addEventListener("click", function () {
            mainNav.classList.toggle("open");
        });

        document.querySelectorAll(".main-nav a").forEach(link => {

            link.addEventListener("click", function () {
                mainNav.classList.remove("open");
            });

        });

    }

    // =====================================
    // ANIMASI STATISTIK
    // =====================================

    const counters = document.querySelectorAll(".count");

    counters.forEach(counter => {

        const target = parseInt(counter.dataset.target, 10) || 0;
        const duration = 2000;
        const startTime = performance.now();

        function updateCount(currentTime) {

            const progress = Math.min(
                (currentTime - startTime) / duration,
                1
            );

            const easeOut = 1 - Math.pow(1 - progress, 4);

            const value = Math.floor(easeOut * target);

            counter.textContent = value.toLocaleString("id-ID");

            if (progress < 1) {
                requestAnimationFrame(updateCount);
            } else {
                counter.textContent = target.toLocaleString("id-ID");
            }

        }

        requestAnimationFrame(updateCount);

    });

    function getFotoKendaraan(foto) {
        if (!foto) {
            return "https://placehold.co/1000x600?text=Foto+Kendaraan";
        }

        foto = String(foto).replace(/\\/g, "/").replace(/^\/+/, "");

        if (/^https?:\/\//i.test(foto)) {
            return foto;
        }

        if (foto.startsWith("uploads/")) {
            return "../" + foto;
        }

        return "../uploads/kendaraan/" + foto;
    }

});
