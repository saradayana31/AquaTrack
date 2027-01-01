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

$customerName = $_SESSION['user_name'] ?? 'Customer';
$initials = strtoupper(substr(trim($customerName), 0, 2));

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Retrieve available products
$products = [];

$sql = "SELECT ProductID, ProductName, BottleSize,
               BottlesPerCarton, UnitPrice, StockQuantity
        FROM product
        ORDER BY BottleSize ASC";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>AquaTrack | Product Catalog</title>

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
            border-radius: 50%;
            transition: .2s;
        }

        .notification-button:hover {
            background: #edf7fb;
            color: #078dcc;
        }

        .notification-button svg {
            width: 21px;
            height: 21px;
        }

        /* PROFILE */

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
            box-shadow: 0 8px 24px rgba(21, 54, 76, .12);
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
            max-width: 1500px;
            margin: auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .eyebrow {
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 1.4px;
            color: #078dcc;
            margin-bottom: 8px;
        }

        .page-heading h1 {
            font-size: 25px;
            font-weight: 600;
            color: #15384f;
        }

        .page-heading p {
            font-size: 11px;
            color: #8297a5;
            margin-top: 7px;
        }

        .start-button {
            background: #078dcc;
            color: white;
            border-radius: 9px;
            padding: 13px 17px;
            font-size: 10px;
            font-weight: bold;
            white-space: nowrap;
        }

        .start-button:hover,
        .product-button:hover {
            background: #056e9f;
        }

        /* HERO BANNER */

        .hero-banner {
            min-height: 130px;
            padding: 23px 28px;
            border-radius: 14px;
            background: linear-gradient(110deg, #073b5b, #0789b9);
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 20px;
        }

        .hero-text {
            max-width: 68%;
        }

        .hero-label {
            font-size: 9px;
            color: #a4e5f5;
            letter-spacing: 1.2px;
            font-weight: bold;
        }

        .hero-text h2 {
            font-size: 21px;
            font-weight: 600;
            margin: 10px 0 8px;
        }

        .hero-text p {
            font-size: 10px;
            line-height: 1.6;
            color: #d5edf5;
        }

        .hero-features {
            display: flex;
            flex-direction: column;
            gap: 11px;
            font-size: 10px;
            color: #e1f5fa;
            padding-left: 25px;
            border-left: 1px solid rgba(255, 255, 255, .35);
        }

        .hero-features span {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* PRODUCT CARDS */

        .product-section {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 17px;
        }

        .product-card {
            min-width: 0;
            min-height: 285px;
            background: white;
            border: 1px solid #e6eff4;
            border-radius: 14px;
            overflow: hidden;
            display: grid;
            grid-template-columns: 39% 61%;
            padding: 10px;
            box-shadow: 0 5px 18px rgba(26, 75, 99, .06);
        }

        .product-image {
            position: relative;
            background: linear-gradient(145deg, #e5f8fc, #c5e9f4);
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 260px;
            border-radius: 10px;
            overflow: hidden;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            min-height: 260px;
            object-fit: contain;
            padding: 8px;
        }

        .product-tag {
            position: absolute;
            top: 12px;
            left: 10px;
            background: #078dcc;
            color: white;
            padding: 6px 9px;
            border-radius: 6px;
            font-size: 7px;
            font-weight: bold;
            z-index: 2;
        }

        .product-info {
            padding: 13px 15px;
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .product-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 5px;
            font-size: 8px;
            color: #278d69;
            margin-bottom: 12px;
        }

        .product-id {
            color: #a4b1b9;
            font-size: 7px;
        }

        .product-info h2 {
            font-size: 16px;
            font-weight: 600;
            color: #294b60;
            margin-bottom: 8px;
            line-height: 1.35;
        }

        .product-description {
            color: #8297a5;
            font-size: 10px;
            line-height: 1.5;
            min-height: 42px;
            margin-bottom: 12px;
        }

        .product-detail {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            padding: 8px 0;
            font-size: 9px;
            color: #8297a5;
            border-top: 1px solid #edf2f5;
        }

        .product-detail strong {
            color: #35566b;
        }

        .product-price {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-top: 1px solid #edf2f5;
            padding-top: 10px;
            margin-top: auto;
            font-size: 9px;
            color: #8297a5;
        }

        .product-price strong {
            font-size: 17px;
            color: #087fb6;
        }

        .product-button {
            display: block;
            text-align: center;
            margin-top: 12px;
            background: #078dcc;
            color: white;
            border-radius: 8px;
            padding: 12px 8px;
            font-size: 10px;
            font-weight: bold;
        }

        .out-of-stock {
            display: block;
            text-align: center;
            margin-top: 12px;
            background: #e9eef1;
            color: #82939d;
            border-radius: 8px;
            padding: 12px;
            font-size: 10px;
            font-weight: bold;
        }

        /* PRODUCT HELP */

        .product-help {
            background: white;
            border: 1px solid #e6eff4;
            border-radius: 13px;
            padding: 17px;
            margin-top: 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .help-left {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .help-icon {
            width: 40px;
            height: 40px;
            background: #e5f6fb;
            color: #248eaf;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
        }

        .help-left h3 {
            font-size: 11px;
            color: #35566b;
            margin-bottom: 5px;
        }

        .help-left p {
            font-size: 9px;
            color: #98a9b2;
        }

        .help-link {
            color: #34566b;
            font-size: 10px;
            font-weight: bold;
            white-space: nowrap;
            border: 1px solid #dce8ee;
            border-radius: 8px;
            padding: 11px 15px;
        }

        .help-link:hover {
            background: #f0f8fc;
        }

        .empty-products {
            grid-column: 1 / -1;
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 12px;
            color: #849ba8;
            font-size: 12px;
        }

        /* SMALL CHAT BUTTON */

        .chat-button {
            position: fixed;
            right: 22px;
            bottom: 20px;
            width: 42px;
            height: 42px;
            background: #078dcc;
            color: white;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 5px 15px rgba(7, 141, 204, .25);
            z-index: 10;
            transition: .2s;
        }

        .chat-button:hover {
            background: #056e9f;
        }

        .chat-button svg {
            width: 21px;
            height: 21px;
        }

        /* RESPONSIVE */

        @media (max-width: 1100px) {

            .product-section {
                grid-template-columns: 1fr;
            }

            .product-card {
                grid-template-columns: 36% 64%;
            }

        }

        @media (max-width: 650px) {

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

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .hero-banner {
                align-items: flex-start;
                flex-direction: column;
            }

            .hero-text {
                max-width: 100%;
            }

            .hero-features {
                border-left: none;
                padding-left: 0;
                flex-direction: row;
                flex-wrap: wrap;
            }

            .profile-details {
                display: none;
            }

            .product-card {
                grid-template-columns: 1fr;
            }

            .product-image,
            .product-image img {
                min-height: 220px;
            }

            .product-info {
                padding: 15px 8px;
            }

            .product-help {
                align-items: flex-start;
                flex-direction: column;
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

                <a href="catalog.php" class="active">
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

                    <input
                        type="search"
                        id="productSearch"
                        placeholder="Search products...">

                </div>

                <div class="user-info">

                    <!-- NOTIFICATION BELL -->

                    <button
                        class="notification-button"
                        type="button"
                        aria-label="Notifications"
                        title="Notifications">

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round">

                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />

                            <path d="M10 21h4" />

                        </svg>

                    </button>

                    <!-- PROFILE DROPDOWN -->

                    <div class="profile-dropdown">

                        <button
                            type="button"
                            class="avatar"
                            id="profileAvatar"
                            aria-label="Open profile menu">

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

                <!-- PAGE HEADING -->

                <div class="page-heading">

                    <div>

                        <p class="eyebrow">EXPLORE OUR RANGE</p>

                        <h1>Product Catalog</h1>

                        <p>
                            Compare sizes, prices, and availability before starting an order.
                        </p>

                    </div>

                    <a href="place_order.php" class="start-button">
                        ＋ &nbsp; Start an Order
                    </a>

                </div>

                <!-- HERO BANNER -->

                <section class="hero-banner">

                    <div class="hero-text">

                        <span class="hero-label">
                            AQUATRACK PURE WATER
                        </span>

                        <h2>Hydration for every occasion</h2>

                        <p>
                            Purified drinking water produced and packed locally in Malaysia,
                            with carton quantities clearly listed for each bottle size.
                        </p>

                    </div>

                    <div class="hero-features">

                        <span>✓ &nbsp; Quality checked</span>

                        <span>♧ &nbsp; Purified locally</span>

                        <span>▣ &nbsp; Reliable delivery</span>

                    </div>

                </section>

                <!-- PRODUCT CARDS -->

                <section class="product-section" id="productSection">

                    <?php if (count($products) > 0): ?>

                        <?php foreach ($products as $product): ?>

                            <?php

                            $bottleSize = (int)$product['BottleSize'];

                            $imagePath = ($bottleSize === 500)
                                ? 'img/500ml.png'
                                : (($bottleSize === 1500)
                                    ? 'img/1500ml.png'
                                    : 'img/500ml.png');

                            $productName = $bottleSize . 'ml Bottled Water Carton';

                            $description = ($bottleSize === 500)
                                ? 'Compact, refreshing bottled water for meetings, events, schools, and daily personal use.'
                                : 'Generous family-size bottled water ideal for offices, homes, catering, and everyday hydration.';

                            ?>

                            <article class="product-card">

                                <!-- PRODUCT IMAGE -->

                                <div class="product-image">

                                    <?php if ($bottleSize === 500): ?>

                                        <span class="product-tag">
                                            MOST POPULAR
                                        </span>

                                    <?php endif; ?>

                                    <img
                                        src="<?= e($imagePath) ?>"
                                        alt="<?= e($productName) ?>">

                                </div>

                                <!-- PRODUCT INFORMATION -->

                                <div class="product-info">

                                    <div class="product-meta">

                                        <span>

                                            <?php if ((int)$product['StockQuantity'] > 0): ?>

                                                ● In Stock – <?= (int)$product['StockQuantity'] ?> cartons

                                            <?php else: ?>

                                                ● Out of Stock

                                            <?php endif; ?>

                                        </span>

                                        <span class="product-id">
                                            AQT-<?= e($bottleSize) ?>
                                        </span>

                                    </div>

                                    <h2><?= e($productName) ?></h2>

                                    <p class="product-description">
                                        <?= e($description) ?>
                                    </p>

                                    <div class="product-detail">

                                        <span>Bottles / Carton</span>

                                        <strong>
                                            <?= (int)$product['BottlesPerCarton'] ?> bottles
                                        </strong>

                                    </div>

                                    <div class="product-detail">

                                        <span>Bottle Size</span>

                                        <strong>
                                            <?= e($product['BottleSize']) ?>ml
                                        </strong>

                                    </div>

                                    <div class="product-price">

                                        <span>Carton Price</span>

                                        <strong>
                                            RM <?= number_format(
                                                    (float)$product['UnitPrice'],
                                                    2
                                                ) ?>
                                        </strong>

                                    </div>

                                    <?php if ((int)$product['StockQuantity'] > 0): ?>

                                        <a
                                            href="place_order.php"
                                            class="product-button">

                                            Order This Product &nbsp; ›

                                        </a>

                                    <?php else: ?>

                                        <span class="out-of-stock">
                                            Currently Unavailable
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty-products">
                            No products are currently available.
                        </div>

                    <?php endif; ?>

                </section>

                <!-- PRODUCT HELP -->

                <section class="product-help">

                    <div class="help-left">

                        <div class="help-icon">
                            ▣
                        </div>

                        <div>

                            <h3>
                                Not sure which size is right for you?
                            </h3>

                            <p>
                                Ask AquaTrack for product recommendations or contact our support team.
                            </p>

                        </div>

                    </div>

                    <a href="support.php" class="help-link">
                        Get Product Help
                    </a>

                </section>

            </div>

        </main>

    </div>

    <!-- SMALL BLUE CHAT BUTTON -->

    <a
        href="support.php"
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

            // Product search

            const searchInput = document.getElementById("productSearch");

            const productCards = document.querySelectorAll(".product-card");

            if (searchInput) {

                searchInput.addEventListener("input", function() {

                    const searchValue = this.value.toLowerCase().trim();

                    productCards.forEach(function(card) {

                        const productText = card.textContent.toLowerCase();

                        card.style.display = productText.includes(searchValue) ?
                            "grid" :
                            "none";

                    });

                });

            }

        });
    </script>

</body>

</html>