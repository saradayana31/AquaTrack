<?php
session_start();
require_once '../db_connect.php';

// Customer login verification
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'customer'
) {
    header("Location: ../login.php");
    exit();
}

$customerID = $_SESSION['user_id'];
$customerName = $_SESSION['user_name'] ?? 'Customer';
$initials = strtoupper(substr($customerName, 0, 2));

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Retrieve customer order history
$orders = [];

$sql = "
    SELECT
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge,
        COALESCE(SUM(od.Quantity), 0) AS TotalCartons,
        GROUP_CONCAT(
            DISTINCT CONCAT(p.BottleSize, 'ml x ', od.Quantity)
            SEPARATOR ', '
        ) AS ProductDetails
    FROM `order` o
    LEFT JOIN order_details od ON o.OrderID = od.OrderID
    LEFT JOIN product p ON od.ProductID = p.ProductID
    WHERE o.CustomerID = ?
    GROUP BY
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge
    ORDER BY o.OrderDate DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $customerID);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}

$stmt->close();

function statusClass($status)
{
    $status = strtolower(trim((string)$status));

    if (in_array($status, ['delivered', 'completed'], true)) {
        return 'delivered';
    }

    if (in_array($status, [
        'in transit',
        'transit',
        'out for delivery',
        'shipped'
    ], true)) {
        return 'transit';
    }

    if ($status === 'pending') {
        return 'pending';
    }

    return 'processing';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>AquaTrack | Order History</title>

    <style>
        /* GENERAL */

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f3f8fb;
            color: #17384e;
        }

        a {
            text-decoration: none;
        }

        /* MAIN LAYOUT */

        .dashboard {
            display: flex;
            min-height: 100vh;
        }

        /* SIDEBAR */

        .sidebar {
            width: 205px;
            min-width: 205px;
            min-height: 100vh;
            background: #073451;
            color: white;
            padding: 22px 15px;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
        }

        /* AQUATRACK LOGO - SAME AS TRACK ORDER */

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 40px;
        }

        .logo-icon {
            width: 38px;
            height: 38px;
            background: #078dcc;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .logo-icon svg {
            width: 25px;
            height: 25px;
        }

        .logo-text h2 {
            font-size: 11px;
            letter-spacing: 1px;
            color: white;
        }

        .logo-text h2 span {
            color: #38bdf0;
        }

        .logo-text p {
            font-size: 6px;
            letter-spacing: 1.3px;
            color: #b6d8e8;
            margin-top: 4px;
        }

        .sidebar-label {
            color: #8bb9ce;
            font-size: 8px;
            letter-spacing: 1px;
            margin: 0 0 13px 5px;
        }

        .sidebar nav {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .sidebar nav a {
            color: #d0e2eb;
            padding: 11px 10px;
            border-radius: 7px;
            font-size: 11px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .sidebar nav a:hover,
        .sidebar nav a.active {
            background: #124d70;
            color: white;
        }

        .sidebar nav a.active {
            border-left: 3px solid #18b9eb;
        }

        .nav-icon {
            width: 15px;
            text-align: center;
            font-size: 14px;
        }

        .sidebar-bottom {
            margin-top: auto;
        }

        .support-card {
            background: #104765;
            border-radius: 9px;
            padding: 12px;
            margin-bottom: 15px;
        }

        .support-icon {
            font-size: 14px;
            color: #91def5;
            margin-bottom: 8px;
        }

        .support-card h4 {
            font-size: 9px;
            margin-bottom: 5px;
        }

        .support-card p {
            font-size: 8px;
            color: #b7d1df;
        }

        .support-card a {
            display: inline-block;
            color: #8dddf5;
            font-size: 8px;
            margin-top: 8px;
        }

        .logout-link {
            display: block;
            color: #c8dce6;
            font-size: 10px;
            padding: 6px;
        }

        /* MAIN CONTENT */

        .main-content {
            flex: 1;
            min-width: 0;
        }

        /* TOPBAR */

        .topbar {
            height: 60px;
            background: white;
            border-bottom: 1px solid #e7eef2;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 25px;
        }

        .search {
            display: flex;
            align-items: center;
            gap: 9px;
            color: #91a4af;
        }

        .search span {
            font-size: 17px;
        }

        .search input {
            border: none;
            outline: none;
            font-size: 10px;
            width: 200px;
        }

        /* PROFILE AND NOTIFICATION */

        .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .notification-button {
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            background: transparent;
            color: #8299a7;
            cursor: pointer;
            padding: 5px;
        }

        .notification-button:hover {
            color: #078dcc;
        }

        .profile-dropdown {
            position: relative;
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #e2f5fa;
            color: #078bc4;
            display: grid;
            place-items: center;
            font-size: 13px;
            font-weight: bold;
            border: none;
            cursor: pointer;
        }

        .profile-details {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .profile-details strong {
            font-size: 12px;
            color: #35546a;
        }

        .profile-details span {
            font-size: 10px;
            color: #9aaab3;
        }

        .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: calc(100% + 9px);
            min-width: 140px;
            background: white;
            border-radius: 8px;
            border: 1px solid #e8eff2;
            box-shadow: 0 8px 24px rgba(21, 54, 76, 0.12);
            z-index: 20;
            overflow: hidden;
        }

        .dropdown-menu.show {
            display: block;
        }

        .dropdown-menu a {
            display: block;
            padding: 11px 13px;
            color: #34556a;
            font-size: 10px;
        }

        .dropdown-menu a:hover {
            background: #f1f8fb;
        }

        /* PAGE CONTENT */

        .content {
            padding: 30px;
            max-width: 1400px;
            margin: auto;
        }

        .page-heading {
            margin-bottom: 20px;
        }

        .eyebrow {
            color: #2886aa;
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 1.4px;
            margin-bottom: 8px;
        }

        .page-heading h1 {
            font-size: 24px;
            font-weight: 500;
            color: #15384f;
        }

        .page-heading p {
            font-size: 10px;
            color: #91a2ac;
            margin-top: 7px;
        }

        /* ORDER HISTORY CARD */

        .order-card {
            background: white;
            border: 1px solid #edf2f5;
            border-radius: 12px;
            padding: 17px;
            box-shadow: 0 5px 18px rgba(26, 75, 99, 0.05);
        }

        /* SEARCH AND FILTER */

        .table-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .order-search {
            display: flex;
            align-items: center;
            gap: 9px;
            color: #91a4af;
            padding: 0 10px;
            height: 38px;
            border: 1px solid #e5ebef;
            border-radius: 7px;
            flex: 1;
        }

        .order-search input {
            border: none;
            outline: none;
            width: 100%;
            font-size: 10px;
            color: #34546a;
        }

        .toolbar-right {
            display: flex;
            gap: 10px;
        }

        .toolbar-right select {
            height: 38px;
            border: 1px solid #e5ebef;
            border-radius: 7px;
            background: white;
            color: #526c7b;
            padding: 0 9px;
            font-size: 10px;
            outline: none;
            cursor: pointer;
        }

        /* TABLE */

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .order-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            min-width: 650px;
        }

        .order-table th {
            color: #91a2ac;
            font-size: 8px;
            font-weight: 600;
            letter-spacing: .5px;
            padding: 12px 9px;
            border-bottom: 1px solid #edf1f3;
        }

        .order-table td {
            color: #617c8b;
            font-size: 9px;
            padding: 16px 9px;
            border-bottom: 1px solid #f0f3f5;
        }

        .order-table tr:last-child td {
            border-bottom: none;
        }

        .order-id {
            color: #35566b !important;
            font-weight: bold;
        }

        .product-details {
            max-width: 150px;
        }

        .price {
            color: #34546a !important;
            font-weight: bold;
        }

        /* STATUS */

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 9px;
            border-radius: 14px;
            font-size: 8px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status-dot {
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: currentColor;
        }

        .status-badge.pending {
            background: #fff5dc;
            color: #b08b43;
        }

        .status-badge.transit {
            background: #fff0df;
            color: #c28b4b;
        }

        .status-badge.delivered {
            background: #e5f7ef;
            color: #389879;
        }

        .status-badge.processing {
            background: #e8f4fa;
            color: #397ea2;
        }

        /* VIEW BUTTON */

        .view-button {
            border: none;
            background: transparent;
            color: #438eac;
            font-size: 9px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .view-button:hover {
            color: #078dcc;
        }

        .view-button svg {
            width: 13px;
            height: 13px;
        }

        /* EMPTY STATE */

        .empty-message {
            text-align: center;
            padding: 35px 10px !important;
            color: #90a3ad !important;
        }

        .empty-message strong {
            display: block;
            margin: 8px 0 5px;
        }

        .empty-message span {
            font-size: 9px;
        }

        .no-results {
            text-align: center;
            padding: 25px;
            color: #91a2ac;
            font-size: 10px;
        }

        /* MODAL */

        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(9, 37, 55, .45);
            z-index: 100;
            align-items: center;
            justify-content: center;
            padding: 15px;
        }

        .modal-overlay.show {
            display: flex;
        }

        .modal-box {
            background: white;
            width: 100%;
            max-width: 420px;
            border-radius: 12px;
            padding: 23px;
            box-shadow: 0 15px 45px rgba(0, 0, 0, .15);
        }

        .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .modal-header h2 {
            font-size: 17px;
            color: #17384e;
        }

        .close-modal {
            border: none;
            background: #f1f6f8;
            width: 27px;
            height: 27px;
            border-radius: 50%;
            cursor: pointer;
            color: #526c7b;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .close-modal svg {
            width: 15px;
            height: 15px;
        }

        .detail-item {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 11px 0;
            border-bottom: 1px solid #edf2f5;
            font-size: 10px;
        }

        .detail-item span {
            color: #8a9da8;
        }

        .detail-item strong {
            color: #34546a;
            text-align: right;
        }

        .done-button {
            display: block;
            margin: 18px 0 0 auto;
            background: #078dcc;
            border: none;
            color: white;
            padding: 9px 16px;
            border-radius: 7px;
            font-size: 10px;
            cursor: pointer;
        }

        /* RESPONSIVE */

        @media (max-width: 850px) {
            .sidebar {
                width: 170px;
                min-width: 170px;
            }

            .content {
                padding: 22px 16px;
            }

            .table-toolbar {
                flex-direction: column;
                align-items: stretch;
            }

            .toolbar-right {
                justify-content: flex-end;
            }
        }

        @media (max-width: 600px) {
            .sidebar {
                width: 62px;
                min-width: 62px;
                padding: 14px 6px;
            }

            .logo-text,
            .sidebar-label,
            .support-card,
            .logout-link {
                display: none;
            }

            .sidebar nav a {
                font-size: 0;
                justify-content: center;
            }

            .content {
                padding: 18px 12px;
            }

            .page-heading h1 {
                font-size: 20px;
            }

            .profile-details {
                display: none;
            }

            .avatar {
                width: 36px;
                height: 36px;
            }

            .table-toolbar {
                align-items: stretch;
            }

            .toolbar-right {
                flex-wrap: wrap;
            }
        }
    </style>
</head>

<body>

    <div class="dashboard">

        <!-- SIDEBAR -->

        <aside class="sidebar">

            <div class="logo">

                <div class="logo-icon">
                    <svg viewBox="0 0 40 40" aria-hidden="true">
                        <defs>
                            <linearGradient id="waterGradient"
                                x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#ffffff" />
                                <stop offset="100%" stop-color="#72dfff" />
                            </linearGradient>
                        </defs>

                        <path
                            d="M20 3 C16 11 8 19 8 25
                        C8 32 13 37 20 37
                        C27 37 32 32 32 25
                        C32 19 24 11 20 3Z"
                            fill="url(#waterGradient)" />
                    </svg>
                </div>

                <div class="logo-text">
                    <h2><span>AQUA</span>TRACK</h2>
                    <p>SUPPLY &amp; DELIVERY</p>
                </div>

            </div>

            <p class="sidebar-label">CUSTOMER PORTAL</p>

            <nav>

                <a href="customer-dashboard.php">
                    <span class="nav-icon">▦</span>
                    Dashboard
                </a>

                <a href="catalog.php">
                    <span class="nav-icon">▣</span>
                    Product Catalog
                </a>

                <a href="place_order.php">
                    <span class="nav-icon">＋</span>
                    Place Order
                </a>

                <a href="track_order.php">
                    <span class="nav-icon">⌖</span>
                    Track Order
                </a>

                <a href="order_history.php" class="active">
                    <span class="nav-icon">◷</span>
                    Order History
                </a>

                <a href="support.php">
                    <span class="nav-icon">☏</span>
                    Customer Support
                </a>

                <a href="profile.php">
                    <span class="nav-icon">♙</span>
                    My Profile
                </a>

            </nav>

            <div class="sidebar-bottom">

                <div class="support-card">
                    <div class="support-icon">☏</div>
                    <h4>Need assistance?</h4>
                    <p>Our support team is here.</p>
                    <a href="support.php">Get help →</a>
                </div>

                <a href="../logout.php"
                    class="logout-link"
                    onclick="return confirm('Are you sure you want to log out?')">
                    ↪ &nbsp; Logout
                </a>

            </div>

        </aside>

        <!-- MAIN CONTENT -->

        <main class="main-content">

            <!-- TOPBAR -->

            <header class="topbar">

                <div class="search">
                    <span>⌕</span>
                    <input type="search" placeholder="Search pages...">
                </div>

                <div class="user-info">

                    <button class="notification-button"
                        type="button"
                        aria-label="Notifications">

                        <svg viewBox="0 0 24 24"
                            width="23"
                            height="23"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round">

                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                            <path d="M10 21h4"></path>

                        </svg>

                    </button>

                    <div class="profile-dropdown">

                        <button type="button"
                            class="avatar"
                            id="profileAvatar">
                            <?= e($initials) ?>
                        </button>

                        <div class="profile-details">
                            <strong><?= e($customerName) ?></strong>
                            <span>Customer</span>
                        </div>

                        <div class="dropdown-menu" id="dropdownMenu">
                            <a href="profile.php">My Profile</a>
                            <a href="../logout.php">Logout</a>
                        </div>

                    </div>

                </div>

            </header>

            <!-- PAGE CONTENT -->

            <div class="content">

                <div class="page-heading">
                    <p class="eyebrow">YOUR ORDERS</p>
                    <h1>Order History</h1>
                    <p>
                        Review every order, payment, and delivery detail in one place.
                    </p>
                </div>

                <div class="order-card">

                    <!-- SEARCH AND FILTER -->

                    <div class="table-toolbar">

                        <div class="order-search">
                            <span>⌕</span>
                            <input
                                type="text"
                                id="searchOrder"
                                placeholder="Search by Order ID">
                        </div>

                        <div class="toolbar-right">

                            <select id="statusFilter">
                                <option value="all">All</option>
                                <option value="pending">Pending</option>
                                <option value="processing">Processing</option>
                                <option value="transit">In Transit</option>
                                <option value="delivered">Delivered</option>
                            </select>

                            <select id="sortOrder">
                                <option value="newest">Newest first</option>
                                <option value="oldest">Oldest first</option>
                            </select>

                        </div>

                    </div>

                    <!-- ORDER TABLE -->

                    <div class="table-wrapper">

                        <table class="order-table">

                            <thead>
                                <tr>
                                    <th>ORDER ID</th>
                                    <th>ORDER DATE</th>
                                    <th>PRODUCT DETAILS</th>
                                    <th>TOTAL CARTONS</th>
                                    <th>TOTAL PRICE</th>
                                    <th>STATUS</th>
                                    <th>ACTION</th>
                                </tr>
                            </thead>

                            <tbody id="orderTableBody">

                                <?php if (count($orders) > 0): ?>

                                    <?php foreach ($orders as $order): ?>

                                        <tr
                                            class="order-row"
                                            data-status="<?= e(statusClass($order['OrderStatus'])) ?>"
                                            data-date="<?= e(strtotime($order['OrderDate'])) ?>">

                                            <td class="order-id">
                                                <?= e($order['OrderID']) ?>
                                            </td>

                                            <td>
                                                <?= e(date('d M Y', strtotime($order['OrderDate']))) ?>
                                            </td>

                                            <td class="product-details">
                                                <?= e($order['ProductDetails'] ?: '-') ?>
                                            </td>

                                            <td>
                                                <?= (int)$order['TotalCartons'] ?>
                                            </td>

                                            <td class="price">
                                                RM <?= number_format((float)$order['TotalAmount'], 2) ?>
                                            </td>

                                            <td>
                                                <span class="status-badge <?= e(statusClass($order['OrderStatus'])) ?>">
                                                    <span class="status-dot"></span>
                                                    <?= e($order['OrderStatus']) ?>
                                                </span>
                                            </td>

                                            <td>

                                                <button
                                                    type="button"
                                                    class="view-button"
                                                    data-id="<?= e($order['OrderID']) ?>"
                                                    data-date="<?= e(date('d M Y', strtotime($order['OrderDate']))) ?>"
                                                    data-products="<?= e($order['ProductDetails'] ?: '-') ?>"
                                                    data-cartons="<?= (int)$order['TotalCartons'] ?>"
                                                    data-price="<?= number_format((float)$order['TotalAmount'], 2) ?>"
                                                    data-status="<?= e($order['OrderStatus']) ?>"
                                                    data-method="<?= e($order['DeliveryMethod'] ?? '-') ?>"
                                                    data-charge="<?= number_format((float)$order['DeliveryCharge'], 2) ?>">

                                                    ◉ View

                                                </button>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="7" class="empty-message">
                                            <strong>No orders found</strong>
                                            <span>Your order history will appear here.</span>
                                        </td>
                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                        <div id="noResults" class="no-results" style="display:none;">
                            No matching orders found.
                        </div>

                    </div>

                </div>

            </div>

        </main>

    </div>

    <!-- ORDER DETAILS MODAL -->

    <div class="modal-overlay" id="orderModal">

        <div class="modal-box">

            <div class="modal-header">
                <h2>Order Details</h2>

                <button type="button"
                    class="close-modal"
                    id="closeModal">
                    ×
                </button>
            </div>

            <div class="detail-item">
                <span>Order ID</span>
                <strong id="detailID">-</strong>
            </div>

            <div class="detail-item">
                <span>Order Date</span>
                <strong id="detailDate">-</strong>
            </div>

            <div class="detail-item">
                <span>Product Details</span>
                <strong id="detailProduct">-</strong>
            </div>

            <div class="detail-item">
                <span>Total Cartons</span>
                <strong id="detailCartons">-</strong>
            </div>

            <div class="detail-item">
                <span>Delivery Method</span>
                <strong id="detailMethod">-</strong>
            </div>

            <div class="detail-item">
                <span>Delivery Charge</span>
                <strong id="detailCharge">-</strong>
            </div>

            <div class="detail-item">
                <span>Total Price</span>
                <strong id="detailPrice">-</strong>
            </div>

            <div class="detail-item">
                <span>Order Status</span>
                <strong id="detailStatus">-</strong>
            </div>

            <button type="button" class="done-button" id="doneButton">
                Close
            </button>

        </div>

    </div>

    <!-- JAVASCRIPT -->

    <script>
        document.addEventListener("DOMContentLoaded", function() {

            // Profile dropdown

            const avatar = document.getElementById("profileAvatar");
            const dropdown = document.getElementById("dropdownMenu");

            if (avatar && dropdown) {

                avatar.addEventListener("click", function(event) {
                    event.stopPropagation();
                    dropdown.classList.toggle("show");
                });

                document.addEventListener("click", function(event) {
                    if (!event.target.closest(".profile-dropdown")) {
                        dropdown.classList.remove("show");
                    }
                });

            }

            // Search and filter

            const searchInput = document.getElementById("searchOrder");
            const statusFilter = document.getElementById("statusFilter");
            const sortOrder = document.getElementById("sortOrder");
            const tableBody = document.getElementById("orderTableBody");
            const noResults = document.getElementById("noResults");

            function filterOrders() {

                const searchValue = searchInput.value.toLowerCase().trim();
                const selectedStatus = statusFilter.value;

                const rows = Array.from(
                    tableBody.querySelectorAll("tr.order-row")
                );

                let visibleCount = 0;

                rows.forEach(function(row) {

                    const orderID = row.cells[0].textContent.toLowerCase();
                    const status = row.dataset.status;

                    const matchesSearch = orderID.includes(searchValue);

                    const matchesStatus =
                        selectedStatus === "all" ||
                        status === selectedStatus;

                    if (matchesSearch && matchesStatus) {
                        row.style.display = "";
                        visibleCount++;
                    } else {
                        row.style.display = "none";
                    }

                });

                noResults.style.display =
                    rows.length > 0 && visibleCount === 0 ? "block" : "none";
            }

            searchInput.addEventListener("input", filterOrders);
            statusFilter.addEventListener("change", filterOrders);

            // Sort orders

            sortOrder.addEventListener("change", function() {

                const rows = Array.from(
                    tableBody.querySelectorAll("tr.order-row")
                );

                rows.sort(function(a, b) {

                    const dateA = Number(a.dataset.date);
                    const dateB = Number(b.dataset.date);

                    return sortOrder.value === "newest" ?
                        dateB - dateA :
                        dateA - dateB;

                });

                rows.forEach(function(row) {
                    tableBody.appendChild(row);
                });

                filterOrders();

            });

            // Open order details modal

            document.querySelectorAll(".view-button").forEach(function(button) {

                button.addEventListener("click", function() {

                    document.getElementById("detailID").textContent =
                        this.dataset.id;

                    document.getElementById("detailDate").textContent =
                        this.dataset.date;

                    document.getElementById("detailProduct").textContent =
                        this.dataset.products;

                    document.getElementById("detailCartons").textContent =
                        this.dataset.cartons;

                    document.getElementById("detailMethod").textContent =
                        this.dataset.method;

                    document.getElementById("detailCharge").textContent =
                        "RM " + this.dataset.charge;

                    document.getElementById("detailPrice").textContent =
                        "RM " + this.dataset.price;

                    document.getElementById("detailStatus").textContent =
                        this.dataset.status;

                    document.getElementById("orderModal").classList.add("show");

                });

            });

            // Close modal

            function closeOrderModal() {
                document.getElementById("orderModal").classList.remove("show");
            }

            document.getElementById("closeModal")
                .addEventListener("click", closeOrderModal);

            document.getElementById("doneButton")
                .addEventListener("click", closeOrderModal);

            document.getElementById("orderModal")
                .addEventListener("click", function(event) {
                    if (event.target === this) {
                        closeOrderModal();
                    }
                });

            document.addEventListener("keydown", function(event) {
                if (event.key === "Escape") {
                    closeOrderModal();
                }
            });

        });
    </script>

</body>

</html>