<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AquaTrack - Order History</title>
    <link rel="stylesheet" href="../css/style.css">

    <style>
        /* Profile Dropdown */
        .profile-dropdown {
            position: relative;
        }

        .profile-dropdown .avatar {
            cursor: pointer;
            border: none;
            font: inherit;
        }

        .dropdown-menu {
            display: none;
            position: absolute;
            top: 55px;
            right: 0;
            min-width: 160px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.12);
            z-index: 1000;
            overflow: hidden;
        }

        .dropdown-menu.show {
            display: block;
        }

        .dropdown-menu a {
            display: block;
            padding: 12px 16px;
            color: #333;
            text-decoration: none;
            font-size: 14px;
        }

        .dropdown-menu a:hover {
            background: #f1f7f8;
        }

        /* Sidebar Logout Position */
        .sidebar {
            display: flex;
            flex-direction: column;
        }

        .sidebar-bottom {
            margin-top: auto;
        }

        .sidebar-bottom a {
            display: block;
            padding: 12px 10px;
            color: inherit;
            text-decoration: none;
            font-size: 13px;
            border-radius: 8px;
        }

        .sidebar-bottom a:hover {
            background: #155477;
        }
    </style>
</head>

<body>

    <div class="dashboard">

        <!-- Sidebar -->
        <aside class="sidebar">

            <div class="logo">
                <div class="logo-icon">💧</div>
                <h2>AQUATRACK</h2>
            </div>

            <p class="sidebar-label">CUSTOMER</p>

            <nav>
                <a href="customer-dashboard.html">▦ Dashboard</a>
                <a href="#">⬡ Catalog</a>
                <a href="#">＋ Place Order</a>
                <a href="#">♧ Track Order</a>
                <a href="order-history.html" class="active">◷ History</a>
                <a href="#">▤ Support</a>
                <a href="#">♙ Profile</a>
            </nav>

            <!-- Logout at Bottom of Sidebar -->
            <div class="sidebar-bottom">
                <a href="login.html" onclick="return confirmLogout()">
                    ↪ &nbsp; Log Out
                </a>
            </div>

        </aside>


        <!-- Main Content -->
        <main class="main-content">

            <!-- Top Navigation -->
            <header class="topbar">

                <div class="search">⌕ &nbsp; Search</div>

                <div class="user-info">
                    <span>♧</span>

                    <div class="profile-dropdown">

                        <button type="button" class="avatar"
                            onclick="toggleDropdown()">NA</button>

                        <div class="dropdown-menu" id="dropdownMenu">
                            <a href="#">My Profile</a>
                        </div>

                    </div>
                </div>

            </header>


            <section class="content">

                <div class="history-heading">
                    <p class="eyebrow">YOUR ORDERS</p>
                    <h1>Order History</h1>
                </div>


                <!-- Search and Filter -->
                <div class="history-filters">

                    <input
                        type="text"
                        id="orderSearch"
                        placeholder="⌕  Search Order ID">

                    <select id="statusFilter">
                        <option value="all">All statuses</option>
                        <option value="Pending">Pending</option>
                        <option value="Processing">Processing</option>
                        <option value="In Transit">In Transit</option>
                        <option value="Delivered">Delivered</option>
                    </select>

                    <select id="sortOrder">
                        <option value="newest">Newest first</option>
                        <option value="oldest">Oldest first</option>
                    </select>

                </div>


                <!-- Order History Table -->
                <div class="history-table-container">

                    <table class="history-table">

                        <thead>
                            <tr>
                                <th>ORDER ID</th>
                                <th>DATE</th>
                                <th>PRODUCT DETAILS</th>
                                <th>TOTAL</th>
                                <th>STATUS</th>
                            </tr>
                        </thead>

                        <tbody id="orderTable">

                            <tr>
                                <td>AQT-240518</td>
                                <td>18 May 2025</td>
                                <td>500ml Water Carton</td>
                                <td>RM 339.30</td>
                                <td>
                                    <span class="history-status transit">
                                        In Transit
                                    </span>
                                </td>
                            </tr>

                            <tr>
                                <td>AQT-240512</td>
                                <td>12 May 2025</td>
                                <td>500ml Water Carton</td>
                                <td>RM 151.20</td>
                                <td>
                                    <span class="history-status delivered">
                                        Delivered
                                    </span>
                                </td>
                            </tr>

                            <tr>
                                <td>AQT-240507</td>
                                <td>7 May 2025</td>
                                <td>1500ml Water Carton</td>
                                <td>RM 540.00</td>
                                <td>
                                    <span class="history-status processing">
                                        Processing
                                    </span>
                                </td>
                            </tr>

                            <tr>
                                <td>AQT-240501</td>
                                <td>1 May 2025</td>
                                <td>500ml Water Carton</td>
                                <td>RM 340.20</td>
                                <td>
                                    <span class="history-status pending">
                                        Pending
                                    </span>
                                </td>
                            </tr>

                        </tbody>

                    </table>

                    <p id="noOrders" class="no-orders" style="display:none;">
                        No orders found.
                    </p>

                </div>

            </section>

        </main>

    </div>


    <script>
        // Profile Dropdown
        function toggleDropdown() {
            document.getElementById("dropdownMenu").classList.toggle("show");
        }


        // Logout Confirmation
        function confirmLogout() {
            return confirm("Are you sure you want to log out?");
        }


        // Close Dropdown When Clicking Outside
        window.addEventListener("click", function(event) {

            if (!event.target.closest(".profile-dropdown")) {
                document.getElementById("dropdownMenu").classList.remove("show");
            }

        });


        // Search, Filter and Sort
        const searchInput = document.getElementById("orderSearch");
        const statusFilter = document.getElementById("statusFilter");
        const sortOrder = document.getElementById("sortOrder");
        const orderTable = document.getElementById("orderTable");
        const noOrders = document.getElementById("noOrders");


        // Filter Orders
        function filterOrders() {

            const searchValue = searchInput.value.toLowerCase();
            const selectedStatus = statusFilter.value;

            const rows = Array.from(orderTable.querySelectorAll("tr"));

            rows.forEach(row => {

                const orderID = row.cells[0].textContent.toLowerCase();
                const status = row.cells[4].textContent.trim();

                const matchesSearch = orderID.includes(searchValue);

                const matchesStatus =
                    selectedStatus === "all" || status === selectedStatus;

                row.style.display =
                    matchesSearch && matchesStatus ? "" : "none";

            });

            const visibleRows = rows.filter(
                row => row.style.display !== "none"
            );

            noOrders.style.display =
                visibleRows.length === 0 ? "block" : "none";

        }


        // Sort Orders
        function sortOrders() {

            const rows = Array.from(orderTable.querySelectorAll("tr"));

            rows.sort((a, b) => {

                const dateA = new Date(a.cells[1].textContent);
                const dateB = new Date(b.cells[1].textContent);

                return sortOrder.value === "newest" ?
                    dateB - dateA :
                    dateA - dateB;

            });

            rows.forEach(row => orderTable.appendChild(row));

            filterOrders();

        }


        // Event Listeners
        searchInput.addEventListener("input", filterOrders);

        statusFilter.addEventListener("change", filterOrders);

        sortOrder.addEventListener("change", sortOrders);
    </script>

</body>

</html>