<?php
session_start();
require_once '../db_connect.php';

/* ADMIN LOGIN CHECK */
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

$adminName = $_SESSION['user_name'] ?? 'AquaTrack Admin';

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* DASHBOARD DATA */
$totalProducts = 0;
$totalOrders = 0;
$pendingOrders = 0;
$inTransitOrders = 0;
$recentOrders = [];
$databaseError = false;

/* TOTAL PRODUCTS */
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM product
");

if ($result) {
    $totalProducts = (int)$result->fetch_assoc()['total'];
} else {
    $databaseError = true;
}

/* TOTAL ORDERS */
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM `order`
");

if ($result) {
    $totalOrders = (int)$result->fetch_assoc()['total'];
} else {
    $databaseError = true;
}

/* PENDING ORDERS */
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM `order`
    WHERE LOWER(TRIM(OrderStatus)) = 'pending'
");

if ($result) {
    $pendingOrders = (int)$result->fetch_assoc()['total'];
} else {
    $databaseError = true;
}

/* ORDERS IN TRANSIT */
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM `order`
    WHERE LOWER(TRIM(OrderStatus))
    IN ('in transit', 'transit', 'out for delivery', 'shipped')
");

if ($result) {
    $inTransitOrders = (int)$result->fetch_assoc()['total'];
} else {
    $databaseError = true;
}

/* RECENT ORDERS */
$result = $conn->query("
    SELECT
        OrderID,
        CustomerID,
        OrderDate,
        TotalAmount,
        OrderStatus
    FROM `order`
    ORDER BY OrderDate DESC, OrderID DESC
    LIMIT 5
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $recentOrders[] = $row;
    }
} else {
    $databaseError = true;
}

/* ORDER STATUS */
function getStatusClass($status)
{

    $status = strtolower(trim((string)$status));

    if ($status === 'pending') {
        return 'pending';
    }

    if ($status === 'processing') {
        return 'processing';
    }

    if (in_array($status, [
        'in transit',
        'transit',
        'out for delivery',
        'shipped'
    ], true)) {
        return 'transit';
    }

    if (in_array($status, [
        'delivered',
        'completed'
    ], true)) {
        return 'delivered';
    }

    return 'processing';
}

function formatDate($date)
{
    if (empty($date)) {
        return '-';
    }

    return date('d M Y', strtotime($date));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>AquaTrack | Admin Dashboard</title>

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

        button,
        input {
            font-family: inherit;
        }


        /* MAIN LAYOUT */

        .dashboard {
            display: flex;
            min-height: 100vh;
        }


        /* SIDEBAR - SAME AS MANAGE STOCK */

        .sidebar {
            width: 205px;
            min-width: 205px;
            height: 100vh;
            min-height: 100vh;

            background: #073451;
            color: white;

            padding: 22px 15px;

            display: flex;
            flex-direction: column;

            position: sticky;
            top: 0;

            flex-shrink: 0;
        }


        /* LOGO */

        .logo {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 42px;
        }

        .logo-icon {
            width: 38px;
            height: 38px;

            background: #078dcc;

            border-radius: 10px;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 21px;
        }

        .logo-text h2 {
            font-size: 11px;
            letter-spacing: 1px;
        }

        .logo-text h2 span {
            color: #38bdf0;
        }

        .logo-text p {
            font-size: 6px;
            letter-spacing: 1.2px;
            color: #b6d8e8;
            margin-top: 4px;
        }


        /* SIDEBAR LABEL */

        .sidebar-label {
            color: #8bb9ce;
            font-size: 8px;
            letter-spacing: 1px;
            margin: 0 0 13px 5px;
        }


        /* NAVIGATION */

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


        /* SIDEBAR BOTTOM
   EXACT SAME STRUCTURE AS MANAGE STOCK */

        .sidebar-bottom {
            margin-top: auto;
            width: 100%;
        }

        .support-card {
            background: #104765;

            border-radius: 9px;

            padding: 12px;

            margin-bottom: 15px;
        }

        .support-icon {
            color: #91def5;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .support-card h4 {
            font-size: 9px;
            margin-bottom: 5px;
        }

        .support-card p {
            font-size: 8px;
            color: #b7d1df;
            line-height: 1.5;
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

            padding: 8px 6px;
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

        .topbar-search {
            display: flex;
            align-items: center;
            gap: 9px;
            color: #91a4af;
        }

        .topbar-search input {
            width: 200px;

            border: none;
            outline: none;

            font-size: 10px;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 17px;
        }


        /* NOTIFICATION */

        .notification-wrapper {
            position: relative;
        }

        .notification-button {
            border: none;
            background: transparent;

            color: #8299a7;

            cursor: pointer;

            padding: 5px;

            position: relative;
        }

        .notification-button svg {
            width: 19px;
            height: 19px;
        }

        .notification-dot {
            position: absolute;

            top: 2px;
            right: 2px;

            width: 8px;
            height: 8px;

            background: #078dcc;

            border-radius: 50%;
        }

        .notification-dropdown {
            display: none;

            position: absolute;

            top: 38px;
            right: -15px;

            width: 380px;
            max-width: calc(100vw - 30px);

            background: white;

            border: 1px solid #e7eef2;

            border-radius: 10px;

            box-shadow: 0 8px 25px rgba(0, 0, 0, .12);

            z-index: 1000;

            overflow: hidden;
        }

        .notification-dropdown.show {
            display: block;
        }

        .notification-header {
            display: flex;
            align-items: center;
            justify-content: space-between;

            padding: 16px;

            border-bottom: 1px solid #edf1f3;
        }

        .notification-header strong {
            font-size: 14px;
        }

        .notification-header button {
            background: transparent;
            border: none;

            color: #078dcc;

            font-size: 10px;

            cursor: pointer;
        }

        .notification-item {
            display: flex;
            align-items: center;
            gap: 12px;

            padding: 16px;

            border-bottom: 1px solid #edf1f3;
        }

        .notification-circle {
            width: 38px;
            height: 38px;
            min-width: 38px;

            display: flex;
            align-items: center;
            justify-content: center;

            background: #e5f6fb;
            color: #078dcc;

            border-radius: 50%;

            font-size: 18px;
        }

        .notification-content strong {
            font-size: 11px;
        }

        .notification-content p {
            font-size: 10px;
            color: #8299a7;
            margin-top: 5px;
        }

        .notification-footer {
            padding: 12px;

            text-align: center;

            font-size: 9px;

            color: #91a4af;

            background: #fafcfd;
        }


        /* ADMIN PROFILE */

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .admin-avatar {
            width: 36px;
            height: 36px;

            border-radius: 10px;

            background: #e2f5fa;

            color: #078bc4;

            border: 1px solid #c7e3ec;

            display: grid;
            place-items: center;

            font-size: 11px;
            font-weight: bold;
        }

        .admin-details strong {
            display: block;

            font-size: 10px;

            color: #35546a;
        }

        .admin-details span {
            font-size: 8px;
            color: #91a4af;
        }


        /* PAGE CONTENT */

        .content {
            padding: 25px 28px;

            max-width: 1400px;

            margin: auto;
        }


        /* WELCOME */

        .welcome {
            display: flex;
            align-items: center;
            justify-content: space-between;

            gap: 20px;

            margin-bottom: 25px;
        }

        .eyebrow {
            color: #078dcc;

            font-size: 9px;
            font-weight: bold;

            letter-spacing: 1.4px;

            margin-bottom: 12px;
        }

        .welcome h1 {
            font-size: 23px;
            font-weight: 500;

            line-height: 1.5;
        }

        .welcome-description {
            font-size: 11px;
            color: #8299a7;

            text-align: right;
        }


        /* SUMMARY CARDS */

        .summary-cards {
            display: grid;

            grid-template-columns: repeat(4, minmax(0, 1fr));

            gap: 15px;

            margin-bottom: 20px;
        }

        .summary-card {
            min-height: 120px;

            background: white;

            border: 1px solid #e4edf1;

            border-radius: 12px;

            padding: 18px;

            display: flex;
            align-items: center;

            gap: 13px;
        }

        .summary-icon {
            width: 65px;
            height: 65px;
            min-width: 65px;

            background: #e5f6fb;

            border-radius: 12px;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 29px;
        }

        .summary-info {
            min-width: 0;
        }

        .summary-info p {
            font-size: 10px;
            color: #8299a7;

            margin-bottom: 8px;
        }

        .summary-info h2 {
            font-size: 27px;
            color: #173e56;
        }


        /* DASHBOARD BOTTOM */

        .dashboard-bottom {
            display: grid;

            grid-template-columns: 1.65fr 1fr;

            gap: 20px;
        }


        /* RECENT ORDERS */

        .recent-orders {
            background: white;

            border: 1px solid #e4edf1;

            border-radius: 12px;

            padding: 25px 22px;

            min-height: 300px;
        }

        .recent-orders h3 {
            font-size: 16px;
            color: #173e56;

            margin-bottom: 7px;
        }

        .description {
            color: #91a4af;
            font-size: 10px;
        }

        .no-orders {
            margin-top: 42px;
            margin-bottom: 55px;

            font-size: 11px;
            color: #91a4af;
        }

        .order-row {
            display: flex;
            align-items: center;
            justify-content: space-between;

            gap: 10px;

            padding: 13px 0;

            border-bottom: 1px solid #edf1f3;
        }

        .order-row strong {
            font-size: 10px;
            color: #35546a;
        }

        .order-date {
            font-size: 9px;
            color: #91a4af;

            margin-top: 4px;
        }

        .order-status {
            display: inline-block;

            padding: 5px 9px;

            border-radius: 12px;

            font-size: 8px;

            white-space: nowrap;
        }

        .order-status.pending {
            background: #fff5df;
            color: #b77b12;
        }

        .order-status.processing {
            background: #e5f6fb;
            color: #078dcc;
        }

        .order-status.transit {
            background: #eaf0ff;
            color: #526fc0;
        }

        .order-status.delivered {
            background: #e7f8ef;
            color: #258451;
        }

        .history-link {
            display: inline-block;

            color: #078dcc;

            font-size: 10px;

            margin-top: 15px;
        }

        .history-link:hover {
            color: #056f9f;
        }


        /* QUICK ACTION */

        .quick-action {
            background: linear-gradient(135deg,
                    #086487,
                    #078eb7);

            border-radius: 12px;

            padding: 35px 30px;

            min-height: 300px;

            display: flex;
            flex-direction: column;
        }

        .quick-action-label {
            color: #b8e9f5;

            font-size: 10px;

            letter-spacing: 1.3px;

            margin-bottom: auto;
        }

        .quick-action h2 {
            color: white;

            font-size: 23px;

            line-height: 1.5;

            margin-bottom: 20px;
        }

        .quick-action p {
            color: #d1edf5;

            font-size: 10px;

            line-height: 1.6;

            margin-bottom: 20px;
        }

        .quick-button {
            display: inline-block;

            width: fit-content;

            background: white;

            color: #078dcc;

            border-radius: 7px;

            padding: 11px 18px;

            font-size: 10px;

            font-weight: bold;
        }

        .quick-button:hover {
            background: #e5f6fb;
        }


        /* DATABASE MESSAGE */

        .database-message {
            background: #fff5df;

            border: 1px solid #f0e2b6;

            color: #94700b;

            border-radius: 7px;

            padding: 11px 14px;

            font-size: 10px;

            margin-bottom: 15px;
        }


        /* RESPONSIVE */

        @media (max-width: 1100px) {

            .summary-cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

        }

        @media (max-width: 850px) {

            .dashboard-bottom {
                grid-template-columns: 1fr;
            }

            .welcome {
                align-items: flex-start;
                flex-direction: column;
            }

            .welcome-description {
                text-align: left;
            }

        }

        @media (max-width: 600px) {

            .sidebar {
                width: 65px;
                min-width: 65px;
                padding: 15px 8px;
            }

            .logo {
                justify-content: center;
            }

            .logo-text,
            .sidebar-label,
            .sidebar nav a span:not(.nav-icon),
            .support-card,
            .logout-link {
                display: none;
            }

            .sidebar nav a {
                justify-content: center;
                padding: 12px 5px;
            }

            .topbar {
                padding: 0 12px;
            }

            .topbar-search input {
                width: 100px;
            }

            .admin-details {
                display: none;
            }

            .content {
                padding: 15px;
            }

            .summary-cards {
                grid-template-columns: 1fr;
            }

            .summary-card {
                min-height: 95px;
            }

            .summary-icon {
                width: 55px;
                height: 55px;
                min-width: 55px;
            }

            .quick-action {
                min-height: 250px;
            }

        }
    </style>

</head>

<body>

    <div class="dashboard">

        <!-- SIDEBAR -->
        <aside class="sidebar">

            <div class="logo">

                <div class="logo-icon">💧</div>

                <div class="logo-text">
                    <h2><span>AQUA</span>TRACK</h2>
                    <p>SUPPLY & DELIVERY</p>
                </div>

            </div>

            <p class="sidebar-label">ADMIN PORTAL</p>

            <nav>

                <a href="admin_dashboard.php" class="active">
                    <span class="nav-icon">▦</span>
                    <span>Dashboard</span>
                </a>

                <a href="manage_stock.php">
                    <span class="nav-icon">▣</span>
                    <span>Manage Stock</span>
                </a>

                <a href="manage_orders.php">
                    <span class="nav-icon">⬡</span>
                    <span>Order Management</span>
                </a>

                <a href="delivery_tracking.php">
                    <span class="nav-icon">♧</span>
                    <span>Delivery Tracking</span>
                </a>

                <a href="reports.php">
                    <span class="nav-icon">▤</span>
                    <span>Reports & Export</span>
                </a>

                <a href="top_customers.php">
                    <span class="nav-icon">♙</span>
                    <span>Top Customers</span>
                </a>


            </nav>


            <!-- SIDEBAR BOTTOM: SAME AS MANAGE STOCK -->

            <div class="sidebar-bottom">

                <div class="support-card">

                    <div class="support-icon">▣</div>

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

                <div class="topbar-search">

                    <span>⌕</span>

                    <input
                        type="text"
                        id="pageSearch"
                        placeholder="Search page...">

                </div>


                <div class="topbar-right">


                    <!-- NOTIFICATION -->
                    <div class="notification-wrapper">

                        <button
                            type="button"
                            class="notification-button"
                            id="notificationButton"
                            title="Notifications"
                            aria-label="Notifications">

                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round">

                                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>

                                <path d="M10 21h4"></path>

                            </svg>

                            <span
                                class="notification-dot"
                                id="notificationDot"></span>

                        </button>


                        <!-- NOTIFICATION DROPDOWN -->
                        <div
                            class="notification-dropdown"
                            id="notificationDropdown">

                            <div class="notification-header">

                                <strong>Notifications</strong>

                                <button
                                    type="button"
                                    id="markAllRead">
                                    Mark all as read
                                </button>

                            </div>


                            <div class="notification-item">

                                <div class="notification-circle">
                                    ✓
                                </div>

                                <div class="notification-content">

                                    <strong>Customer insights</strong>

                                    <p>
                                        Top customer ranking is available.
                                    </p>

                                </div>

                            </div>


                            <div class="notification-item">

                                <div class="notification-circle">
                                    !
                                </div>

                                <div class="notification-content">

                                    <strong>Order updates</strong>

                                    <p>
                                        Check your latest order records.
                                    </p>

                                </div>

                            </div>


                            <div class="notification-footer">
                                AquaTrack Admin Portal
                            </div>

                        </div>

                    </div>


                    <!-- ADMIN PROFILE -->
                    <div class="admin-profile">

                        <div class="admin-avatar">
                            <?= e(strtoupper(substr($adminName, 0, 2))) ?>
                        </div>

                        <div class="admin-details">

                            <strong>
                                <?= e($adminName) ?>
                            </strong>

                            <span>
                                System Administrator
                            </span>

                        </div>

                    </div>

                </div>

            </header>


            <!-- PAGE CONTENT -->
            <section class="content">


                <!-- WELCOME -->
                <div class="welcome">

                    <div>

                        <p class="eyebrow">
                            ADMIN DASHBOARD
                        </p>

                        <h1>
                            Welcome back!<br>
                            <?= e($adminName) ?>
                        </h1>

                    </div>

                    <p class="welcome-description">

                        Here's what's happening with your water supply
                        and delivery operations today.

                    </p>

                </div>


                <?php if ($databaseError): ?>

                    <div class="database-message">

                        Some dashboard information could not be loaded.
                        Please check your database connection and table structure.

                    </div>

                <?php endif; ?>


                <!-- SUMMARY CARDS -->
                <div class="summary-cards">


                    <div class="summary-card">

                        <div class="summary-icon">📦</div>

                        <div class="summary-info">

                            <p>Total Products</p>

                            <h2>
                                <?= number_format($totalProducts) ?>
                            </h2>

                        </div>

                    </div>


                    <div class="summary-card">

                        <div class="summary-icon">🛒</div>

                        <div class="summary-info">

                            <p>Total Orders</p>

                            <h2>
                                <?= number_format($totalOrders) ?>
                            </h2>

                        </div>

                    </div>


                    <div class="summary-card">

                        <div class="summary-icon">⏳</div>

                        <div class="summary-info">

                            <p>Pending Orders</p>

                            <h2>
                                <?= number_format($pendingOrders) ?>
                            </h2>

                        </div>

                    </div>


                    <div class="summary-card">

                        <div class="summary-icon">🚚</div>

                        <div class="summary-info">

                            <p>Orders In Transit</p>

                            <h2>
                                <?= number_format($inTransitOrders) ?>
                            </h2>

                        </div>

                    </div>


                </div>


                <!-- RECENT ORDERS AND QUICK ACTION -->
                <div class="dashboard-bottom">


                    <!-- RECENT ORDERS -->
                    <div class="recent-orders">

                        <h3>Recent Orders</h3>

                        <p class="description">
                            Overview of the latest customer orders.
                        </p>


                        <?php if (!empty($recentOrders)): ?>

                            <?php foreach ($recentOrders as $order): ?>

                                <div class="order-row">

                                    <div>

                                        <strong>
                                            Order #<?= e($order['OrderID']) ?>
                                        </strong>

                                        <p class="order-date">
                                            <?= e(formatDate($order['OrderDate'])) ?>
                                        </p>

                                    </div>


                                    <span class="order-status <?= e(
                                                                    getStatusClass($order['OrderStatus'])
                                                                ) ?>">

                                        <?= e($order['OrderStatus']) ?>

                                    </span>


                                    <strong>
                                        RM <?= number_format(
                                                (float)$order['TotalAmount'],
                                                2
                                            ) ?>
                                    </strong>

                                </div>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <p class="no-orders">
                                No customer orders available.
                            </p>

                        <?php endif; ?>


                        <a
                            href="manage_orders.php"
                            class="history-link">
                            View All Orders →
                        </a>

                    </div>


                    <!-- QUICK ACTION -->
                    <div class="quick-action">

                        <p class="quick-action-label">
                            QUICK ACTION
                        </p>

                        <h2>
                            Manage your water<br>
                            supply efficiently.
                        </h2>

                        <p>

                            Monitor product inventory, manage customer
                            orders and keep track of delivery operations
                            through AquaTrack.

                        </p>

                        <a
                            href="manage_stock.php"
                            class="quick-button">
                            Manage Stock →
                        </a>

                    </div>


                </div>


            </section>

        </main>

    </div>


    <!-- JAVASCRIPT -->
    <script>
        /* NOTIFICATION ELEMENTS */

        const notificationButton =
            document.getElementById('notificationButton');

        const notificationDropdown =
            document.getElementById('notificationDropdown');

        const notificationDot =
            document.getElementById('notificationDot');

        const markAllRead =
            document.getElementById('markAllRead');


        /* OPEN NOTIFICATION */

        notificationButton.addEventListener('click', function(event) {

            event.stopPropagation();

            notificationDropdown.classList.toggle('show');

        });


        /* CLOSE NOTIFICATION */

        document.addEventListener('click', function(event) {

            if (
                !notificationDropdown.contains(event.target) &&
                !notificationButton.contains(event.target)
            ) {

                notificationDropdown.classList.remove('show');

            }

        });


        /* MARK ALL NOTIFICATIONS AS READ */

        markAllRead.addEventListener('click', function() {

            notificationDot.style.display = 'none';

            markAllRead.textContent = 'All caught up';

        });


        /* SIDEBAR SEARCH */

        const pageSearch = document.getElementById('pageSearch');

        pageSearch.addEventListener('input', function() {

            const searchValue = this.value.toLowerCase();

            const menuItems = document.querySelectorAll(
                '.sidebar nav a'
            );

            menuItems.forEach(function(item) {

                const menuName = item.textContent.toLowerCase();

                item.style.display =
                    menuName.includes(searchValue) ? 'flex' : 'none';

            });

        });
    </script>

</body>

</html>