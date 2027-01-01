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
$initials = strtoupper(substr($customerName, 0, 2));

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

        /* AQUATRACK LOGO */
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
            max-width: 1400px;
            margin: auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 18px;
        }

        .eyebrow {
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 1.4px;
            color: #2886aa;
            margin-bottom: 7px;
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

        .start-button {
            background: #078dcc;
            color: white;
            border-radius: 8px;
            padding: 11px 15px;
            font-size: 9px;
            font-weight: bold;
            white-space: nowrap;
        }

        .start-button:hover,
        .product-button:hover {
            background: #056e9f;
        }

        /* HERO BANNER */
        .hero-banner {
            min-height: 100px;
            padding: 19px 22px;
            border-radius: 12px;
            background: linear-gradient(110deg, #073b5b, #087da8);
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 18px;
        }

        .hero-text {
            max-width: 65%;
        }

        .hero-label {
            font-size: 7px;
            color: #a4e5f5;
            letter-spacing: 1.1px;
            font-weight: bold;
        }

        .hero-text h2 {
            font-size: 17px;
            font-weight: 500;
            margin: 9px 0 7px;
        }

        .hero-text p {
            font-size: 8px;
            line-height: 1.6;
            color: #d5edf5;
        }

        .hero-features {
            display: flex;
            flex-direction: column;
            gap: 9px;
            font-size: 8px;
            color: #e1f5fa;
        }

        .hero-features span {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* PRODUCT CARDS */
        .product-section {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px;
        }

        .product-card {
            min-width: 0;
            min-height: 190px;
            background: white;
            border: 1px solid #edf2f5;
            border-radius: 12px;
            overflow: hidden;
            display: grid;
            grid-template-columns: 37% 63%;
            box-shadow: 0 5px 18px rgba(26, 75, 99, .05);
        }

        .product-image {
            position: relative;
            background: linear-gradient(145deg, #e5f8fc, #c5e9f4);
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 190px;
            overflow: hidden;
        }

        .product-tag {
            position: absolute;
            top: 12px;
            left: 10px;
            background: #078dcc;
            color: white;
            padding: 5px 8px;
            border-radius: 5px;
            font-size: 6px;
            font-weight: bold;
        }

        .bottle-display {
            display: flex;
            align-items: end;
            justify-content: center;
            gap: 5px;
            height: 110px;
            padding-top: 10px;
        }

        .bottle {
            position: relative;
            width: 29px;
            height: 80px;
            border: 1px solid #9ed7e8;
            border-radius: 7px 7px 5px 5px;
            background: linear-gradient(90deg,
                    #ffffffcc,
                    #b6e9f8aa 45%,
                    #ffffffaa);
            box-shadow: 2px 4px 7px rgba(39, 120, 150, .12);
        }

        .bottle::before {
            content: "";
            position: absolute;
            width: 12px;
            height: 12px;
            top: -11px;
            left: 7px;
            border-radius: 3px 3px 0 0;
            background: #2b9cc6;
        }

        .bottle::after {
            content: "AQUA";
            position: absolute;
            top: 35px;
            left: 2px;
            width: 23px;
            padding: 5px 0;
            background: #0879a5;
            color: white;
            text-align: center;
            font-size: 5px;
            font-weight: bold;
        }

        .bottle.small {
            height: 60px;
            width: 25px;
        }

        .bottle.small::before {
            left: 6px;
        }

        .bottle.small::after {
            top: 27px;
            width: 19px;
        }

        .product-info {
            padding: 15px 13px;
            display: flex;
            flex-direction: column;
        }

        .product-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 5px;
            font-size: 7px;
            color: #4d9d85;
            margin-bottom: 10px;
        }

        .product-id {
            color: #a4b1b9;
            font-size: 6px;
        }

        .product-info h2 {
            font-size: 13px;
            font-weight: 500;
            color: #294b60;
            margin-bottom: 7px;
        }

        .product-description {
            color: #91a2ac;
            font-size: 8px;
            line-height: 1.5;
            min-height: 30px;
            margin-bottom: 12px;
        }

        .product-detail {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            padding: 5px 0;
            font-size: 7px;
            color: #91a2ac;
        }

        .product-detail strong {
            color: #45677b;
        }

        .product-price {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-top: 1px solid #edf2f5;
            padding-top: 9px;
            margin-top: 7px;
            font-size: 7px;
            color: #91a2ac;
        }

        .product-price strong {
            font-size: 12px;
            color: #1885a8;
        }

        .product-button {
            display: block;
            text-align: center;
            margin-top: 10px;
            background: #078dcc;
            color: white;
            border-radius: 7px;
            padding: 9px;
            font-size: 8px;
            font-weight: bold;
        }

        .out-of-stock {
            display: block;
            text-align: center;
            margin-top: 10px;
            background: #e9eef1;
            color: #82939d;
            border-radius: 7px;
            padding: 9px;
            font-size: 8px;
            font-weight: bold;
            cursor: not-allowed;
        }

        /* PRODUCT HELP */
        .product-help {
            background: white;
            border: 1px solid #edf2f5;
            border-radius: 11px;
            padding: 14px;
            margin-top: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .help-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .help-icon {
            width: 29px;
            height: 29px;
            background: #e5f6fb;
            color: #248eaf;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
        }

        .help-left h3 {
            font-size: 9px;
            color: #35566b;
            margin-bottom: 4px;
        }

        .help-left p {
            font-size: 7px;
            color: #98a9b2;
        }

        .help-link {
            color: #34566b;
            font-size: 8px;
            font-weight: bold;
            white-space: nowrap;
        }

        .empty-products {
            grid-column: 1 / -1;
            text-align: center;
            padding: 35px;
            background: white;
            border-radius: 12px;
            color: #849ba8;
            font-size: 11px;
        }

        /* RESPONSIVE */
        @media (max-width: 950px) {
            .product-section {
                grid-template-columns: 1fr;
            }

            .product-card {
                min-height: 180px;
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
                flex-direction: row;
                flex-wrap: wrap;
            }

            .profile-details {
                display: none;
            }

            .product-card {
                grid-template-columns: 34% 66%;
            }

            .product-image {
                min-height: 200px;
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
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                            <path d="M10 21h4" />
                        </svg>
                    </button>

                    <div class="profile-dropdown">

                        <button type="button"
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

                <div class="page-heading">

                    <div>
                        <p class="eyebrow">EXPLORE OUR RANGE</p>

                        <h1>Product Catalog</h1>

                        <p>
                            Compare sizes, prices, and availability before starting an order.
                        </p>
                    </div>

                    <a href="place_order.php" class="start-button">
                        ＋ &nbsp;Start an Order
                    </a>

                </div>

                <!-- HERO BANNER -->
                <section class="hero-banner">

                    <div class="hero-text">
                        <span class="hero-label">AQUATRACK PURE WATER</span>

                        <h2>Hydration for every occasion</h2>

                        <p>
                            Purified drinking water produced and packed locally in Malaysia,
                            with carton quantities clearly listed for each bottle size.
                        </p>
                    </div>

                    <div class="hero-features">
                        <span>✓ &nbsp;Quality checked</span>
                        <span>✓ &nbsp;Purified locally</span>
                        <span>♧ &nbsp;Reliable delivery</span>
                    </div>

                </section>

                <!-- PRODUCT CARDS -->
                <section class="product-section">

                    <?php if (count($products) > 0): ?>

                        <?php foreach ($products as $product): ?>

                            <article class="product-card">

                                <div class="product-image">

                                    <?php if ((int)$product['BottleSize'] === 500): ?>
                                        <span class="product-tag">BEST POPULAR</span>
                                    <?php endif; ?>

                                    <div class="bottle-display">
                                        <div class="bottle small"></div>
                                        <div class="bottle"></div>
                                    </div>

                                </div>

                                <div class="product-info">

                                    <div class="product-meta">

                                        <span>
                                            <?php if ((int)$product['StockQuantity'] > 0): ?>
                                                ● IN STOCK
                                            <?php else: ?>
                                                ● OUT OF STOCK
                                            <?php endif; ?>
                                        </span>

                                        <span class="product-id">
                                            ID: <?= e($product['ProductID']) ?>
                                        </span>

                                    </div>

                                    <h2>
                                        <?= e($product['BottleSize']) ?>ml Bottled Water Carton
                                    </h2>

                                    <p class="product-description">

                                        <?php if ((int)$product['BottleSize'] === 500): ?>

                                            Compact, refreshing cartons ideal for meetings,
                                            events, schools, and daily personal use.

                                        <?php else: ?>

                                            Generous family-size bottles ideal for offices,
                                            homes, catering, and everyday hydration.

                                        <?php endif; ?>

                                    </p>

                                    <div class="product-detail">
                                        <span>Bottles / carton</span>

                                        <strong>
                                            <?= (int)$product['BottlesPerCarton'] ?> bottles
                                        </strong>
                                    </div>

                                    <div class="product-detail">
                                        <span>Available stock</span>

                                        <strong>
                                            <?= (int)$product['StockQuantity'] ?> cartons
                                        </strong>
                                    </div>

                                    <div class="product-price">
                                        <span>Carton price</span>

                                        <strong>
                                            RM <?= number_format((float)$product['UnitPrice'], 2) ?>
                                        </strong>
                                    </div>

                                    <?php if ((int)$product['StockQuantity'] > 0): ?>

                                        <a href="place_order.php" class="product-button">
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

                        <div class="help-icon">▣</div>

                        <div>
                            <h3>Not sure which size is right for you?</h3>

                            <p>
                                Ask AquaTrack for assistance with product recommendations
                                or contact our support team.
                            </p>
                        </div>

                    </div>

                    <a href="support.php" class="help-link">
                        Get Product Help →
                    </a>

                </section>

            </div>
        </main>
    </div>

    <!-- JAVASCRIPT -->
    <script>
        document.addEventListener("DOMContentLoaded", function() {

            const avatar = document.getElementById("profileAvatar");
            const dropdown = document.getElementById("dropdownMenu");

            // Profile dropdown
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

        });
    </script>

</body>

</html>