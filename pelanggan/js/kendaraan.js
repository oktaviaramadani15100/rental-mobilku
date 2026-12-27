
document.addEventListener("DOMContentLoaded", function () {

    const searchInput = document.getElementById("vehicleSearch");
    const categorySelect = document.getElementById("vehicleCategory");
    const vehicleCards = document.querySelectorAll(".customer-card");
    const emptyMessage = document.getElementById("emptyVehicle");

    function filterVehicles() {

        const keyword = searchInput.value.toLowerCase().trim();
        const category = categorySelect.value;

        let visibleCount = 0;

        vehicleCards.forEach(card => {

            const name = card.dataset.name || "";
            const vehicleCategory = card.dataset.category || "";

            const matchesName = name.includes(keyword);

            const matchesCategory =
                category === "Semua" || vehicleCategory === category;

            if (matchesName && matchesCategory) {
                card.style.display = "";
                visibleCount++;
            } else {
                card.style.display = "none";
            }

        });

        if (emptyMessage) {
            emptyMessage.style.display =
                visibleCount === 0 ? "block" : "none";
        }

    }

    if (searchInput) {
        searchInput.addEventListener("input", filterVehicles);
    }

    if (categorySelect) {
        categorySelect.addEventListener("change", filterVehicles);
    }

    // Menu navbar mobile
    const menuToggle = document.getElementById("menuToggle");
    const mainNav = document.getElementById("mainNav");

    if (menuToggle && mainNav) {

        menuToggle.addEventListener("click", function () {
            mainNav.classList.toggle("open");
        });

        mainNav.querySelectorAll("a").forEach(link => {
            link.addEventListener("click", function () {
                mainNav.classList.remove("open");
            });
        });

    }

});
