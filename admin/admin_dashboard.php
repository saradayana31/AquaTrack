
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

$adminID = (int) $_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'AquaTrack Admin';

function e($value) {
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
$result = $conn->query("SELECT COUNT(*) AS total FROM product");

if ($result) {
    $totalProducts = (int)$result->fetch_assoc()['total'];
} else {
    $databaseError = true;
}

/* TOTAL ORDERS */
$result = $conn->query("SELECT COUNT(*) AS total FROM `order`");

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
    SELECT OrderID, CustomerID, OrderDate, TotalAmount, OrderStatus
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

/* =====================================
   DYNAMIC NOTIFICATIONS
===================================== */

$notifications = [];

/* PENDING ORDER NOTIFICATION */
if ($pendingOrders > 0) {
    $notifications[] = [
        'id' => 'pending-' . $pendingOrders,
        'title' => 'Pending Orders',
        'message' => $pendingOrders . ' order(s) are waiting for processing.',
        'icon' => '!',
        'link' => 'manage_orders.php'
    ];
}

/* IN TRANSIT NOTIFICATION */
if ($inTransitOrders > 0) {
    $notifications[] = [
        'id' => 'transit-' . $inTransitOrders,
        'title' => 'Delivery Updates',
        'message' => $inTransitOrders . ' order(s) are currently in transit.',
        'icon' => '↗',
        'link' => 'delivery_tracking.php'
    ];
}

/* LATEST CUSTOMER ORDER */
if (!empty($recentOrders)) {

    $latestOrder = $recentOrders[0];

    $notifications[] = [
        'id' => 'latest-' . $latestOrder['OrderID'],
        'title' => 'New Customer Order',
        'message' => 'Order #' . $latestOrder['OrderID'] .
            ' was recorded on ' .
            date('d M Y', strtotime($latestOrder['OrderDate'])),
        'icon' => '✓',
        'link' => 'manage_orders.php'
    ];
}

$notificationCount = count($notifications);
function getStatusClass($status) {
    $status = strtolower(trim((string)$status));

    if ($status === 'pending') return 'pending';
    if ($status === 'processing') return 'processing';

    if (in_array($status, [
        'in transit', 'transit', 'out for delivery', 'shipped'
    ], true)) {
        return 'transit';
    }

    if (in_array($status, ['delivered', 'completed'], true)) {
        return 'delivered';
    }

    return 'processing';
}

function formatDate($date) {
    if (empty($date)) return '-';
    return date('d M Y', strtotime($date));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AquaTrack | Admin Dashboard</title>

<style>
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

a { text-decoration: none; }

button, input { font-family: inherit; }

.dashboard {
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */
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

.logo-text h2 span { color: #38bdf0; }

.logo-text p {
    font-size: 6px;
    letter-spacing: 1.2px;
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
    width: 100%;
    transform: translateY(-15px);
    padding-top: 0;
    padding-bottom: 20px;
}

.logout-link {
    display: block;
    color: #c8dce6;
    font-size: 12px;
    padding: 8px 6px;
    text-decoration: none;
}

.logout-link:hover {
    background: #124d70;
    border-radius: 7px;
}
.logout-icon {
    font-size: 17px;
    line-height: 1;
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
    position: relative;
}

.topbar-search input {
    width: 200px;
    border: none;
    outline: none;
    font-size: 10px;
    color: #35546a;
    background: transparent;
}

/* SEARCH SUGGESTIONS */
.search-suggestions {
    display: none;
    position: absolute;
    top: calc(100% + 16px);
    left: -10px;
    width: 280px;
    background: white;
    border: 1px solid #e5edf1;
    border-radius: 10px;
    box-shadow: 0 8px 25px rgba(0,0,0,.12);
    z-index: 1500;
    overflow: hidden;
    padding: 6px;
}

.search-suggestions.show { display: block; }

.search-suggestion {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 11px 10px;
    border-radius: 7px;
    color: #35546a;
    font-size: 11px;
    cursor: pointer;
}

.search-suggestion:hover,
.search-suggestion.selected {
    background: #f0f8fb;
}

.suggestion-icon {
    width: 25px;
    height: 25px;
    border-radius: 7px;
    background: #e5f6fb;
    color: #078dcc;
    display: grid;
    place-items: center;
    font-size: 13px;
}

.search-no-result {
    padding: 13px 10px;
    color: #8299a7;
    font-size: 10px;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 17px;
}

/* NOTIFICATION */
.notification-wrapper { position: relative; }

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
    box-shadow: 0 8px 25px rgba(0,0,0,.12);
    z-index: 1000;
    overflow: hidden;
}

.notification-dropdown.show { display: block; }

.notification-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px;
    border-bottom: 1px solid #edf1f3;
}

.notification-header strong { font-size: 14px; }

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
    color: inherit;
    text-decoration: none;
}

.notification-item:hover { background: #f5fafc; }

.notification-item.is-read { opacity: .55; }

.notification-empty {
    padding: 22px 16px;
    text-align: center;
}

.notification-empty strong {
    font-size: 12px;
    color: #35546a;
}

.notification-empty p {
    margin-top: 6px;
    color: #8299a7;
    font-size: 10px;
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

.notification-content strong { font-size: 11px; }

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
    max-width: 1500px;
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

.summary-cards {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 20px;
}
.summary-card {
    min-height: 90px;
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 12px;
    padding: 14px;
    display: flex;
    align-items: center;
    gap: 11px;
}

.summary-icon {
    width: 45px;
    height: 45px;
    min-width: 45px;
    background: #e5f6fb;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
}

.summary-info p {
    font-size: 9px;
    color: #8299a7;
    margin-bottom: 6px;
}

.summary-info h2 {
    font-size: 21px;
    color: #173e56;
}

/* RECENT ORDERS */
.dashboard-bottom { display: block; }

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

.history-link:hover { color: #056f9f; }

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
    .welcome {
        align-items: flex-start;
        flex-direction: column;
    }

    .welcome-description { text-align: left; }
}

@media (max-width: 600px) {
    .sidebar {
        width: 65px;
        min-width: 65px;
        padding: 15px 8px;
    }

    .logo { justify-content: center; }

    .logo-text,
    .sidebar-label,
    .sidebar nav a span:not(.nav-icon),
    .logout-link span:not(.logout-icon) {
        display: none;
    }

    .logout-link {
        padding: 12px 5px;
        justify-content: center;
    }

    .sidebar nav a {
        justify-content: center;
        padding: 12px 5px;
    }

    .topbar { padding: 0 12px; }

    .topbar-search input { width: 100px; }

    .search-suggestions {
        width: 230px;
        left: -5px;
    }

    .admin-details { display: none; }

    .content { padding: 15px; }

    .summary-cards { grid-template-columns: 1fr; }

    .summary-card { min-height: 95px; }

    .summary-icon {
        width: 55px;
        height: 55px;
        min-width: 55px;
    }
}
</style>
</head>

<body>

<div class="dashboard">

    <aside class="sidebar">

        <div class="logo">
            <div class="logo-icon">💧</div>

            <div class="logo-text">
                <h2><span>AQUA</span>TRACK</h2>
                <p>SUPPLY & DELIVERY</p>
            </div>
        </div>

        <p class="sidebar-label">ADMIN PORTAL</p>

        <nav id="sidebarMenu">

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

            <a href="customer_feedback.php">
    <span class="menu-icon">✉</span>
    <span>Customer Feedback</span>
</a>

        </nav>

        <div class="sidebar-bottom">
            <a href="../logout.php"
               class="logout-link"
               onclick="return confirm('Are you sure you want to log out?')">
                <span class="logout-icon">↪</span>
                <span>Logout</span>
            </a>
        </div>

    </aside>

    <main class="main-content">

        <header class="topbar">

            <div class="topbar-search">
                <span>⌕</span>

                <input
                    type="text"
                    id="pageSearch"
                    placeholder="Search menu..."
                    autocomplete="off"
                    aria-label="Search menu">

                <div class="search-suggestions" id="searchSuggestions"></div>
            </div>

            <div class="topbar-right">

                <div class="notification-wrapper">

                    <button
                        type="button"
                        class="notification-button"
                        id="notificationButton"
                        title="Notifications"
                        aria-label="Notifications">

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.8"
                             stroke-linecap="round"
                             stroke-linejoin="round">

                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                            <path d="M10 21h4"></path>

                        </svg>

                        <?php if ($notificationCount > 0): ?>
                            <span class="notification-dot" id="notificationDot"></span>
                        <?php endif; ?>

                    </button>

                    <div class="notification-dropdown" id="notificationDropdown">

                        <div class="notification-header">
                            <strong>
                                Notifications (<?= $notificationCount ?>)
                            </strong>

                            <button type="button" id="markAllRead">
                                Mark all as read
                            </button>
                        </div>

                        <div id="notificationList">

                            <?php if (!empty($notifications)): ?>

                                <?php foreach ($notifications as $notification): ?>

                                    <a class="notification-item"
                                       data-notification-id="<?= e($notification['id']) ?>"
                                       href="<?= e($notification['link']) ?>">

                                        <div class="notification-circle">
                                            <?= e($notification['icon']) ?>
                                        </div>

                                        <div class="notification-content">
                                            <strong><?= e($notification['title']) ?></strong>
                                            <p><?= e($notification['message']) ?></p>
                                        </div>

                                    </a>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <div class="notification-empty">
                                    <strong>You're all caught up!</strong>
                                    <p>There are no new order updates.</p>
                                </div>

                            <?php endif; ?>

                        </div>

                        <div class="notification-footer">
                            AquaTrack Admin Portal
                        </div>

                    </div>

                </div>

                <div class="admin-profile">

                    <div class="admin-avatar">
                        <?= e(strtoupper(substr($adminName, 0, 2))) ?>
                    </div>

                    <div class="admin-details">
                        <strong><?= e($adminName) ?></strong>
                        <span>System Administrator</span>
                    </div>

                </div>

            </div>

        </header>

        <section class="content">

            <div class="welcome">

                <div>
                    <p class="eyebrow">ADMIN DASHBOARD</p>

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

            <div class="summary-cards">

                <div class="summary-card">
                    <div class="summary-icon">📦</div>
                    <div class="summary-info">
                        <p>Total Products</p>
                        <h2><?= number_format($totalProducts) ?></h2>
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-icon">🛒</div>
                    <div class="summary-info">
                        <p>Total Orders</p>
                        <h2><?= number_format($totalOrders) ?></h2>
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-icon">⏳</div>
                    <div class="summary-info">
                        <p>Pending Orders</p>
                        <h2><?= number_format($pendingOrders) ?></h2>
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-icon">🚚</div>
                    <div class="summary-info">
                        <p>Orders In Transit</p>
                        <h2><?= number_format($inTransitOrders) ?></h2>
                    </div>
                </div>

            </div>

            <div class="dashboard-bottom">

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

                                <span class="order-status <?= e(getStatusClass($order['OrderStatus'])) ?>">
                                    <?= e($order['OrderStatus']) ?>
                                </span>

                                <strong>
                                    RM <?= number_format((float)$order['TotalAmount'], 2) ?>
                                </strong>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <p class="no-orders">
                            No customer orders available.
                        </p>

                    <?php endif; ?>

                    <a href="manage_orders.php" class="history-link">
                        View All Orders →
                    </a>

                </div>

            </div>

        </section>

    </main>

</div>

<script>
/* =====================================
   SEARCH SUGGESTIONS
===================================== */

const pageSearch = document.getElementById('pageSearch');
const searchSuggestions = document.getElementById('searchSuggestions');

const menuItems = Array.from(
    document.querySelectorAll('#sidebarMenu a')
);

let selectedSuggestion = -1;

function showSearchSuggestions() {

    const query = pageSearch.value.trim().toLowerCase();

    searchSuggestions.innerHTML = '';
    selectedSuggestion = -1;

    if (query === '') {
        searchSuggestions.classList.remove('show');
        return;
    }

    const matches = menuItems.filter(item =>
        item.textContent.trim().toLowerCase().includes(query)
    );

    if (matches.length === 0) {
        searchSuggestions.innerHTML =
            '<div class="search-no-result">No matching menu found.</div>';

        searchSuggestions.classList.add('show');
        return;
    }

    matches.forEach((item, index) => {

        const suggestion = document.createElement('div');
        suggestion.className = 'search-suggestion';

        const icon = document.createElement('span');
        icon.className = 'suggestion-icon';
        icon.textContent = item.querySelector('.nav-icon').textContent;

        const label = document.createElement('span');
        label.textContent = item.querySelector('span:not(.nav-icon)').textContent;

        suggestion.appendChild(icon);
        suggestion.appendChild(label);

        suggestion.addEventListener('click', () => {
            window.location.href = item.href;
        });

        suggestion.addEventListener('mouseenter', () => {
            setSelectedSuggestion(index);
        });

        searchSuggestions.appendChild(suggestion);

    });

    searchSuggestions.classList.add('show');
}

function setSelectedSuggestion(index) {

    const suggestions = searchSuggestions.querySelectorAll('.search-suggestion');

    suggestions.forEach(item => item.classList.remove('selected'));

    if (index >= 0 && index < suggestions.length) {
        selectedSuggestion = index;
        suggestions[index].classList.add('selected');
    }
}

pageSearch.addEventListener('input', showSearchSuggestions);

pageSearch.addEventListener('focus', showSearchSuggestions);

pageSearch.addEventListener('keydown', function(event) {

    const suggestions = searchSuggestions.querySelectorAll('.search-suggestion');

    if (event.key === 'ArrowDown') {
        event.preventDefault();

        if (suggestions.length > 0) {
            setSelectedSuggestion(
                Math.min(selectedSuggestion + 1, suggestions.length - 1)
            );
        }
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();

        if (suggestions.length > 0) {
            setSelectedSuggestion(
                Math.max(selectedSuggestion - 1, 0)
            );
        }
    }

    if (event.key === 'Enter') {

        event.preventDefault();

        if (selectedSuggestion >= 0 && suggestions[selectedSuggestion]) {
            suggestions[selectedSuggestion].click();
        } else if (suggestions.length > 0) {
            suggestions[0].click();
        }
    }

    if (event.key === 'Escape') {
        pageSearch.value = '';
        searchSuggestions.classList.remove('show');
        selectedSuggestion = -1;
    }

});

document.addEventListener('click', function(event) {

    if (!event.target.closest('.topbar-search')) {
        searchSuggestions.classList.remove('show');
    }

});

/* =====================================
   NOTIFICATION SYSTEM
===================================== */

const notificationButton =
    document.getElementById('notificationButton');

const notificationDropdown =
    document.getElementById('notificationDropdown');

const notificationDot =
    document.getElementById('notificationDot');

const markAllRead =
    document.getElementById('markAllRead');

const notificationCountLabel =
    document.getElementById('notificationCountLabel');

const notificationItems =
    document.querySelectorAll('.notification-item');

const notificationStorageKey =
    'aquatrack_notifications_admin_<?= $adminID ?>';

/* LOAD SAVED READ NOTIFICATIONS */
let readNotifications = [];

try {

    const savedNotifications =
        localStorage.getItem(notificationStorageKey);

    readNotifications = savedNotifications
        ? JSON.parse(savedNotifications)
        : [];

    if (!Array.isArray(readNotifications)) {
        readNotifications = [];
    }

} catch (error) {

    readNotifications = [];

}

/* CHECK WHETHER NOTIFICATION IS READ */
function isNotificationRead(id) {
    return readNotifications.includes(id);
}

/* SAVE NOTIFICATION STATUS */
function saveReadNotifications() {

    try {

        localStorage.setItem(
            notificationStorageKey,
            JSON.stringify(readNotifications)
        );

    } catch (error) {

        console.error('Unable to save notification status:', error);

    }

}

/* UPDATE UNREAD COUNT */
function updateNotificationStatus() {

    let unreadCount = 0;

    notificationItems.forEach(item => {

        const id = item.dataset.notificationId;

        if (isNotificationRead(id)) {

            item.classList.add('is-read');

        } else {

            item.classList.remove('is-read');
            unreadCount++;

        }

    });

    /* UPDATE NOTIFICATION NUMBER */
    if (notificationCountLabel) {

        notificationCountLabel.textContent =
            'Notifications (' + unreadCount + ')';

    }

    /* UPDATE BLUE NOTIFICATION DOT */
    if (notificationDot) {

        notificationDot.style.display =
            unreadCount > 0 ? 'block' : 'none';

    }

    /* UPDATE MARK ALL BUTTON */
    if (markAllRead) {

        markAllRead.textContent =
            unreadCount > 0
                ? 'Mark all as read'
                : 'All caught up';

    }

}

/* OPEN NOTIFICATION DROPDOWN */
notificationButton.addEventListener('click', function(event) {

    event.stopPropagation();

    notificationDropdown.classList.toggle('show');

});

/* CLOSE WHEN CLICKING OUTSIDE */
document.addEventListener('click', function(event) {

    if (
        !notificationDropdown.contains(event.target) &&
        !notificationButton.contains(event.target)
    ) {

        notificationDropdown.classList.remove('show');

    }

});

/* MARK INDIVIDUAL NOTIFICATION AS READ */
notificationItems.forEach(item => {

    item.addEventListener('click', function() {

        const id = this.dataset.notificationId;

        if (!isNotificationRead(id)) {

            readNotifications.push(id);

            saveReadNotifications();

            updateNotificationStatus();

        }

        /*
         * The original link still works.
         * Customer order notifications open Manage Orders.
         */

    });

});

/* MARK ALL NOTIFICATIONS AS READ */
markAllRead.addEventListener('click', function() {

    notificationItems.forEach(item => {

        const id = item.dataset.notificationId;

        if (!isNotificationRead(id)) {

            readNotifications.push(id);

        }

    });

    saveReadNotifications();

    updateNotificationStatus();

});

/* INITIALISE NOTIFICATIONS */
updateNotificationStatus();

</script>

</body>
</html>
