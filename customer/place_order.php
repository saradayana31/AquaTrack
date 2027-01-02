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

$customerId = (int) $_SESSION['user_id'];
$customerName = $_SESSION['user_name'] ?? 'Customer';
$initials = strtoupper(substr(trim($customerName), 0, 2));

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get customer information
$stmt = $conn->prepare(
    "SELECT Fullname, Email, PhoneNo, DeliveryAddress
     FROM customer
     WHERE CustomerID = ?"
);

$stmt->bind_param("i", $customerId);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$customer) {
    die("Customer information could not be found.");
}

// Get products
$products = [];

$result = $conn->query(
    "SELECT ProductID, ProductName, BottleSize,
            BottlesPerCarton, UnitPrice, StockQuantity
     FROM product
     WHERE StockQuantity > 0
     ORDER BY BottleSize ASC"
);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

$error = $_SESSION['order_error'] ?? '';
unset($_SESSION['order_error']);

// Handle order submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die("Invalid request. Please refresh the page and try again.");
    }

    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
    $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);

    if (!$productId || !$quantity || $quantity < 1) {
        $_SESSION['order_error'] = "Please select a product and enter a valid quantity.";
        header("Location: place_order.php");
        exit();
    }

    if (
        empty($customer['PhoneNo']) ||
        empty($customer['DeliveryAddress'])
    ) {
        $_SESSION['order_error'] =
            "Please update your phone number and delivery address in My Profile before placing an order.";

        header("Location: place_order.php");
        exit();
    }

    try {

        $conn->begin_transaction();

        // Check product and lock stock row
        $stmt = $conn->prepare(
            "SELECT ProductID, UnitPrice, StockQuantity
             FROM product
             WHERE ProductID = ?
             FOR UPDATE"
        );

        $stmt->bind_param("i", $productId);
        $stmt->execute();

        $selectedProduct = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$selectedProduct) {
            throw new Exception("Selected product is not available.");
        }

        $stock = (int)$selectedProduct['StockQuantity'];

        if ($quantity > $stock) {
            throw new Exception(
                "Insufficient stock. Available stock: " . $stock . " cartons."
            );
        }

        $unitPrice = (float)$selectedProduct['UnitPrice'];
        $subtotal = $unitPrice * $quantity;

        // Delivery charge: RM1.20 per carton
        $deliveryRate = 1.20;
        $deliveryCharge = $deliveryRate * $quantity;

        $totalAmount = $subtotal + $deliveryCharge;

        // Create order
        $orderStatus = "Pending";
        $deliveryMethod = "COD";

        $stmt = $conn->prepare(
            "INSERT INTO `order`
            (OrderDate, TotalAmount, OrderStatus,
             DeliveryMethod, DeliveryCharge, CustomerID)
            VALUES (NOW(), ?, ?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "dssdi",
            $totalAmount,
            $orderStatus,
            $deliveryMethod,
            $deliveryCharge,
            $customerId
        );

        $stmt->execute();
        $orderId = $conn->insert_id;
        $stmt->close();

        // Insert order details
        $stmt = $conn->prepare(
            "INSERT INTO order_details
            (OrderID, ProductID, Quantity, Subtotal)
            VALUES (?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "iiid",
            $orderId,
            $productId,
            $quantity,
            $subtotal
        );

        $stmt->execute();
        $stmt->close();

        // Deduct stock
        $stmt = $conn->prepare(
            "UPDATE product
             SET StockQuantity = StockQuantity - ?
             WHERE ProductID = ?"
        );

        $stmt->bind_param("ii", $quantity, $productId);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        header("Location: order_history.php?success=1");
        exit();
    } catch (Exception $exception) {

        $conn->rollback();

        $_SESSION['order_error'] = $exception->getMessage();

        header("Location: place_order.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>AquaTrack | Place Order</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f0f7fc;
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
            font-size: 21px;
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

        .search input {
            border: none;
            outline: none;
            font-size: 10px;
            width: 200px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        /* NOTIFICATION BELL */
        .notification-button {
            width: 34px;
            height: 34px;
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

        .notification-button svg {
            width: 20px;
            height: 20px;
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
            cursor: pointer;
        }

        .profile-dropdown {
            position: relative;
        }

        .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: 50px;
            width: 150px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, .12);
            z-index: 100;
            overflow: hidden;
        }

        .dropdown-menu.show {
            display: block;
        }

        .dropdown-menu a {
            display: block;
            padding: 11px 13px;
            font-size: 10px;
            color: #29485b;
        }

        .dropdown-menu a:hover {
            background: #f0f7fc;
        }

        /* PAGE CONTENT */
        .page-content {
            padding: 25px;
        }

        .page-heading {
            margin-bottom: 22px;
        }

        .page-heading h1 {
            font-size: 22px;
            color: #123b55;
            margin-bottom: 7px;
        }

        .page-heading p {
            font-size: 11px;
            color: #8299a7;
        }

        .breadcrumb {
            font-size: 10px;
            color: #8ba1ad;
            margin-bottom: 12px;
        }

        .breadcrumb a {
            color: #078dcc;
        }

        .order-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.5fr) minmax(260px, .8fr);
            gap: 20px;
            align-items: start;
        }

        .left-column {
            display: grid;
            gap: 20px;
        }

        .card {
            background: white;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 14px rgba(28, 71, 96, .05);
        }

        .card-title {
            font-size: 15px;
            color: #173e56;
            margin-bottom: 7px;
        }

        .card-subtitle {
            font-size: 10px;
            color: #91a4af;
            margin-bottom: 20px;
            line-height: 1.5;
        }

        .product-option {
            display: flex;
            align-items: center;
            gap: 13px;
            border: 1px solid #e4edf2;
            border-radius: 9px;
            padding: 14px;
            margin-bottom: 12px;
            cursor: pointer;
            transition: .2s;
        }

        .product-option:hover {
            border-color: #078dcc;
            background: #f7fcff;
        }

        .product-option input {
            accent-color: #078dcc;
            width: 15px;
            height: 15px;
        }

        .product-info {
            flex: 1;
        }

        .product-info h3 {
            font-size: 12px;
            color: #23485e;
            margin-bottom: 5px;
        }

        .product-info p {
            font-size: 9px;
            color: #8ca0ac;
        }

        .product-price {
            text-align: right;
        }

        .product-price strong {
            display: block;
            font-size: 12px;
            color: #078dcc;
            margin-bottom: 5px;
        }

        .product-price span {
            font-size: 9px;
            color: #8ca0ac;
        }

        .field {
            margin-bottom: 17px;
        }

        .field label {
            display: block;
            font-size: 10px;
            font-weight: bold;
            color: #36566a;
            margin-bottom: 7px;
        }

        .field input,
        .field textarea {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #dce8ee;
            border-radius: 7px;
            outline: none;
            font-size: 10px;
            color: #36566a;
            background: white;
        }

        .field input:focus,
        .field textarea:focus {
            border-color: #078dcc;
        }

        .field input[readonly],
        .field textarea[readonly] {
            background: #f7fafc;
            color: #718895;
        }

        .field textarea {
            resize: vertical;
            min-height: 65px;
        }

        .summary-card {
            position: sticky;
            top: 20px;
        }

        .summary-line {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 0;
            border-bottom: 1px solid #edf2f5;
            font-size: 10px;
            color: #8299a7;
        }

        .summary-line strong {
            color: #315267;
            text-align: right;
        }

        .summary-total {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 17px 0;
            font-size: 12px;
            font-weight: bold;
            color: #173e56;
        }

        .summary-total strong {
            font-size: 18px;
            color: #078dcc;
        }

        .payment-box {
            background: #eff9fd;
            border: 1px solid #d9f0fa;
            border-radius: 8px;
            padding: 13px;
            margin: 10px 0 18px;
        }

        .payment-box strong {
            display: block;
            font-size: 10px;
            color: #087eae;
            margin-bottom: 6px;
        }

        .payment-box p {
            font-size: 9px;
            color: #6e8b9b;
            line-height: 1.5;
        }

        .confirm-button {
            width: 100%;
            border: none;
            border-radius: 7px;
            background: #078dcc;
            color: white;
            padding: 13px;
            font-size: 11px;
            font-weight: bold;
            cursor: pointer;
            transition: .2s;
        }

        .confirm-button:hover {
            background: #056f9f;
        }

        .error-message {
            background: #fff0f0;
            color: #c0392b;
            border: 1px solid #f4caca;
            border-radius: 7px;
            padding: 12px;
            font-size: 10px;
            margin-bottom: 18px;
        }

        .empty-products {
            text-align: center;
            padding: 35px 15px;
            color: #8197a4;
            font-size: 11px;
        }

        /* SMALL CHAT BUTTON */
        .chat-button {
            position: fixed;
            right: 25px;
            bottom: 22px;
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: #078dcc;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 13px rgba(7, 141, 204, .25);
            z-index: 999;
            transition: .2s;
        }

        .chat-button:hover {
            background: #056f9f;
            transform: translateY(-2px);
        }

        .chat-button svg {
            width: 21px;
            height: 21px;
        }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            .order-layout {
                grid-template-columns: 1fr;
            }

            .summary-card {
                position: static;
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
            .logout-link span {
                display: none;
            }

            .sidebar nav a {
                justify-content: center;
                padding: 12px 5px;
            }

            .topbar {
                padding: 0 12px;
            }

            .search input {
                width: 110px;
            }

            .page-content {
                padding: 15px;
            }

            .card {
                padding: 16px;
            }

            .user-info {
                gap: 10px;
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

                <a href="place_order.php" class="active">
                    <span class="nav-icon">＋</span>
                    Place Order
                </a>

                <a href="track_order.php">
                    <span class="nav-icon">⌖</span>
                    Track Order
                </a>

                <a href="order_history.php">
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
                    <input type="text" placeholder="Search...">
                </div>

                <div class="user-info">

                    <!-- NOTIFICATION BELL -->
                    <button
                        type="button"
                        class="notification-button"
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

                    </button>

                    <div class="profile-dropdown">

                        <div class="avatar" id="profileAvatar">
                            <?= e($initials) ?>
                        </div>

                        <div class="dropdown-menu" id="dropdownMenu">
                            <a href="profile.php">My Profile</a>
                            <a href="order_history.php">Order History</a>
                            <a href="../logout.php">Logout</a>
                        </div>

                    </div>

                </div>

            </header>

            <!-- PAGE CONTENT -->
            <div class="page-content">

                <div class="breadcrumb">
                    <a href="customer-dashboard.php">Dashboard</a>
                    / Place Order
                </div>

                <div class="page-heading">
                    <h1>Place Order</h1>
                    <p>Select your bottled water product and confirm your order.</p>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="error-message">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <?php if (empty($products)): ?>

                    <div class="card empty-products">
                        <h3>No Products Available</h3>
                        <p>There are currently no products available for ordering.</p>
                    </div>

                <?php else: ?>

                    <form method="POST" action="place_order.php">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="order-layout">

                            <!-- LEFT SIDE -->
                            <div class="left-column">

                                <!-- PRODUCT SELECTION -->
                                <div class="card">

                                    <h2 class="card-title">
                                        Select Your Product
                                    </h2>

                                    <p class="card-subtitle">
                                        Choose the bottled water product you want to order.
                                    </p>

                                    <?php foreach ($products as $index => $product): ?>

                                        <label class="product-option">

                                            <input
                                                type="radio"
                                                name="product_id"
                                                value="<?= (int)$product['ProductID'] ?>"
                                                data-price="<?= e($product['UnitPrice']) ?>"
                                                data-stock="<?= (int)$product['StockQuantity'] ?>"
                                                data-size="<?= e($product['BottleSize']) ?>"
                                                <?= $index === 0 ? 'checked' : '' ?>
                                                required>

                                            <div class="product-info">

                                                <h3>
                                                    <?= e($product['ProductName']) ?>
                                                </h3>

                                                <p>
                                                    <?= e($product['BottleSize']) ?>ml
                                                    ·
                                                    <?= (int)$product['BottlesPerCarton'] ?>
                                                    bottles per carton
                                                </p>

                                                <p>
                                                    Available stock:
                                                    <?= (int)$product['StockQuantity'] ?>
                                                    cartons
                                                </p>

                                            </div>

                                            <div class="product-price">

                                                <strong>
                                                    RM <?= number_format((float)$product['UnitPrice'], 2) ?>
                                                </strong>

                                                <span>Per carton</span>

                                            </div>

                                        </label>

                                    <?php endforeach; ?>

                                    <div class="field" style="margin-top:22px;">

                                        <label for="quantity">
                                            Quantity (Cartons) *
                                        </label>

                                        <input
                                            type="number"
                                            id="quantity"
                                            name="quantity"
                                            min="1"
                                            value="1"
                                            required>

                                    </div>

                                </div>

                                <!-- DELIVERY DETAILS -->
                                <div class="card">

                                    <h2 class="card-title">
                                        Delivery Information
                                    </h2>

                                    <p class="card-subtitle">
                                        Please check your contact and delivery information.
                                        Update your profile if any details are incorrect.
                                    </p>

                                    <div class="field">

                                        <label>Customer Name</label>

                                        <input
                                            type="text"
                                            value="<?= e($customer['Fullname']) ?>"
                                            readonly>

                                    </div>

                                    <div class="field">

                                        <label>Email Address</label>

                                        <input
                                            type="email"
                                            value="<?= e($customer['Email']) ?>"
                                            readonly>

                                    </div>

                                    <div class="field">

                                        <label>Phone Number</label>

                                        <input
                                            type="text"
                                            value="<?= e($customer['PhoneNo']) ?>"
                                            readonly>

                                    </div>

                                    <div class="field">

                                        <label>Delivery Address</label>

                                        <textarea readonly><?= e($customer['DeliveryAddress']) ?></textarea>

                                    </div>

                                    <a
                                        href="profile.php"
                                        style="font-size:10px;color:#078dcc;font-weight:bold;">
                                        Edit delivery information →
                                    </a>

                                </div>

                            </div>

                            <!-- RIGHT SIDE -->
                            <div>

                                <div class="card summary-card">

                                    <h2 class="card-title">
                                        Order Summary
                                    </h2>

                                    <p class="card-subtitle">
                                        Review your order before confirmation.
                                    </p>

                                    <div class="summary-line">
                                        <span>Selected Product</span>
                                        <strong id="summaryProduct">500ml</strong>
                                    </div>

                                    <div class="summary-line">
                                        <span>Quantity</span>
                                        <strong id="summaryQuantity">1 carton</strong>
                                    </div>

                                    <div class="summary-line">
                                        <span>Price per Carton</span>
                                        <strong id="summaryPrice">RM 0.00</strong>
                                    </div>

                                    <div class="summary-line">
                                        <span>Subtotal</span>
                                        <strong id="summarySubtotal">RM 0.00</strong>
                                    </div>

                                    <div class="summary-line">
                                        <span>Delivery Charge</span>
                                        <strong id="summaryDelivery">RM 1.20</strong>
                                    </div>

                                    <div class="summary-total">
                                        <span>Grand Total</span>
                                        <strong id="summaryTotal">RM 0.00</strong>
                                    </div>

                                    <div class="payment-box">

                                        <strong>Cash on Delivery (COD)</strong>

                                        <p>
                                            Payment will be made upon delivery of your bottled water order.
                                        </p>

                                    </div>

                                    <button
                                        type="submit"
                                        class="confirm-button"
                                        onclick="return confirm('Are you sure you want to confirm this order?')">

                                        Confirm Order &nbsp; →

                                    </button>

                                </div>

                            </div>

                        </div>

                    </form>

                <?php endif; ?>

            </div>

        </main>

    </div>

    <!-- SMALL CHAT BUTTON -->
    <a href="support.php"
        class="chat-button"
        title="Customer Support"
        aria-label="Customer Support">

        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round">

            <path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8A8.5 8.5 0 0 1 8.7 3.9a8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5z" />

        </svg>

    </a>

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

            // Order calculation
            const productRadios = document.querySelectorAll(
                'input[name="product_id"]'
            );

            const quantityInput = document.getElementById("quantity");

            const summaryProduct = document.getElementById("summaryProduct");
            const summaryQuantity = document.getElementById("summaryQuantity");
            const summaryPrice = document.getElementById("summaryPrice");
            const summarySubtotal = document.getElementById("summarySubtotal");
            const summaryDelivery = document.getElementById("summaryDelivery");
            const summaryTotal = document.getElementById("summaryTotal");

            const deliveryRate = 1.20;

            function updateSummary() {

                const selected = document.querySelector(
                    'input[name="product_id"]:checked'
                );

                if (!selected) {
                    return;
                }

                const price = parseFloat(selected.dataset.price);
                const stock = parseInt(selected.dataset.stock);
                const size = selected.dataset.size;

                let quantity = parseInt(quantityInput.value);

                if (isNaN(quantity) || quantity < 1) {
                    quantity = 1;
                }

                quantityInput.max = stock;

                const subtotal = price * quantity;
                const delivery = deliveryRate * quantity;
                const total = subtotal + delivery;

                summaryProduct.textContent = size + "ml";
                summaryQuantity.textContent = quantity + " carton(s)";

                summaryPrice.textContent =
                    "RM " + price.toFixed(2);

                summarySubtotal.textContent =
                    "RM " + subtotal.toFixed(2);

                summaryDelivery.textContent =
                    "RM " + delivery.toFixed(2);

                summaryTotal.textContent =
                    "RM " + total.toFixed(2);

            }

            productRadios.forEach(function(radio) {
                radio.addEventListener("change", updateSummary);
            });

            quantityInput.addEventListener("input", updateSummary);

            updateSummary();

        });
    </script>

</body>

</html>