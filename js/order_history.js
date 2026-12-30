document.addEventListener("DOMContentLoaded", function () {

    const searchInput = document.getElementById("searchOrder");
    const statusFilter = document.getElementById("statusFilter");
    const sortSelect = document.getElementById("sortOrder");
    const tableBody = document.getElementById("orderTableBody");
    const noResults = document.getElementById("noResults");

    const modal = document.getElementById("orderModal");
    const closeModal = document.getElementById("closeModal");
    const modalDone = document.getElementById("modalDone");


    // Get all order rows
    function getRows() {
        return Array.from(
            tableBody.querySelectorAll(".order-row")
        );
    }


    // Search and filter orders
    function searchOrders() {

        const keyword = searchInput.value.trim().toLowerCase();
        const selectedStatus = statusFilter.value;

        let visibleCount = 0;

        getRows().forEach(function (row) {

            const orderID = row.dataset.orderId.toLowerCase();
            const orderStatus = row.dataset.status;

            const matchSearch = orderID.includes(keyword);

            const matchStatus =
                selectedStatus === "all" ||
                orderStatus === selectedStatus;

            if (matchSearch && matchStatus) {
                row.style.display = "";
                visibleCount++;
            } else {
                row.style.display = "none";
            }

        });

        noResults.hidden = visibleCount !== 0;

    }


    // Sort orders by date
    function sortOrders() {

        const rows = getRows();

        rows.sort(function (a, b) {

            const dateA = Number(a.dataset.date);
            const dateB = Number(b.dataset.date);

            if (sortSelect.value === "oldest") {
                return dateA - dateB;
            }

            return dateB - dateA;

        });

        rows.forEach(function (row) {
            tableBody.appendChild(row);
        });

        searchOrders();

    }


    // Search event
    searchInput.addEventListener("input", searchOrders);


    // Filter event
    statusFilter.addEventListener("change", searchOrders);


    // Sort event
    sortSelect.addEventListener("change", sortOrders);


    // Open order details modal
    tableBody.addEventListener("click", function (event) {

        const button = event.target.closest(".view-button");

        if (!button) {
            return;
        }

        document.getElementById("modalOrderID").textContent =
            button.dataset.id;

        document.getElementById("modalDate").textContent =
            button.dataset.date;

        document.getElementById("modalProducts").textContent =
            button.dataset.products;

        document.getElementById("modalCartons").textContent =
            button.dataset.cartons;

        document.getElementById("modalMethod").textContent =
            button.dataset.method;

        document.getElementById("modalCharge").textContent =
            "RM" + button.dataset.charge;

        document.getElementById("modalPrice").textContent =
            "RM" + button.dataset.price;

        document.getElementById("modalStatus").textContent =
            button.dataset.status;

        modal.classList.add("show");

    });


    // Close order details modal
    function hideModal() {
        modal.classList.remove("show");
    }

    closeModal.addEventListener("click", hideModal);
    modalDone.addEventListener("click", hideModal);


    // Close modal when clicking outside
    modal.addEventListener("click", function (event) {

        if (event.target === modal) {
            hideModal();
        }

    });


    // Close modal using Escape key
    document.addEventListener("keydown", function (event) {

        if (event.key === "Escape") {
            hideModal();
        }

    });

    // Profile dropdown
    const profileAvatar = document.getElementById("profileAvatar");
    const dropdownMenu = document.getElementById("dropdownMenu");

    if (profileAvatar && dropdownMenu) {

    profileAvatar.addEventListener("click", function (event) {
        event.stopPropagation();
        dropdownMenu.classList.toggle("show");
    });

    document.addEventListener("click", function (event) {
        if (!event.target.closest(".profile-dropdown")) {
            dropdownMenu.classList.remove("show");
        }
    });

}

    // Initialize icons
    if (window.lucide) {
        lucide.createIcons();
    }

});
