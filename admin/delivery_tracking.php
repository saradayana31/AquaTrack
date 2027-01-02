
<?php
session_start();
require_once '../db_connect.php';

/* =====================================
   ADMIN LOGIN CHECK
===================================== */
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

$adminID = (int)$_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'AquaTrack Admin';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$successMessage = '';
$errorMessage = '';
$databaseError = false;

/* =====================================
   UPDATE DELIVERY STATUS
===================================== */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_delivery_status'])
) {
    $orderID = (int)($_POST['order_id'] ?? 0);
    $newStatus = trim($_POST['order_status'] ?? '');

    $allowedStatuses = [
        'Pending',
        'Processing',
        'In Transit',
        'Delivered'
    ];

    if ($orderID <= 0) {
        $errorMessage = "Invalid order ID.";
    } elseif (!in_array($newStatus, $allowedStatuses, true)) {
        $errorMessage = "Invalid delivery status.";
    } else {
        $stmt = $conn->prepare("
            UPDATE `order`
            SET OrderStatus = ?
            WHERE OrderID = ?
        ");

        if ($stmt) {
            $stmt->bind_param("si", $newStatus, $orderID);

            if ($stmt->execute()) {
                $successMessage = "Delivery status successfully updated.";
            } else {
                $errorMessage = "Unable to update delivery status.";
            }

            $stmt->close();
        } else {
            $errorMessage = "Database error. Please try again.";
        }
    }
}

/* =====================================
   DELIVERY STATUS COUNTS
===================================== */
$pendingCount = 0;
$processingCount = 0;
$transitCount = 0;
$deliveredCount = 0;

$countQuery = "
    SELECT
        SUM(CASE WHEN LOWER(TRIM(OrderStatus)) = 'pending'
            THEN 1 ELSE 0 END) AS pending_total,

        SUM(CASE WHEN LOWER(TRIM(OrderStatus)) = 'processing'
            THEN 1 ELSE 0 END) AS processing_total,

        SUM(CASE WHEN LOWER(TRIM(OrderStatus)) IN (
            'in transit', 'transit', 'out for delivery', 'shipped'
        ) THEN 1 ELSE 0 END) AS transit_total,

        SUM(CASE WHEN LOWER(TRIM(OrderStatus)) = 'delivered'
            THEN 1 ELSE 0 END) AS delivered_total

    FROM `order`
";

$countResult = $conn->query($countQuery);

if ($countResult) {
    $counts = $countResult->fetch_assoc();

    $pendingCount = (int)($counts['pending_total'] ?? 0);
    $processingCount = (int)($counts['processing_total'] ?? 0);
    $transitCount = (int)($counts['transit_total'] ?? 0);
    $deliveredCount = (int)($counts['delivered_total'] ?? 0);
} else {
    $databaseError = true;
}

/* =====================================
   GET DELIVERY ORDERS
===================================== */
$deliveries = [];

$sql = "
    SELECT
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge,
        c.Fullname,
        c.DeliveryAddress,

        COALESCE(SUM(od.Quantity), 0) AS TotalCartons,

        GROUP_CONCAT(
            CONCAT(p.BottleSize, 'ml x ', od.Quantity)
            ORDER BY p.BottleSize ASC
            SEPARATOR ', '
        ) AS ProductDetails

    FROM `order` o

    LEFT JOIN customer c
        ON o.CustomerID = c.CustomerID

    LEFT JOIN order_details od
        ON o.OrderID = od.OrderID

    LEFT JOIN product p
        ON od.ProductID = p.ProductID

    GROUP BY
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge,
        c.Fullname,
        c.DeliveryAddress

    ORDER BY o.OrderDate DESC, o.OrderID DESC
";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $deliveries[] = $row;
    }
} else {
    $databaseError = true;
}

/* =====================================
   NOTIFICATION DATA
===================================== */
$notifications = [];
$recentOrders = [];

/* PENDING ORDERS */
if ($pendingCount > 0) {
    $notifications[] = [
        'id' => 'pending-orders',
        'title' => 'Pending Orders',
        'message' => $pendingCount . ' order(s) are waiting for processing.',
        'icon' => '!',
        'link' => 'manage_orders.php'
    ];
}

/* IN TRANSIT ORDERS */
if ($transitCount > 0) {
    $notifications[] = [
        'id' => 'transit-orders',
        'title' => 'Delivery Updates',
        'message' => $transitCount . ' order(s) are currently in transit.',
        'icon' => '↗',
        'link' => 'delivery_tracking.php'
    ];
}

/* LATEST CUSTOMER ORDER */
$latestResult = $conn->query("
    SELECT OrderID, OrderDate
    FROM `order`
    ORDER BY OrderDate DESC, OrderID DESC
    LIMIT 1
");

if ($latestResult) {
    while ($row = $latestResult->fetch_assoc()) {
        $recentOrders[] = $row;
    }
} else {
    $databaseError = true;
}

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

/* =====================================
   STATUS CLASS
===================================== */
function getStatusClass($status) {
    $status = strtolower(trim((string)$status));

    if ($status === 'pending') return 'pending';
    if ($status === 'processing') return 'processing';

    if (
        $status === 'in transit' ||
        $status === 'transit' ||
        $status === 'out for delivery' ||
        $status === 'shipped'
    ) {
        return 'transit';
    }

    if ($status === 'delivered') return 'delivered';

    return 'processing';
}

/* =====================================
   DISPLAY DELIVERY METHOD
===================================== */
function displayDeliveryMethod($method) {
    if (empty($method)) return '-';

    $method = strtolower(trim((string)$method));

    if (
        strpos($method, 'company') !== false ||
        strpos($method, 'own') !== false
    ) {
        return 'Company Lorry';
    }

    if (
        strpos($method, 'rental') !== false ||
        strpos($method, 'rent') !== false
    ) {
        return 'Rented Lorry';
    }

    return ucwords($method);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AquaTrack | Delivery Tracking</title>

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
button, input, select { font-family: inherit; }

.dashboard {
    display: flex;
    min-height: 100vh;
}

/* =====================================
   SIDEBAR - SAME AS MANAGE STOCK
===================================== */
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
    flex-shrink: 0;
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
    transition: .2s;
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
    flex-shrink: 0;
}

.sidebar-bottom {
    margin-top: auto;
    width: 100%;
    transform: translateY(-15px);
    padding-bottom: 20px;
}

.logout-link {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #c8dce6;
    font-size: 12px;
    padding: 8px 6px;
}

.logout-link:hover {
    background: #124d70;
    border-radius: 7px;
}

.logout-icon {
    font-size: 17px;
    line-height: 1;
}

/* =====================================
   MAIN CONTENT
===================================== */
.main-content {
    flex: 1;
    min-width: 0;
}

/* =====================================
   TOPBAR
===================================== */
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

/* =====================================
   NOTIFICATIONS - SAME AS MANAGE STOCK
===================================== */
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
    display: flex;
    align-items: center;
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
}

.notification-item:hover { background: #f5fafc; }

.notification-item.is-read { opacity: .55; }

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
    line-height: 1.5;
}

.notification-empty {
    padding: 22px 16px;
    text-align: center;
}

.notification-empty strong {
    font-size: 12px;
    color: #078dcc;
}

.notification-empty p {
    margin-top: 6px;
    color: #8299a7;
    font-size: 10px;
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

/* =====================================
   PAGE CONTENT
===================================== */
.content {
    padding: 25px 28px;
    max-width: 1400px;
    margin: auto;
}

.page-header {
    margin-bottom: 22px;
}

.eyebrow {
    color: #078dcc;
    font-size: 9px;
    font-weight: bold;
    letter-spacing: 1.4px;
    margin-bottom: 8px;
}

.page-header h1 {
    font-size: 20px;
    font-weight: 500;
    color: #173e56;
    margin-bottom: 7px;
}

.page-header p {
    font-size: 10px;
    color: #8299a7;
}

/* MESSAGES */
.message {
    padding: 11px 14px;
    border-radius: 7px;
    margin-bottom: 15px;
    font-size: 10px;
}

.success-message {
    background: #e7f8ef;
    color: #258451;
}

.error-message {
    background: #fff0ee;
    color: #bd5147;
}

.database-message {
    background: #fff5df;
    color: #94700b;
    border: 1px solid #f0e2b6;
    padding: 11px 14px;
    border-radius: 7px;
    margin-bottom: 15px;
    font-size: 10px;
}

/* =====================================
   DELIVERY STATUS CARDS
===================================== */
.status-cards {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 14px;
}

.status-card {
    background: white;
    border: 1px solid #e6eef2;
    border-radius: 10px;
    padding: 14px;
    display: flex;
    align-items: center;
    gap: 11px;
    min-height: 65px;
}

.status-icon {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
}

.pending-icon {
    background: #fff5df;
    color: #c18b20;
}

.processing-icon {
    background: #e5f6fb;
    color: #078dcc;
}

.transit-icon {
    background: #fff1e5;
    color: #d58a37;
}

.delivered-icon {
    background: #e7f8ef;
    color: #29945e;
}

.status-info p {
    font-size: 8px;
    color: #8299a7;
    margin-bottom: 5px;
}

.status-info h2 {
    font-size: 18px;
    color: #173e56;
}

/* DELIVERY INFORMATION */
.delivery-info {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 15px;
}

.info-card {
    background: white;
    border: 1px solid #e6eef2;
    border-radius: 9px;
    padding: 13px;
    display: flex;
    align-items: center;
    gap: 11px;
}

.info-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: #e5f6fb;
    color: #078dcc;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 15px;
    flex-shrink: 0;
}

.info-content h4 {
    color: #8299a7;
    font-size: 8px;
    margin-bottom: 4px;
}

.info-content p {
    color: #35546a;
    font-size: 9px;
    font-weight: bold;
}

/* DELIVERY CAPACITY */
.capacity-card {
    background: white;
    border: 1px solid #e6eef2;
    border-radius: 9px;
    padding: 13px 15px;
    margin-bottom: 15px;
}

.capacity-heading {
    font-size: 9px;
    font-weight: bold;
    color: #8299a7;
    margin-bottom: 10px;
}

.capacity-details {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
}

.capacity-item p {
    font-size: 8px;
    color: #91a4af;
    margin-bottom: 4px;
}

.capacity-item strong {
    font-size: 10px;
    color: #35546a;
}

/* =====================================
   DELIVERY TABLE
===================================== */
.delivery-panel {
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 12px;
    padding: 15px;
    width: 100%;
}

.delivery-tools {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 15px;
}

.search-box {
    flex: 1;
    position: relative;
}

.search-box span {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #91a4af;
    font-size: 13px;
}

.search-box input {
    width: 100%;
    height: 34px;
    border: 1px solid #edf1f3;
    background: #fafcfd;
    border-radius: 6px;
    outline: none;
    padding: 0 12px 0 32px;
    font-size: 9px;
    color: #35546a;
}

.search-box input:focus,
.status-filter:focus {
    border-color: #078dcc;
}

.status-filter {
    width: 145px;
    height: 34px;
    border: 1px solid #edf1f3;
    background: white;
    border-radius: 6px;
    outline: none;
    padding: 0 10px;
    font-size: 9px;
    color: #35546a;
}

.table-container {
    width: 100%;
    overflow-x: auto;
}

.delivery-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
}

.delivery-table th {
    text-align: left;
    color: #91a4af;
    font-size: 7px;
    font-weight: bold;
    padding: 11px 7px;
    border-bottom: 1px solid #edf2f5;
    white-space: nowrap;
}

.delivery-table td {
    color: #35546a;
    font-size: 8px;
    padding: 13px 7px;
    border-bottom: 1px solid #f0f3f5;
    vertical-align: middle;
}

.delivery-table tbody tr:hover {
    background: #fbfdfe;
}

.order-code,
.customer-name,
.total-price {
    font-weight: bold;
    white-space: nowrap;
}

.product-details {
    min-width: 100px;
    line-height: 1.5;
}

.delivery-address {
    min-width: 120px;
    max-width: 160px;
    line-height: 1.5;
}

.delivery-method {
    min-width: 85px;
    line-height: 1.5;
}

.status-badge {
    display: inline-block;
    padding: 5px 8px;
    border-radius: 15px;
    font-size: 7px;
    font-weight: bold;
    white-space: nowrap;
}

.status-badge.pending {
    background: #fff5df;
    color: #b77b12;
}

.status-badge.processing {
    background: #eaf2ff;
    color: #4779bc;
}

.status-badge.transit {
    background: #e5f6fb;
    color: #0784b9;
}

.status-badge.delivered {
    background: #e7f8ef;
    color: #258451;
}

.manage-button {
    border: none;
    background: transparent;
    color: #078dcc;
    font-size: 8px;
    font-weight: bold;
    cursor: pointer;
    white-space: nowrap;
}

.manage-button:hover {
    text-decoration: underline;
}

.empty-deliveries {
    text-align: center;
    padding: 30px;
    color: #91a4af;
    font-size: 10px;
}

/* =====================================
   MANAGE DELIVERY MODAL
===================================== */
.modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(4, 35, 55, .45);
    z-index: 2000;
    align-items: center;
    justify-content: center;
    padding: 15px;
}

.modal.show { display: flex; }

.modal-content {
    background: white;
    border-radius: 12px;
    width: 100%;
    max-width: 380px;
    padding: 22px;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

.modal-header h2 {
    color: #173e56;
    font-size: 16px;
}

.close-modal {
    border: none;
    background: transparent;
    color: #8299a7;
    font-size: 23px;
    cursor: pointer;
}

.modal-content label {
    display: block;
    color: #587486;
    font-size: 10px;
    margin-bottom: 7px;
}

.modal-content input,
.modal-content select {
    width: 100%;
    padding: 10px;
    border: 1px solid #dce8ee;
    border-radius: 6px;
    outline: none;
    margin-bottom: 15px;
    font-size: 11px;
}

.modal-submit {
    width: 100%;
    background: #078dcc;
    color: white;
    border: none;
    padding: 11px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: bold;
    cursor: pointer;
}

.modal-submit:hover { background: #056f9f; }

/* =====================================
   RESPONSIVE
===================================== */
@media (max-width: 950px) {
    .status-cards {
        grid-template-columns: repeat(2, minmax(0, 1fr));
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
    .logout-link span:not(.logout-icon) {
        display: none;
    }

    .sidebar nav a {
        justify-content: center;
        padding: 12px 5px;
    }

    .logout-link {
        justify-content: center;
        padding: 12px 5px;
    }

    .topbar {
        padding: 0 12px;
    }

    .topbar-search input {
        width: 100px;
    }

    .search-suggestions {
        width: 230px;
        left: -5px;
    }

    .admin-details {
        display: none;
    }

    .content {
        padding: 15px;
    }

    .delivery-tools {
        align-items: stretch;
        flex-direction: column;
    }

    .status-filter {
        width: 100%;
    }

    .delivery-info {
        grid-template-columns: 1fr;
    }

    .delivery-panel {
        padding: 11px;
    }

    .notification-dropdown {
        right: -45px;
        width: 320px;
    }
}

@media (max-width: 450px) {
    .status-cards {
        gap: 8px;
    }

    .status-card {
        padding: 10px;
        gap: 7px;
    }

    .status-icon {
        width: 29px;
        height: 29px;
        font-size: 13px;
    }

    .status-info p {
        font-size: 7px;
    }

    .status-info h2 {
        font-size: 16px;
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

        <nav id="sidebarMenu">

            <a href="admin_dashboard.php">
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

            <a href="delivery_tracking.php" class="active">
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
    <span class="nav-icon">✉</span>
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

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <!-- TOPBAR -->
        <header class="topbar">

            <div class="topbar-search">
                <span>⌕</span>

                <input
                    type="text"
                    id="pageSearch"
                    placeholder="Search menu..."
                    autocomplete="off"
                    aria-label="Search menu">

                <div class="search-suggestions"
                     id="searchSuggestions"></div>
            </div>

            <div class="topbar-right">

                <!-- NOTIFICATION -->
                <div class="notification-wrapper">

                    <button type="button"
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
                            <span class="notification-dot"
                                  id="notificationDot"></span>
                        <?php endif; ?>

                    </button>

                    <div class="notification-dropdown"
                         id="notificationDropdown">

                        <div class="notification-header">

                            <strong id="notificationCountLabel">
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

                <!-- ADMIN PROFILE -->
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

        <!-- PAGE CONTENT -->
        <div class="content">

            <div class="page-header">
                <p class="eyebrow">FULFILMENT OPERATIONS</p>
                <h1>Delivery Tracking</h1>
                <p>
                    Monitor active deliveries and update progress from delivery reports.
                </p>
            </div>

            <?php if ($databaseError): ?>
                <div class="database-message">
                    Some information could not be loaded.
                    Please check your database connection and table structure.
                </div>
            <?php endif; ?>

            <?php if ($successMessage): ?>
                <div class="message success-message">
                    <?= e($successMessage) ?>
                </div>
            <?php endif; ?>

            <?php if ($errorMessage): ?>
                <div class="message error-message">
                    <?= e($errorMessage) ?>
                </div>
            <?php endif; ?>

            <!-- STATUS CARDS -->
            <section class="status-cards">

                <div class="status-card">
                    <div class="status-icon pending-icon">⏱</div>
                    <div class="status-info">
                        <p>Pending</p>
                        <h2><?= number_format($pendingCount) ?></h2>
                    </div>
                </div>

                <div class="status-card">
                    <div class="status-icon processing-icon">🛒</div>
                    <div class="status-info">
                        <p>Processing</p>
                        <h2><?= number_format($processingCount) ?></h2>
                    </div>
                </div>

                <div class="status-card">
                    <div class="status-icon transit-icon">🚚</div>
                    <div class="status-info">
                        <p>In Transit</p>
                        <h2><?= number_format($transitCount) ?></h2>
                    </div>
                </div>

                <div class="status-card">
                    <div class="status-icon delivered-icon">✓</div>
                    <div class="status-info">
                        <p>Delivered</p>
                        <h2><?= number_format($deliveredCount) ?></h2>
                    </div>
                </div>

            </section>

            <!-- DELIVERY COST INFORMATION -->
            <section class="delivery-info">

                <div class="info-card">
                    <div class="info-icon">🚚</div>
                    <div class="info-content">
                        <h4>COMPANY LORRY</h4>
                        <p>Approx. RM 1.20 / carton</p>
                    </div>
                </div>

                <div class="info-card">
                    <div class="info-icon">🚛</div>
                    <div class="info-content">
                        <h4>RENTED LORRY</h4>
                        <p>Approx. RM 2.00 / carton</p>
                    </div>
                </div>

            </section>

            <!-- DELIVERY CAPACITY -->
            <section class="capacity-card">

                <p class="capacity-heading">DELIVERY CAPACITY</p>

                <div class="capacity-details">

                    <div class="capacity-item">
                        <p>3-ton lorry capacity</p>
                        <strong>Up to 150 cartons</strong>
                    </div>

                    <div class="capacity-item">
                        <p>5-ton lorry capacity</p>
                        <strong>Up to 300 cartons</strong>
                    </div>

                </div>

            </section>

            <!-- DELIVERY TABLE -->
            <section class="delivery-panel">

                <div class="delivery-tools">

                    <div class="search-box">
                        <span>⌕</span>

                        <input type="text"
                               id="deliverySearch"
                               placeholder="Search Order ID or customer name..."
                               autocomplete="off">
                    </div>

                    <select id="statusFilter" class="status-filter">

                        <option value="all">All Status</option>
                        <option value="pending">Pending</option>
                        <option value="processing">Processing</option>
                        <option value="in transit">In Transit</option>
                        <option value="delivered">Delivered</option>

                    </select>

                </div>

                <div class="table-container">

                    <table class="delivery-table" id="deliveryTable">

                        <thead>
                            <tr>
                                <th>ORDER ID</th>
                                <th>CUSTOMER</th>
                                <th>ORDER DATE</th>
                                <th>PRODUCT DETAILS</th>
                                <th>CARTONS</th>
                                <th>DELIVERY METHOD</th>
                                <th>TOTAL PRICE</th>
                                <th>DELIVERY ADDRESS</th>
                                <th>STATUS</th>
                                <th>ACTIONS</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (!empty($deliveries)): ?>

                                <?php foreach ($deliveries as $delivery): ?>

                                    <tr>

                                        <td class="order-code">
                                            <?= e($delivery['OrderID']) ?>
                                        </td>

                                        <td class="customer-name">
                                            <?= e($delivery['Fullname'] ?? 'Customer') ?>
                                        </td>

                                        <td>
                                            <?= !empty($delivery['OrderDate'])
                                                ? date('d M Y', strtotime($delivery['OrderDate']))
                                                : '-' ?>
                                        </td>

                                        <td class="product-details">
                                            <?= e($delivery['ProductDetails'] ?? '-') ?>
                                        </td>

                                        <td>
                                            <?= number_format((int)$delivery['TotalCartons']) ?>
                                        </td>

                                        <td class="delivery-method">
                                            <?= e(displayDeliveryMethod($delivery['DeliveryMethod'])) ?>
                                        </td>

                                        <td class="total-price">
                                            RM <?= number_format((float)$delivery['TotalAmount'], 2) ?>
                                        </td>

                                        <td class="delivery-address">
                                            <?= e($delivery['DeliveryAddress'] ?? '-') ?>
                                        </td>

                                        <td>
                                            <span class="status-badge <?= e(getStatusClass($delivery['OrderStatus'])) ?>">
                                                <?= e($delivery['OrderStatus']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <button
                                                type="button"
                                                class="manage-button"
                                                onclick='openManageModal(
                                                    <?= (int)$delivery['OrderID'] ?>,
                                                    <?= json_encode(
                                                        $delivery['OrderStatus'],
                                                        JSON_HEX_APOS |
                                                        JSON_HEX_QUOT |
                                                        JSON_HEX_TAG |
                                                        JSON_HEX_AMP
                                                    ) ?>
                                                )'>
                                                ✎ Manage
                                            </button>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="10" class="empty-deliveries">
                                        No delivery records available.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <p id="deliveryNoResult"
                   class="empty-deliveries"
                   style="display:none;">
                    No matching delivery records found.
                </p>

            </section>

        </div>

    </main>

</div>

<!-- MANAGE DELIVERY MODAL -->
<div class="modal" id="manageDeliveryModal">

    <div class="modal-content">

        <div class="modal-header">

            <h2>Manage Delivery</h2>

            <button type="button"
                    class="close-modal"
                    onclick="closeManageModal()">
                &times;
            </button>

        </div>

        <form method="POST">

            <input type="hidden"
                   name="update_delivery_status"
                   value="1">

            <input type="hidden"
                   name="order_id"
                   id="manageOrderID">

            <label>Order ID</label>

            <input type="text"
                   id="displayOrderID"
                   readonly>

            <label>Delivery Status</label>

            <select name="order_status"
                    id="manageOrderStatus"
                    required>

                <option value="Pending">Pending</option>
                <option value="Processing">Processing</option>
                <option value="In Transit">In Transit</option>
                <option value="Delivered">Delivered</option>

            </select>

            <button type="submit" class="modal-submit">
                Update Delivery Status
            </button>

        </form>

    </div>

</div>

<script>
/* =====================================
   MANAGE DELIVERY MODAL
===================================== */
function openManageModal(orderID, currentStatus) {

    document.getElementById('manageOrderID').value = orderID;

    document.getElementById('displayOrderID').value =
        'Order #' + orderID;

    const statusSelect =
        document.getElementById('manageOrderStatus');

    const normalizedStatus =
        String(currentStatus).toLowerCase().trim();

    if (
        normalizedStatus === 'out for delivery' ||
        normalizedStatus === 'transit' ||
        normalizedStatus === 'shipped'
    ) {
        statusSelect.value = 'In Transit';
    } else {
        statusSelect.value = currentStatus;
    }

    document
        .getElementById('manageDeliveryModal')
        .classList.add('show');
}

function closeManageModal() {
    document
        .getElementById('manageDeliveryModal')
        .classList.remove('show');
}

/* CLOSE MODAL WHEN CLICKING OUTSIDE */
window.addEventListener('click', function(event) {

    const modal =
        document.getElementById('manageDeliveryModal');

    if (event.target === modal) {
        closeManageModal();
    }

});

/* =====================================
   DELIVERY SEARCH AND FILTER
===================================== */
function filterDeliveries() {

    const searchValue = document
        .getElementById('deliverySearch')
        .value.toLowerCase().trim();

    const statusValue = document
        .getElementById('statusFilter')
        .value.toLowerCase();

    const rows = document.querySelectorAll(
        '#deliveryTable tbody tr'
    );

    let visibleCount = 0;

    rows.forEach(function(row) {

        const rowText = row.textContent.toLowerCase();
        const statusCell = row.cells[8];

        const rowStatus = statusCell
            ? statusCell.textContent.toLowerCase().trim()
            : '';

        const matchesSearch =
            rowText.includes(searchValue);

        const matchesStatus =
            statusValue === 'all' ||
            rowStatus === statusValue ||
            (
                statusValue === 'in transit' &&
                (
                    rowStatus === 'transit' ||
                    rowStatus === 'out for delivery' ||
                    rowStatus === 'shipped'
                )
            );

        const showRow = matchesSearch && matchesStatus;

        row.style.display = showRow ? '' : 'none';

        if (showRow && statusCell) {
            visibleCount++;
        }

    });

    const noResult = document.getElementById('deliveryNoResult');

    if (noResult) {
        noResult.style.display =
            visibleCount === 0 ? 'block' : 'none';
    }
}

document
    .getElementById('deliverySearch')
    .addEventListener('input', filterDeliveries);

document
    .getElementById('statusFilter')
    .addEventListener('change', filterDeliveries);

/* =====================================
   PAGE SEARCH SUGGESTIONS
   SAME AS MANAGE STOCK
===================================== */
const pageSearch = document.getElementById('pageSearch');

const searchSuggestions =
    document.getElementById('searchSuggestions');

const menuItems = Array.from(
    document.querySelectorAll('#sidebarMenu a')
);

let selectedSuggestion = -1;

function setSelectedSuggestion(index) {

    const suggestions =
        searchSuggestions.querySelectorAll('.search-suggestion');

    suggestions.forEach(item =>
        item.classList.remove('selected')
    );

    if (index >= 0 && index < suggestions.length) {
        selectedSuggestion = index;
        suggestions[index].classList.add('selected');
    }
}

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

        const noResult = document.createElement('div');

        noResult.className = 'search-no-result';
        noResult.textContent = 'No matching menu found.';

        searchSuggestions.appendChild(noResult);
        searchSuggestions.classList.add('show');

        return;
    }

    matches.forEach((item, index) => {

        const suggestion = document.createElement('div');

        suggestion.className = 'search-suggestion';

        const icon = document.createElement('span');

        icon.className = 'suggestion-icon';

        icon.textContent =
            item.querySelector('.nav-icon').textContent;

        const label = document.createElement('span');

        label.textContent =
            item.querySelector('span:not(.nav-icon)').textContent;

        suggestion.appendChild(icon);
        suggestion.appendChild(label);

        suggestion.addEventListener('click', function() {
            window.location.href = item.href;
        });

        suggestion.addEventListener('mouseenter', function() {
            setSelectedSuggestion(index);
        });

        searchSuggestions.appendChild(suggestion);

    });

    searchSuggestions.classList.add('show');
}

pageSearch.addEventListener('input', showSearchSuggestions);
pageSearch.addEventListener('focus', showSearchSuggestions);

pageSearch.addEventListener('keydown', function(event) {

    const suggestions =
        searchSuggestions.querySelectorAll('.search-suggestion');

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

        if (
            selectedSuggestion >= 0 &&
            suggestions[selectedSuggestion]
        ) {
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
   SAME AS MANAGE STOCK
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

const notificationList =
    document.getElementById('notificationList');

const notificationStorageKey =
    'aquatrack_notifications_admin_<?= $adminID ?>';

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

function isNotificationRead(id) {
    return readNotifications.includes(id);
}

function saveReadNotifications() {

    try {

        localStorage.setItem(
            notificationStorageKey,
            JSON.stringify(readNotifications)
        );

    } catch (error) {

        console.error(
            'Unable to save notification status:',
            error
        );

    }
}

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

    if (notificationCountLabel) {

        notificationCountLabel.textContent =
            'Notifications (' + unreadCount + ')';

    }

    if (notificationDot) {

        notificationDot.style.display =
            unreadCount > 0 ? 'block' : 'none';

    }

    if (markAllRead) {

        markAllRead.textContent =
            unreadCount > 0
                ? 'Mark all as read'
                : 'All caught up';

    }

    let emptyMessage =
        notificationList.querySelector('.notification-empty');

    if (unreadCount === 0) {

        if (!emptyMessage) {

            emptyMessage = document.createElement('div');

            emptyMessage.className = 'notification-empty';

            emptyMessage.innerHTML = `
                <strong>You're all caught up!</strong>
                <p>There are no new order updates.</p>
            `;

            notificationList.appendChild(emptyMessage);

        }

    } else {

        if (emptyMessage) {
            emptyMessage.remove();
        }

    }

}

/* OPEN NOTIFICATION DROPDOWN */
notificationButton.addEventListener('click', function(event) {

    event.stopPropagation();

    notificationDropdown.classList.toggle('show');

});

/* CLOSE NOTIFICATION WHEN CLICKING OUTSIDE */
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
