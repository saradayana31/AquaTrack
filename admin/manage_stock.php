<?php
session_start();
require_once '../db_connect.php';

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

$adminName = $_SESSION['user_name'] ?? 'Admin Muhammad';

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$successMessage = '';
$errorMessage = '';

/* HANDLE STOCK AND PRICE UPDATES */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $productID = (int)($_POST['product_id'] ?? 0);

    if ($productID <= 0) {
        $errorMessage = "Please select a valid product.";
    } elseif ($action === 'add_stock') {

        $quantity = (int)($_POST['quantity'] ?? 0);

        if ($quantity <= 0) {
            $errorMessage = "Please enter a valid stock quantity.";
        } else {
            $stmt = $conn->prepare("
                UPDATE product
                SET StockQuantity = StockQuantity + ?
                WHERE ProductID = ?
            ");

            $stmt->bind_param("ii", $quantity, $productID);

            if ($stmt->execute()) {
                $successMessage = "Stock successfully added.";
            } else {
                $errorMessage = "Unable to add stock.";
            }

            $stmt->close();
        }
    } elseif ($action === 'edit_stock') {

        $quantity = (int)($_POST['quantity'] ?? -1);

        if ($quantity < 0) {
            $errorMessage = "Stock quantity cannot be negative.";
        } else {
            $stmt = $conn->prepare("
                UPDATE product
                SET StockQuantity = ?
                WHERE ProductID = ?
            ");

            $stmt->bind_param("ii", $quantity, $productID);

            if ($stmt->execute()) {
                $successMessage = "Stock successfully updated.";
            } else {
                $errorMessage = "Unable to update stock.";
            }

            $stmt->close();
        }
    } elseif ($action === 'edit_price') {

        $price = (float)($_POST['price'] ?? 0);

        if ($price <= 0) {
            $errorMessage = "Please enter a valid price.";
        } else {
            $stmt = $conn->prepare("
                UPDATE product
                SET UnitPrice = ?
                WHERE ProductID = ?
            ");

            $stmt->bind_param("di", $price, $productID);

            if ($stmt->execute()) {
                $successMessage = "Product price successfully updated.";
            } else {
                $errorMessage = "Unable to update product price.";
            }

            $stmt->close();
        }
    }
}

/* GET PRODUCTS */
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
}

function stockStatus($quantity)
{
    return $quantity <= 50 ? 'Low Stock' : 'In Stock';
}

function stockClass($quantity)
{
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

        a {
            text-decoration: none;
        }

        button,
        input,
        select {
            font-family: inherit;
        }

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

        .logo-text h2 span {
            color: #38bdf0;
        }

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

        .notification-button {
            border: none;
            background: transparent;
            color: #8299a7;
            cursor: pointer;
        }

        .notification-button svg {
            width: 19px;
            height: 19px;
        }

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

        .add-stock-button:hover {
            background: #056f9f;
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

        .product-image .placeholder {
            font-size: 42px;
        }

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

        .stock-badge.healthy {
            color: #258451;
            background: #e7f8ef;
        }

        .stock-badge.low-stock {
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

        .small-action:hover {
            color: #056f9f;
        }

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

        .product-code {
            font-weight: bold;
        }

        .table-stock-status {
            display: inline-block;
            border-radius: 12px;
            padding: 5px 8px;
            font-size: 7px;
        }

        .table-stock-status.healthy {
            background: #e7f8ef;
            color: #258451;
        }

        .table-stock-status.low-stock {
            background: #fff5df;
            color: #b77b12;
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
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 15px;
        }

        .modal.show {
            display: flex;
        }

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
            .support-card,
            .logout-text {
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

            .page-header {
                align-items: flex-start;
            }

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

            <nav>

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

            </nav>

            <div class="sidebar-bottom">

                <div class="support-card">
                    <div class="support-icon">▣</div>
                    <h4>Need assistance?</h4>
                    <p>Our support team is here.</p>
                    <a href="support.php">Get help →</a>
                </div>

                <a href="../logout.php" class="logout-link">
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
                    <input type="text" placeholder="Search page...">
                </div>

                <div class="topbar-right">

                    <button type="button"
                        class="notification-button"
                        title="Notifications">

                        <svg viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round">

                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                            <path d="M10 21h4"></path>

                        </svg>

                    </button>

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

                                <span class="stock-badge <?= e(
                                                                stockClass((int)$product['StockQuantity'])
                                                            ) ?>">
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
                                        onclick="openStockModal(
                                        <?= (int)$product['ProductID'] ?>,
                                        <?= htmlspecialchars(
                                            json_encode($product['ProductName']),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    )">
                                        ▣ &nbsp; Edit Stock
                                    </button>

                                    <button type="button"
                                        class="small-action"
                                        onclick="openPriceModal(
                                        <?= (int)$product['ProductID'] ?>,
                                        <?= htmlspecialchars(
                                            json_encode($product['ProductName']),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>,
                                        <?= (float)$product['UnitPrice'] ?>
                                    )">
                                        ✎ &nbsp; Edit Price
                                    </button>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                    <?php if (empty($products)): ?>
                        <p class="empty-message">
                            No products available.
                        </p>
                    <?php endif; ?>

                </section>

                <!-- STOCK OVERVIEW -->
                <section class="stock-panel">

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
                                            <span class="table-stock-status <?= e(
                                                                                stockClass((int)$product['StockQuantity'])
                                                                            ) ?>">
                                                <?= e(stockStatus((int)$product['StockQuantity'])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <button type="button"
                                                class="adjust-button"
                                                onclick="openStockModal(
                                                <?= (int)$product['ProductID'] ?>,
                                                <?= htmlspecialchars(
                                                    json_encode($product['ProductName']),
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            )">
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
                <button type="button" class="close-modal"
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
                <button type="button" class="close-modal"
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
                <button type="button" class="close-modal"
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
        /* MODAL FUNCTIONS */

        function openModal(id) {
            document.getElementById(id).classList.add('show');
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('show');
        }

        /* EDIT STOCK */

        function openStockModal(id, name) {
            document.getElementById('stockProductID').value = id;
            document.getElementById('stockProductName').value = name;

            openModal('editStockModal');
        }

        /* EDIT PRICE */

        function openPriceModal(id, name, price) {
            document.getElementById('priceProductID').value = id;
            document.getElementById('priceProductName').value = name;
            document.getElementById('newPrice').value = price;

            openModal('editPriceModal');
        }

        /* SEARCH PRODUCT */

        function filterProducts() {

            const search = document
                .getElementById('productSearch')
                .value.toLowerCase();

            const rows = document
                .querySelectorAll('#stockTable tbody tr');

            rows.forEach(function(row) {
                row.style.display = row.textContent
                    .toLowerCase()
                    .includes(search) ? '' : 'none';
            });
        }

        /* CLOSE MODAL WHEN CLICKING OUTSIDE */

        window.addEventListener('click', function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('show');
            }
        });
    </script>

</body>

</html>