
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

$adminID = (int) $_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'AquaTrack Admin';

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =====================================
   CSRF TOKEN
===================================== */
if (empty($_SESSION['feedback_token'])) {
    $_SESSION['feedback_token'] = bin2hex(random_bytes(32));
}

/* =====================================
   UPDATE FEEDBACK STATUS
===================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {

    $token = $_POST['feedback_token'] ?? '';
    $feedbackID = (int)($_POST['feedback_id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';

    $allowedStatuses = ['New', 'Reviewed', 'Resolved'];

    if (
        hash_equals($_SESSION['feedback_token'], $token) &&
        $feedbackID > 0 &&
        in_array($newStatus, $allowedStatuses, true)
    ) {
        $update = $conn->prepare("
            UPDATE customer_feedback
            SET Status = ?
            WHERE FeedbackID = ?
        ");

        if ($update) {
            $update->bind_param("si", $newStatus, $feedbackID);

            if ($update->execute()) {
                $_SESSION['feedback_message'] =
                    "Feedback status updated successfully.";
            } else {
                $_SESSION['feedback_message'] =
                    "Unable to update feedback status.";
            }

            $update->close();
        } else {
            $_SESSION['feedback_message'] =
                "Database error. Please try again.";
        }
    } else {
        $_SESSION['feedback_message'] =
            "Invalid request. Please try again.";
    }

    header("Location: customer_feedback.php");
    exit();
}

/* =====================================
   SUCCESS MESSAGE
===================================== */
$successMessage = $_SESSION['feedback_message'] ?? '';
unset($_SESSION['feedback_message']);

/* =====================================
   FEEDBACK STATISTICS
===================================== */
$totalFeedback = 0;
$averageRating = 0;
$positiveFeedback = 0;
$negativeFeedback = 0;
$newFeedback = 0;

$statsQuery = "
    SELECT
        COUNT(*) AS TotalFeedback,
        COALESCE(AVG(Rating), 0) AS AverageRating,
        COALESCE(SUM(CASE WHEN Rating >= 4 THEN 1 ELSE 0 END), 0) AS PositiveFeedback,
        COALESCE(SUM(CASE WHEN Rating <= 2 THEN 1 ELSE 0 END), 0) AS NegativeFeedback,
        COALESCE(SUM(CASE WHEN Status = 'New' THEN 1 ELSE 0 END), 0) AS NewFeedback
    FROM customer_feedback
";

$statsResult = $conn->query($statsQuery);

if ($statsResult) {
    $stats = $statsResult->fetch_assoc();

    $totalFeedback = (int)$stats['TotalFeedback'];
    $averageRating = (float)$stats['AverageRating'];
    $positiveFeedback = (int)$stats['PositiveFeedback'];
    $negativeFeedback = (int)$stats['NegativeFeedback'];
    $newFeedback = (int)$stats['NewFeedback'];
}

/* =====================================
   SEARCH AND FILTER
===================================== */
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$ratingFilter = $_GET['rating'] ?? '0';

$allowedFilters = ['', 'New', 'Reviewed', 'Resolved'];

if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = '';
}

if (!in_array($ratingFilter, ['0', '1', '2', '3', '4', '5'], true)) {
    $ratingFilter = '0';
}

/* =====================================
   FETCH CUSTOMER FEEDBACK
===================================== */
$sql = "
    SELECT
        f.FeedbackID,
        f.CustomerID,
        f.Rating,
        f.Subject,
        f.Message,
        f.Status,
        f.CreatedAt,
        c.Fullname
    FROM customer_feedback f
    LEFT JOIN customer c
        ON f.CustomerID = c.CustomerID
    WHERE
        (? = '' OR f.Status = ?)
        AND (? = '0' OR f.Rating = ?)
        AND (
            ? = ''
            OR c.Fullname LIKE CONCAT('%', ?, '%')
            OR f.Subject LIKE CONCAT('%', ?, '%')
            OR f.Message LIKE CONCAT('%', ?, '%')
        )
    ORDER BY f.CreatedAt DESC, f.FeedbackID DESC
";

$stmt = $conn->prepare($sql);

$feedbackList = [];

if ($stmt) {
    $stmt->bind_param(
        "ssssssss",
        $statusFilter,
        $statusFilter,
        $ratingFilter,
        $ratingFilter,
        $search,
        $search,
        $search,
        $search
    );

    if ($stmt->execute()) {
        $feedbackResult = $stmt->get_result();

        while ($row = $feedbackResult->fetch_assoc()) {
            $feedbackList[] = $row;
        }
    }

    $stmt->close();
}

$adminInitial = strtoupper(substr($adminName, 0, 2));

/* =====================================
   ORDER NOTIFICATIONS
===================================== */

$notifications = [];

$pendingOrders = 0;
$transitOrders = 0;
$notificationCount = 0;

/* Count Pending Orders */
$pendingQuery = $conn->query("
    SELECT COUNT(*) AS total
    FROM `order`
    WHERE LOWER(TRIM(OrderStatus)) = 'pending'
");

if ($pendingQuery) {
    $pendingData = $pendingQuery->fetch_assoc();
    $pendingOrders = (int)($pendingData['total'] ?? 0);
}

/* Count In Transit Orders */
$transitQuery = $conn->query("
    SELECT COUNT(*) AS total
    FROM `order`
    WHERE LOWER(TRIM(OrderStatus))
    IN ('in transit', 'transit', 'out for delivery', 'shipped')
");

if ($transitQuery) {
    $transitData = $transitQuery->fetch_assoc();
    $transitOrders = (int)($transitData['total'] ?? 0);
}

/* Pending Order Notification */
if ($pendingOrders > 0) {
    $notifications[] = [
        'id' => 'pending',
        'title' => 'Pending Orders',
        'message' => $pendingOrders . ' order(s) are waiting for processing.',
        'icon' => '!',
        'link' => 'manage_orders.php'
    ];
}

/* In Transit Notification */
if ($transitOrders > 0) {
    $notifications[] = [
        'id' => 'transit',
        'title' => 'Delivery Updates',
        'message' => $transitOrders . ' order(s) are currently in transit.',
        'icon' => '↗',
        'link' => 'delivery_tracking.php'
    ];
}

/* Latest Orders */
$latestOrderQuery = $conn->query("
    SELECT OrderID, CustomerID, OrderDate, TotalAmount, OrderStatus
    FROM `order`
    ORDER BY OrderDate DESC, OrderID DESC
    LIMIT 5
");

if ($latestOrderQuery) {
    while ($order = $latestOrderQuery->fetch_assoc()) {
        $notifications[] = [
            'id' => 'order-' . $order['OrderID'],
            'title' => 'New Customer Order',
            'message' => 'Order #' . $order['OrderID'] .
                ' - Status: ' . $order['OrderStatus'],
            'icon' => '✓',
            'link' => 'manage_orders.php'
        ];
    }
}

/* Low Stock Notifications */
$lowStockQuery = $conn->query("
    SELECT ProductID, ProductName, StockQuantity
    FROM product
    WHERE StockQuantity <= 50
    ORDER BY StockQuantity ASC
");

if ($lowStockQuery) {
    while ($product = $lowStockQuery->fetch_assoc()) {
        $notifications[] = [
            'id' => 'stock-' . $product['ProductID'],
            'title' => 'Low Stock Alert',
            'message' => $product['ProductName'] .
                ' has only ' . $product['StockQuantity'] .
                ' carton(s) remaining.',
            'icon' => '!',
            'link' => 'manage_stock.php'
        ];
    }
}

/* Total Notifications */
$notificationCount = count($notifications);

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Customer Feedback | AquaTrack Admin</title>

<link rel="stylesheet" href="../css/style.css">

<style>

/* =====================================
   GENERAL
===================================== */
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f3f8fb;
    font-family: Arial, Helvetica, sans-serif;
    color: #173e56;
}

.dashboard {
    display: flex;
    min-height: 100vh;
}


/* =====================================
   SIDEBAR - SAME AS MANAGE STOCK
===================================== */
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

.logo-text {
    transform: translateY(-10px);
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

/* RESPONSIVE SIDEBAR */
@media (max-width: 700px) {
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
        padding: 12px 5px;
        text-align: center;
    }
}


/* LOGOUT - SAME AS MANAGE STOCK */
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
    padding: 0 25px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: relative;
    z-index: 50;
}

.topbar-search {
    position: relative;
    width: 260px;
}

.topbar-search input {
    width: 100%;
    height: 34px;
    border: 1px solid #e3ebef;
    border-radius: 7px;
    padding: 0 12px;
    outline: none;
    font-size: 10px;
    background: #f9fbfc;
}

.topbar-search input:focus {
    border-color: #078dcc;
}

.search-suggestions {
    display: none;
    position: absolute;
    top: 40px;
    left: 0;
    width: 100%;
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 8px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    overflow: hidden;
}

.search-suggestions a {
    display: block;
    padding: 10px 12px;
    color: #536572;
    text-decoration: none;
    font-size: 11px;
}

.search-suggestions a:hover {
    background: #f1f8fb;
    color: #078dcc;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 17px;
}

/* =====================================
   NOTIFICATION - SAME AS MANAGE STOCK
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
    color: inherit;
    text-decoration: none;
}

.notification-item:hover {
    background: #f5fafc;
}

.notification-item.is-read {
    opacity: .55;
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

/* =====================================
   ADMIN PROFILE
===================================== */
.admin-profile {
    display: flex;
    align-items: center;
    gap: 9px;
}

.admin-avatar {
    width: 33px;
    height: 33px;
    border-radius: 8px;
    background: #e7f4fb;
    color: #078dcc;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: bold;
}

.admin-info strong {
    display: block;
    font-size: 11px;
    color: #173e56;
}

.admin-info span {
    display: block;
    font-size: 9px;
    color: #91a4af;
    margin-top: 3px;
}

/* =====================================
   CONTENT
===================================== */
.content {
    padding: 25px 28px;
    max-width: 1500px;
    margin: auto;
}

/* =====================================
   PAGE HEADER
===================================== */
.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 22px;
}

.page-eyebrow {
    color: #078dcc;
    font-size: 9px;
    font-weight: bold;
    letter-spacing: 1.2px;
    margin-bottom: 6px;
}

.page-header h1 {
    margin: 0;
    font-size: 20px;
    color: #173e56;
}

.page-header p {
    margin: 6px 0 0;
    color: #8299a7;
    font-size: 10px;
}

.header-label {
    padding: 8px 12px;
    border-radius: 6px;
    background: #e7f4fb;
    color: #078dcc;
    font-size: 9px;
    font-weight: bold;
}

/* =====================================
   SUMMARY CARDS
===================================== */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 22px;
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
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.icon-blue {
    background: #e7f4fb;
    color: #078dcc;
}

.icon-green {
    background: #e8f8f0;
    color: #25a66a;
}

.icon-orange {
    background: #fff3e6;
    color: #e99a39;
}

.icon-red {
    background: #fff0ef;
    color: #e36a61;
}

.summary-info p {
    margin: 0 0 6px;
    color: #8299a7;
    font-size: 10px;
}

.summary-info h2 {
    margin: 0;
    color: #173e56;
    font-size: 21px;
}

.summary-info small {
    display: block;
    color: #91a4af;
    font-size: 9px;
    margin-top: 4px;
}

/* =====================================
   FEEDBACK PANEL
===================================== */
.feedback-panel {
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 12px;
    padding: 18px;
}

.panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 17px;
}

.panel-header h3 {
    margin: 0;
    color: #173e56;
    font-size: 13px;
}

.panel-header p {
    margin: 5px 0 0;
    color: #91a4af;
    font-size: 9px;
}

/* =====================================
   FILTER
===================================== */
.filter-form {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 17px;
}

.filter-form input,
.filter-form select {
    height: 35px;
    border: 1px solid #e0e9ee;
    border-radius: 6px;
    padding: 0 10px;
    background: white;
    color: #536572;
    font-size: 10px;
    outline: none;
}

.filter-form input {
    flex: 1;
    min-width: 180px;
}

.filter-form select {
    min-width: 115px;
}

.filter-form input:focus,
.filter-form select:focus {
    border-color: #078dcc;
}

.filter-btn {
    height: 35px;
    border: none;
    border-radius: 6px;
    padding: 0 15px;
    background: #078dcc;
    color: white;
    font-size: 10px;
    font-weight: bold;
    cursor: pointer;
}

.filter-btn:hover {
    background: #056f9f;
}

.reset-btn {
    height: 35px;
    display: flex;
    align-items: center;
    padding: 0 12px;
    border: 1px solid #e0e9ee;
    border-radius: 6px;
    text-decoration: none;
    color: #8299a7;
    font-size: 10px;
}

.reset-btn:hover {
    background: #f3f8fb;
}

/* =====================================
   TABLE
===================================== */
.table-container {
    width: 100%;
    overflow-x: auto;
}

.feedback-table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

.feedback-table th {
    background: #f7fafb;
    color: #8299a7;
    text-align: left;
    padding: 12px 11px;
    font-size: 9px;
    font-weight: bold;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 1px solid #e8eef1;
}

.feedback-table td {
    padding: 13px 11px;
    border-bottom: 1px solid #edf2f5;
    color: #536572;
    font-size: 10px;
    vertical-align: middle;
}

.feedback-table tbody tr:hover {
    background: #fbfdfe;
}

.customer-name {
    color: #173e56;
    font-weight: bold;
    font-size: 10px;
}

.customer-id {
    color: #91a4af;
    font-size: 9px;
    margin-top: 4px;
}

.feedback-subject {
    color: #344957;
    font-weight: bold;
    margin-bottom: 5px;
}

.feedback-message {
    max-width: 260px;
    color: #8299a7;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.rating {
    color: #f2ad37;
    letter-spacing: 1px;
    font-size: 13px;
    white-space: nowrap;
}

.rating-number {
    color: #8299a7;
    font-size: 9px;
    margin-top: 4px;
}

/* =====================================
   STATUS
===================================== */
.status-badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: bold;
    white-space: nowrap;
}

.status-new {
    background: #fff3df;
    color: #d28b23;
}

.status-reviewed {
    background: #e8f3fc;
    color: #3286c4;
}

.status-resolved {
    background: #e8f7ee;
    color: #26965c;
}

.status-select {
    width: 100%;
    max-width: 105px;
    padding: 6px;
    border: 1px solid #dfe8ed;
    border-radius: 5px;
    background: white;
    color: #536572;
    font-size: 9px;
}

.update-btn {
    margin-top: 5px;
    border: none;
    background: #078dcc;
    color: white;
    border-radius: 5px;
    padding: 6px 9px;
    font-size: 9px;
    cursor: pointer;
}

.update-btn:hover {
    background: #056f9f;
}

/* =====================================
   ALERT
===================================== */
.success-alert {
    background: #eaf8ef;
    border: 1px solid #ccebd6;
    color: #25804a;
    padding: 11px 14px;
    border-radius: 7px;
    font-size: 10px;
    margin-bottom: 17px;
}

/* =====================================
   EMPTY STATE
===================================== */
.empty-state {
    text-align: center;
    padding: 45px 15px;
    color: #91a4af;
}

.empty-icon {
    font-size: 32px;
    margin-bottom: 12px;
}

.empty-state h3 {
    color: #536572;
    font-size: 13px;
    margin: 0 0 7px;
}

.empty-state p {
    font-size: 10px;
    margin: 0;
}

/* =====================================
   RESPONSIVE
===================================== */
@media (max-width: 1100px) {
    .summary-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 700px) {
    .sidebar {
        width: 65px;
        min-width: 65px;
        padding: 20px 7px;
    }

    .logo {
        justify-content: center;
        padding: 0;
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

    .sidebar nav a.active {
        padding-left: 2px;
    }

    .logout-link {
        padding: 12px 5px;
        justify-content: center;
    }

    .topbar {
        padding: 0 13px;
    }

    .topbar-search {
        width: 180px;
    }

    .admin-info {
        display: none;
    }

    .content {
        padding: 18px 13px;
    }

    .page-header h1 {
        font-size: 18px;
    }
}

@media (max-width: 480px) {
    .summary-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 9px;
    }

    .summary-card {
        padding: 11px;
        min-height: 85px;
        gap: 8px;
    }

    .summary-icon {
        width: 32px;
        height: 32px;
        font-size: 15px;
    }

    .summary-info h2 {
        font-size: 17px;
    }

    .summary-info p {
        font-size: 9px;
    }

    .summary-info small {
        font-size: 8px;
    }

    .page-header {
        align-items: flex-start;
    }

    .header-label {
        font-size: 8px;
    }

    .feedback-panel {
        padding: 13px;
    }

    .topbar-search {
        width: 145px;
    }

    .topbar-search input {
        font-size: 9px;
    }

    .filter-form input {
        min-width: 100%;
    }

    .filter-form select {
        flex: 1;
    }
}

</style>
</head>

<body>

<div class="dashboard">

<!-- =====================================
     SIDEBAR
===================================== -->
<aside class="sidebar">

    <div class="logo">
    <div class="logo-icon">💧</div>
    <div class="logo-text">
        <h2><span>AQUA</span>TRACK</h2>
        <p>SUPPLY & DELIVERY</p>
    </div>
</div>

    <div class="sidebar-label">ADMIN PORTAL</div>

    <nav>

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

        <a href="customer_feedback.php" class="active">
            <span class="nav-icon">✉</span>
            <span>Customer Feedback</span>
        </a>

    </nav>

    <!-- LOGOUT -->
    <div class="sidebar-bottom">
        <a href="../logout.php"
           class="logout-link"
           onclick="return confirm('Are you sure you want to log out?')">

            <span class="logout-icon">↪</span>
            <span>Logout</span>

        </a>
    </div>

</aside>

<!-- =====================================
     MAIN CONTENT
===================================== -->
<main class="main-content">

    <!-- TOPBAR -->
    <header class="topbar">

        <div class="topbar-search">
            <input
                type="text"
                id="pageSearch"
                placeholder="Search admin pages..."
                autocomplete="off"
            >

            <div class="search-suggestions" id="searchSuggestions">

                <a href="admin_dashboard.php">Dashboard</a>
                <a href="manage_stock.php">Manage Stock</a>
                <a href="manage_orders.php">Order Management</a>
                <a href="delivery_tracking.php">Delivery Tracking</a>
                <a href="reports.php">Reports & Export</a>
                <a href="top_customers.php">Top Customers</a>
                <a href="customer_feedback.php">Customer Feedback</a>

            </div>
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

                                        <strong>
                                            <?= e($notification['title']) ?>
                                        </strong>

                                        <p>
                                            <?= e($notification['message']) ?>
                                        </p>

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
                    <?= e($adminInitial) ?>
                </div>

                <div class="admin-info">
                    <strong><?= e($adminName) ?></strong>
                    <span>Administrator</span>
                </div>

            </div>

        </div>

    </header>

    <!-- CONTENT -->
    <div class="content">

        <!-- PAGE HEADER -->
        <div class="page-header">

            <div>
                <div class="page-eyebrow">
                    CUSTOMER EXPERIENCE
                </div>

                <h1>Customer Feedback</h1>

                <p>
                    Monitor customer reviews, ratings and service experience.
                </p>
            </div>

            <div class="header-label">
                FEEDBACK MANAGEMENT
            </div>

        </div>

        <!-- SUCCESS MESSAGE -->
        <?php if ($successMessage): ?>

            <div class="success-alert">
                ✓ <?= e($successMessage) ?>
            </div>

        <?php endif; ?>

        <!-- =====================================
             SUMMARY CARDS
        ===================================== -->
        <section class="summary-grid">

            <div class="summary-card">

                <div class="summary-icon icon-blue">
                    ✉
                </div>

                <div class="summary-info">
                    <p>Total Feedback</p>
                    <h2><?= number_format($totalFeedback) ?></h2>
                    <small>All customer reviews</small>
                </div>

            </div>

            <div class="summary-card">

                <div class="summary-icon icon-orange">
                    ★
                </div>

                <div class="summary-info">
                    <p>Average Rating</p>
                    <h2><?= number_format($averageRating, 1) ?>/5</h2>
                    <small>Customer satisfaction</small>
                </div>

            </div>

            <div class="summary-card">

                <div class="summary-icon icon-green">
                    ☺
                </div>

                <div class="summary-info">
                    <p>Positive Feedback</p>
                    <h2><?= number_format($positiveFeedback) ?></h2>
                    <small>Ratings of 4–5 stars</small>
                </div>

            </div>

            <div class="summary-card">

                <div class="summary-icon icon-red">
                    !
                </div>

                <div class="summary-info">
                    <p>Negative Feedback</p>
                    <h2><?= number_format($negativeFeedback) ?></h2>
                    <small>Ratings of 1–2 stars</small>
                </div>

            </div>

        </section>

        <!-- =====================================
             FEEDBACK PANEL
        ===================================== -->
        <section class="feedback-panel">

            <div class="panel-header">

                <div>
                    <h3>Customer Reviews</h3>

                    <p>
                        Review and manage feedback submitted by customers.
                    </p>
                </div>

            </div>

            <!-- SEARCH AND FILTER -->
            <form method="GET" class="filter-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search customer, subject or feedback..."
                    value="<?= e($search) ?>"
                >

                <select name="status">

                    <option value="">All Status</option>

                    <option value="New"
                        <?= $statusFilter === 'New' ? 'selected' : '' ?>>
                        New
                    </option>

                    <option value="Reviewed"
                        <?= $statusFilter === 'Reviewed' ? 'selected' : '' ?>>
                        Reviewed
                    </option>

                    <option value="Resolved"
                        <?= $statusFilter === 'Resolved' ? 'selected' : '' ?>>
                        Resolved
                    </option>

                </select>

                <select name="rating">

                    <option value="0">All Ratings</option>

                    <?php for ($i = 5; $i >= 1; $i--): ?>

                        <option value="<?= $i ?>"
                            <?= $ratingFilter === (string)$i ? 'selected' : '' ?>>
                            <?= $i ?> Stars
                        </option>

                    <?php endfor; ?>

                </select>

                <button type="submit" class="filter-btn">
                    Search
                </button>

                <a href="customer_feedback.php" class="reset-btn">
                    Reset
                </a>

            </form>

            <!-- FEEDBACK TABLE -->
            <div class="table-container">

                <?php if (count($feedbackList) > 0): ?>

                    <table class="feedback-table">

                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Feedback Details</th>
                                <th>Rating</th>
                                <th>Date Submitted</th>
                                <th>Status</th>
                                <th>Update Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($feedbackList as $feedback): ?>

                            <?php
                                $statusClass = 'status-new';

                                if ($feedback['Status'] === 'Reviewed') {
                                    $statusClass = 'status-reviewed';
                                } elseif ($feedback['Status'] === 'Resolved') {
                                    $statusClass = 'status-resolved';
                                }

                                $rating = (int)$feedback['Rating'];
                                $rating = max(0, min(5, $rating));

                                $dateValue = strtotime($feedback['CreatedAt']);
                            ?>

                            <tr>

                                <!-- CUSTOMER -->
                                <td>

                                    <div class="customer-name">
                                        <?= e($feedback['Fullname'] ?? 'Unknown Customer') ?>
                                    </div>

                                    <div class="customer-id">
                                        Customer ID:
                                        <?= (int)$feedback['CustomerID'] ?>
                                    </div>

                                </td>

                                <!-- FEEDBACK DETAILS -->
                                <td>

                                    <div class="feedback-subject">
                                        <?= e($feedback['Subject']) ?>
                                    </div>

                                    <div class="feedback-message">
                                        <?= e($feedback['Message']) ?>
                                    </div>

                                </td>

                                <!-- RATING -->
                                <td>

                                    <div class="rating">

                                        <?php for ($i = 1; $i <= 5; $i++): ?>

                                            <?= $i <= $rating ? '★' : '☆' ?>

                                        <?php endfor; ?>

                                    </div>

                                    <div class="rating-number">
                                        <?= $rating ?>/5
                                    </div>

                                </td>

                                <!-- DATE -->
                                <td>

                                    <?= $dateValue
                                        ? date('d M Y', $dateValue)
                                        : '-' ?>

                                    <div class="customer-id">
                                        <?= $dateValue
                                            ? date('h:i A', $dateValue)
                                            : '' ?>
                                    </div>

                                </td>

                                <!-- CURRENT STATUS -->
                                <td>

                                    <span class="status-badge <?= e($statusClass) ?>">
                                        <?= e($feedback['Status']) ?>
                                    </span>

                                </td>

                                <!-- UPDATE STATUS -->
                                <td>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="feedback_token"
                                            value="<?= e($_SESSION['feedback_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="feedback_id"
                                            value="<?= (int)$feedback['FeedbackID'] ?>"
                                        >

                                        <select
                                            name="status"
                                            class="status-select"
                                        >

                                            <option value="New"
                                                <?= $feedback['Status'] === 'New' ? 'selected' : '' ?>>
                                                New
                                            </option>

                                            <option value="Reviewed"
                                                <?= $feedback['Status'] === 'Reviewed' ? 'selected' : '' ?>>
                                                Reviewed
                                            </option>

                                            <option value="Resolved"
                                                <?= $feedback['Status'] === 'Resolved' ? 'selected' : '' ?>>
                                                Resolved
                                            </option>

                                        </select>

                                        <button
                                            type="submit"
                                            name="update_status"
                                            class="update-btn"
                                        >
                                            Update
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="empty-state">

                        <div class="empty-icon">✉</div>

                        <h3>No Customer Feedback Found</h3>

                        <p>
                            There are currently no feedback records
                            matching your search.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </section>

    </div>

</main>

</div>

<!-- =====================================
     JAVASCRIPT
===================================== -->
<script>

/* =====================================
   PAGE SEARCH
===================================== */
const pageSearch = document.getElementById('pageSearch');
const searchSuggestions = document.getElementById('searchSuggestions');

pageSearch.addEventListener('focus', function () {
    searchSuggestions.style.display = 'block';
});

pageSearch.addEventListener('input', function () {

    const searchValue = this.value.toLowerCase();
    const links = searchSuggestions.querySelectorAll('a');

    searchSuggestions.style.display = 'block';

    links.forEach(function (link) {

        const pageName = link.textContent.toLowerCase();

        if (pageName.includes(searchValue)) {
            link.style.display = 'block';
        } else {
            link.style.display = 'none';
        }

    });

});

document.addEventListener('click', function (event) {

    if (!event.target.closest('.topbar-search')) {
        searchSuggestions.style.display = 'none';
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

/* CHECK NOTIFICATION READ STATUS */
function isNotificationRead(id) {
    return readNotifications.includes(id);
}

/* SAVE READ NOTIFICATIONS */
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

/* UPDATE NOTIFICATION DISPLAY */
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
if (markAllRead) {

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

}

/* INITIALISE NOTIFICATIONS */
updateNotificationStatus();

</script>

</body>
</html>
