document.addEventListener("DOMContentLoaded", function () {

    // Profile Dropdown
    const profileDropdown = document.querySelector(".profile-dropdown");
    const dropdownMenu = document.getElementById("dropdownMenu");

    if (profileDropdown && dropdownMenu) {

        const avatar = profileDropdown.querySelector(".avatar");

        avatar.addEventListener("click", function (event) {
            event.stopPropagation();
            dropdownMenu.classList.toggle("show");
        });

        document.addEventListener("click", function (event) {
            if (!event.target.closest(".profile-dropdown")) {
                dropdownMenu.classList.remove("show");
            }
        });
    }

    // Logout Confirmation
    const logoutLink = document.querySelector(".sidebar-bottom a");

    if (logoutLink) {
        logoutLink.addEventListener("click", function (event) {
            const confirmLogout = confirm("Are you sure you want to log out?");

            if (!confirmLogout) {
                event.preventDefault();
            }
        });
    }

});