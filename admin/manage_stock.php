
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
   HANDLE STOCK AND PRICE UPDATES
===================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $productID = (int)($_POST['product_id'] ?? 0);

    // Check whether the product exists
    $checkProduct = $conn->prepare(
        "SELECT ProductID FROM product WHERE ProductID = ?"
    );

    if (!$checkProduct) {
        $errorMessage = "Unable to validate product.";
    } else {
        $checkProduct->bind_param("i", $productID);
        $checkProduct->execute();
        $productExists = $checkProduct->get_result()->num_rows > 0;
        $checkProduct->close();

        if ($productID <= 0 || !$productExists) {
            $errorMessage = "Please select a valid product.";
        } else {

            if ($action === 'add_stock') {

                $quantity = filter_var(
                    $_POST['quantity'] ?? null,
                    FILTER_VALIDATE_INT
                );

                if ($quantity === false || $quantity <= 0) {
                    $errorMessage = "Please enter a valid stock quantity.";
                } else {
                    $stmt = $conn->prepare("
                        UPDATE product
                        SET StockQuantity = StockQuantity + ?
                        WHERE ProductID = ?
                    ");

                    if ($stmt) {
                        $stmt->bind_param("ii", $quantity, $productID);

                        if ($stmt->execute()) {
                            $successMessage = "Stock successfully added.";
                        } else {
                            $errorMessage = "Unable to add stock.";
                        }

                        $stmt->close();
                    } else {
                        $errorMessage = "Unable to prepare stock update.";
                    }
                }

            } elseif ($action === 'edit_stock') {

                $quantity = filter_var(
                    $_POST['quantity'] ?? null,
                    FILTER_VALIDATE_INT
                );

                if ($quantity === false || $quantity < 0) {
                    $errorMessage = "Stock quantity cannot be negative.";
                } else {
                    $stmt = $conn->prepare("
                        UPDATE product
                        SET StockQuantity = ?
                        WHERE ProductID = ?
                    ");

                    if ($stmt) {
                        $stmt->bind_param("ii", $quantity, $productID);

                        if ($stmt->execute()) {
                            $successMessage = "Stock successfully updated.";
                        } else {
                            $errorMessage = "Unable to update stock.";
                        }

                        $stmt->close();
                    } else {
                        $errorMessage = "Unable to prepare stock update.";
                    }
                }

            } elseif ($action === 'edit_price') {

                $price = filter_var(
                    $_POST['price'] ?? null,
                    FILTER_VALIDATE_FLOAT
                );

                if ($price === false || $price <= 0) {
                    $errorMessage = "Please enter a valid price.";
                } else {
                    $stmt = $conn->prepare("
                        UPDATE product
                        SET UnitPrice = ?
                        WHERE ProductID = ?
                    ");

                    if ($stmt) {
                        $stmt->bind_param("di", $price, $productID);

                        if ($stmt->execute()) {
                            $successMessage = "Product price successfully updated.";
                        } else {
                            $errorMessage = "Unable to update product price.";
                        }

                        $stmt->close();
                    } else {
                        $errorMessage = "Unable to prepare price update.";
                    }
                }

            } else {
                $errorMessage = "Invalid update action.";
            }
        }
    }
}

/* =====================================
   DASHBOARD NOTIFICATION DATA
===================================== */

$totalOrders = 0;
$pendingOrders = 0;
$inTransitOrders = 0;
$recentOrders = [];
$notifications = [];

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

/* LATEST CUSTOMER ORDER */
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

/* LATEST ORDER NOTIFICATION */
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

/* =====================================
   GET PRODUCTS
===================================== */

$products = [];

$result = $conn->query("
    SELECT ProductID, ProductName, BottleSize,
           BottlesPerCarton, UnitPrice, StockQuantity
    FROM product
    ORDER BY BottleSize ASC
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
} else {
    $databaseError = true;
}

/* LOW STOCK NOTIFICATIONS */
foreach ($products as $product) {

    $quantity = (int)$product['StockQuantity'];

    if ($quantity <= 50) {
        $notifications[] = [
            'id' => 'low-stock-' . $product['ProductID'] . '-' . $quantity,
            'title' => 'Low Stock Alert',
            'message' => $product['ProductName'] .
                ' has only ' . $quantity . ' carton(s) remaining.',
            'icon' => '!',
            'link' => '#stock-overview'
        ];
    }
}

$notificationCount = count($notifications);

function stockStatus($quantity) {
    return $quantity <= 50 ? 'Low Stock' : 'In Stock';
}

function stockClass($quantity) {
    return $quantity <= 50 ? 'low-stock' : 'healthy';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AquaTrack | Manage Stock</title>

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

/* MAIN */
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

/* NOTIFICATIONS */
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
    color: #35546a;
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

/* PAGE CONTENT */
.content {
    padding: 25px 28px;
    max-width: 1400px;
    margin: auto;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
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

.add-stock-button {
    border: none;
    background: #078dcc;
    color: white;
    padding: 10px 15px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: bold;
    cursor: pointer;
}

.add-stock-button:hover { background: #056f9f; }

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

/* PRODUCT CARDS */
.product-cards {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}

.product-card {
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 12px;
    min-height: 153px;
    display: flex;
    overflow: hidden;
}

.product-image {
    width: 115px;
    min-width: 115px;
    background: #e7f7fc;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 10px;
}

.product-image img {
    max-width: 100%;
    max-height: 130px;
    object-fit: contain;
}

.product-image .placeholder { font-size: 42px; }

.product-info {
    flex: 1;
    min-width: 0;
    padding: 16px 13px;
}

.stock-badge {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 7px;
    font-weight: bold;
    margin-bottom: 9px;
}

.stock-badge.healthy,
.table-stock-status.healthy {
    color: #258451;
    background: #e7f8ef;
}

.stock-badge.low-stock,
.table-stock-status.low-stock {
    color: #b77b12;
    background: #fff5df;
}

.product-info h3 {
    font-size: 11px;
    color: #35546a;
    margin-bottom: 5px;
}

.product-subtitle {
    color: #91a4af;
    font-size: 7px;
    margin-bottom: 10px;
}

.product-statistics {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 7px;
    margin-bottom: 10px;
}

.product-stat {
    background: #f3f7f9;
    padding: 8px;
    border-radius: 5px;
}

.product-stat span {
    display: block;
    font-size: 7px;
    color: #91a4af;
    margin-bottom: 5px;
}

.product-stat strong {
    font-size: 11px;
    color: #35546a;
}

.product-actions {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.small-action {
    border: none;
    background: transparent;
    color: #078dcc;
    font-size: 8px;
    font-weight: bold;
    cursor: pointer;
}

.small-action:hover { color: #056f9f; }

/* STOCK OVERVIEW */
.stock-panel {
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 12px;
    padding: 15px;
    margin-top: 5px;
}

.stock-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
}

.stock-heading h2 {
    font-size: 11px;
    color: #35546a;
    margin-bottom: 5px;
}

.stock-heading p {
    font-size: 8px;
    color: #91a4af;
}

.product-search {
    width: 65%;
    max-width: 500px;
    border: 1px solid #edf1f3;
    background: #fafcfd;
    border-radius: 5px;
    padding: 8px 10px;
    outline: none;
    font-size: 9px;
}

.product-search:focus {
    border-color: #078dcc;
}

.table-container {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    color: #91a4af;
    font-size: 7px;
    text-align: left;
    padding: 12px 8px;
    border-bottom: 1px solid #edf2f5;
    letter-spacing: .4px;
}

td {
    color: #35546a;
    font-size: 8px;
    padding: 13px 8px;
    border-bottom: 1px solid #f0f3f5;
}

.product-code { font-weight: bold; }

.table-stock-status {
    display: inline-block;
    border-radius: 12px;
    padding: 5px 8px;
    font-size: 7px;
}

.adjust-button {
    border: none;
    background: transparent;
    color: #078dcc;
    font-size: 8px;
    cursor: pointer;
    font-weight: bold;
}

.empty-message {
    padding: 20px;
    text-align: center;
    color: #91a4af;
    font-size: 10px;
}

/* MODALS */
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
    max-width: 370px;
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

/* RESPONSIVE */
@media (max-width: 950px) {
    .product-cards {
        grid-template-columns: 1fr;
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

.logout-link {
    padding: 12px 5px;
    justify-content: center;
}

.sidebar nav a {
    justify-content: center;
    padding: 12px 5px;
}
    .sidebar-bottom {
    margin-top: auto;
    width: 100%;
    transform: translateY(-15px);
    padding-top: 0;
    padding-bottom: 20px;
}

    .logout-link {
        text-align: center;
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

    .page-header { align-items: flex-start; }

    .stock-heading {
        align-items: stretch;
        flex-direction: column;
    }

    .product-search {
        width: 100%;
        max-width: none;
    }

    .product-image {
        width: 90px;
        min-width: 90px;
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

            <a href="manage_stock.php" class="active">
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

                <!-- NOTIFICATION BUTTON -->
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

                    <!-- NOTIFICATION DROPDOWN -->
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

                <div>
                    <p class="eyebrow">WAREHOUSE CONTROL</p>
                    <h1>Manage Stock</h1>
                    <p>Update stock balances and customer-facing prices.</p>
                </div>

                <button type="button"
                        class="add-stock-button"
                        onclick="openModal('addStockModal')">
                    + &nbsp; Add Stock
                </button>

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

            <!-- PRODUCT CARDS -->
            <section class="product-cards">

                <?php foreach ($products as $product): ?>

                    <div class="product-card">

                        <div class="product-image">

                            <?php if ((int)$product['BottleSize'] === 500): ?>

                                <img src="../img/500ml.png"
                                     alt="500ml Bottled Water">

                            <?php elseif ((int)$product['BottleSize'] === 1500): ?>

                                <img src="../img/1500ml.png"
                                     alt="1500ml Bottled Water">

                            <?php else: ?>

                                <div class="placeholder">💧</div>

                            <?php endif; ?>

                        </div>

                        <div class="product-info">

                            <span class="stock-badge <?= e(stockClass((int)$product['StockQuantity'])) ?>">
                                <?= e(stockStatus((int)$product['StockQuantity'])) ?>
                            </span>

                            <h3>
                                <?= e($product['BottleSize']) ?>ml Bottled Water Carton
                            </h3>

                            <p class="product-subtitle">
                                <?= e($product['BottlesPerCarton']) ?> bottles per carton
                            </p>

                            <div class="product-statistics">

                                <div class="product-stat">
                                    <span>Current stock</span>
                                    <strong>
                                        <?= number_format((int)$product['StockQuantity']) ?>
                                        cartons
                                    </strong>
                                </div>

                                <div class="product-stat">
                                    <span>Unit price</span>
                                    <strong>
                                        RM <?= number_format((float)$product['UnitPrice'], 2) ?>
                                    </strong>
                                </div>

                            </div>

                            <div class="product-actions">

                                <button type="button"
                                        class="small-action"
                                        onclick='openStockModal(
                                            <?= (int)$product['ProductID'] ?>,
                                            <?= json_encode($product['ProductName'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>
                                        )'>
                                    ▣ &nbsp; Edit Stock
                                </button>

                                <button type="button"
                                        class="small-action"
                                        onclick='openPriceModal(
                                            <?= (int)$product['ProductID'] ?>,
                                            <?= json_encode($product['ProductName'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
                                            <?= (float)$product['UnitPrice'] ?>
                                        )'>
                                    ✎ &nbsp; Edit Price
                                </button>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

                <?php if (empty($products)): ?>
                    <p class="empty-message">No products available.</p>
                <?php endif; ?>

            </section>

            <!-- STOCK OVERVIEW -->
            <section class="stock-panel" id="stock-overview">

                <div class="stock-heading">

                    <div>
                        <h2>Stock Overview</h2>
                        <p>Live product stock and pricing</p>
                    </div>

                    <input type="text"
                           id="productSearch"
                           class="product-search"
                           placeholder="⌕  Search products..."
                           onkeyup="filterProducts()">

                </div>

                <div class="table-container">

                    <table id="stockTable">

                        <thead>
                            <tr>
                                <th>PRODUCT ID</th>
                                <th>PRODUCT NAME</th>
                                <th>CURRENT STOCK</th>
                                <th>UNIT PRICE</th>
                                <th>STOCK STATUS</th>
                                <th>ACTIONS</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($products as $product): ?>

                                <tr>

                                    <td class="product-code">
                                        <?php
                                        if ((int)$product['BottleSize'] === 500) {
                                            echo 'AGT-500';
                                        } elseif ((int)$product['BottleSize'] === 1500) {
                                            echo 'AGT-1500';
                                        } else {
                                            echo e($product['ProductID']);
                                        }
                                        ?>
                                    </td>

                                    <td><?= e($product['ProductName']) ?></td>

                                    <td>
                                        <?= number_format((int)$product['StockQuantity']) ?>
                                        cartons
                                    </td>

                                    <td>
                                        RM <?= number_format((float)$product['UnitPrice'], 2) ?>
                                    </td>

                                    <td>
                                        <span class="table-stock-status <?= e(stockClass((int)$product['StockQuantity'])) ?>">
                                            <?= e(stockStatus((int)$product['StockQuantity'])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <button type="button"
                                                class="adjust-button"
                                                onclick='openStockModal(
                                                    <?= (int)$product['ProductID'] ?>,
                                                    <?= json_encode($product['ProductName'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>
                                                )'>
                                            ✎ Adjust
                                        </button>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (empty($products)): ?>
                                <tr>
                                    <td colspan="6" class="empty-message">
                                        No stock records found.
                                    </td>
                                </tr>
                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </div>

    </main>

</div>

<!-- ADD STOCK MODAL -->
<div class="modal" id="addStockModal">

    <div class="modal-content">

        <div class="modal-header">
            <h2>Add Stock</h2>
            <button type="button"
                    class="close-modal"
                    onclick="closeModal('addStockModal')">&times;</button>
        </div>

        <form method="POST">

            <input type="hidden" name="action" value="add_stock">

            <label>Select Product</label>

            <select name="product_id" required>
                <option value="">Choose product</option>

                <?php foreach ($products as $product): ?>
                    <option value="<?= (int)$product['ProductID'] ?>">
                        <?= e($product['ProductName']) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <label>Quantity to Add (Cartons)</label>

            <input type="number"
                   name="quantity"
                   min="1"
                   step="1"
                   placeholder="Enter quantity"
                   required>

            <button type="submit" class="modal-submit">
                Add Stock
            </button>

        </form>

    </div>

</div>

<!-- EDIT STOCK MODAL -->
<div class="modal" id="editStockModal">

    <div class="modal-content">

        <div class="modal-header">
            <h2>Edit Stock</h2>
            <button type="button"
                    class="close-modal"
                    onclick="closeModal('editStockModal')">&times;</button>
        </div>

        <form method="POST">

            <input type="hidden" name="action" value="edit_stock">
            <input type="hidden" name="product_id" id="stockProductID">

            <label>Product</label>
            <input type="text" id="stockProductName" readonly>

            <label>New Stock Quantity (Cartons)</label>

            <input type="number"
                   name="quantity"
                   min="0"
                   step="1"
                   placeholder="Enter new stock quantity"
                   required>

            <button type="submit" class="modal-submit">
                Update Stock
            </button>

        </form>

    </div>

</div>

<!-- EDIT PRICE MODAL -->
<div class="modal" id="editPriceModal">

    <div class="modal-content">

        <div class="modal-header">
            <h2>Edit Price</h2>
            <button type="button"
                    class="close-modal"
                    onclick="closeModal('editPriceModal')">&times;</button>
        </div>

        <form method="POST">

            <input type="hidden" name="action" value="edit_price">
            <input type="hidden" name="product_id" id="priceProductID">

            <label>Product</label>
            <input type="text" id="priceProductName" readonly>

            <label>New Unit Price (RM)</label>

            <input type="number"
                   name="price"
                   id="newPrice"
                   min="0.01"
                   step="0.01"
                   placeholder="Enter new price"
                   required>

            <button type="submit" class="modal-submit">
                Update Price
            </button>

        </form>

    </div>

</div>

<script>
/* =====================================
   MODAL FUNCTIONS
===================================== */

function openModal(id) {
    document.getElementById(id).classList.add('show');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('show');
}

function openStockModal(id, name) {
    document.getElementById('stockProductID').value = id;
    document.getElementById('stockProductName').value = name;

    openModal('editStockModal');
}

function openPriceModal(id, name, price) {
    document.getElementById('priceProductID').value = id;
    document.getElementById('priceProductName').value = name;
    document.getElementById('newPrice').value = price;

    openModal('editPriceModal');
}

/* CLOSE MODAL WHEN CLICKING OUTSIDE */
window.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});

/* =====================================
   PRODUCT SEARCH
===================================== */

function filterProducts() {

    const search = document
        .getElementById('productSearch')
        .value.toLowerCase();

    const rows = document.querySelectorAll('#stockTable tbody tr');

    rows.forEach(function(row) {
        row.style.display = row.textContent
            .toLowerCase()
            .includes(search) ? '' : 'none';
    });
}

/* =====================================
   PAGE SEARCH SUGGESTIONS
===================================== */

const pageSearch = document.getElementById('pageSearch');
const searchSuggestions = document.getElementById('searchSuggestions');

const menuItems = Array.from(
    document.querySelectorAll('#sidebarMenu a')
);

let selectedSuggestion = -1;

function setSelectedSuggestion(index) {

    const suggestions =
        searchSuggestions.querySelectorAll('.search-suggestion');

    suggestions.forEach(item => item.classList.remove('selected'));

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
        console.error('Unable to save notification status:', error);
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
            unreadCount > 0 ? 'Mark all as read' : 'All caught up';
    }
}

/* OPEN NOTIFICATION DROPDOWN */
notificationButton.addEventListener('click', function(event) {
    event.stopPropagation();
    notificationDropdown.classList.toggle('show');
});

/* CLOSE DROPDOWN WHEN CLICKING OUTSIDE */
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

/* MARK ALL AS READ */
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
