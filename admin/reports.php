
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

/* =====================================
   REPORT SETTINGS
===================================== */
$availableYears = [2023, 2024, 2025, 2026, 2027];
$currentYear = (int)date('Y');

if (!in_array($currentYear, $availableYears, true)) {
    $availableYears[] = $currentYear;
    sort($availableYears);
}

$selectedYear = isset($_GET['year'])
    ? (int)$_GET['year']
    : $currentYear;

if (!in_array($selectedYear, $availableYears, true)) {
    $selectedYear = $currentYear;
}

$successMessage = '';
$errorMessage = '';
$databaseError = false;

/* =====================================
   DEMO DATA
   Used only when selected year has no DB
   records and no imported CSV records.
===================================== */
$demoMonthlySales = [
    2023 => [420, 560, 680, 590, 720, 850, 790, 920, 870, 980, 1050, 1180],
    2024 => [650, 720, 810, 760, 890, 960, 920, 1100, 1050, 1190, 1280, 1390],
    2025 => [850, 920, 1050, 980, 1150, 1280, 1190, 1390, 1320, 1480, 1590, 1720],
    2026 => [980, 1120, 1250, 1190, 1380, 1490, 1420, 1650, 1580, 1790, 1920, 2100]
];

$demoCustomerNames = [
    'Aqua Fresh Enterprise',
    'Water World Trading',
    'Crystal Water Supplies',
    'Blue Ocean Store',
    'Fresh Drop Enterprise'
];

$demoStatuses = ['Completed', 'Pending', 'In Transit', 'Completed', 'Completed'];


/* =====================================
   HANDLE CSV IMPORT - SAVE TO MYSQL
===================================== */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'import_csv'
) {
    if (
        !isset($_FILES['report_file']) ||
        $_FILES['report_file']['error'] !== UPLOAD_ERR_OK
    ) {
        $errorMessage = 'Please select a valid CSV file.';
    } elseif (
        strtolower(pathinfo(
            $_FILES['report_file']['name'],
            PATHINFO_EXTENSION
        )) !== 'csv'
    ) {
        $errorMessage = 'Only CSV files are allowed.';
    } else {
        $handle = fopen($_FILES['report_file']['tmp_name'], 'r');

        if (!$handle) {
            $errorMessage = 'Unable to read the CSV file.';
        } else {
            $header = fgetcsv($handle);

            if (!$header) {
                $errorMessage = 'The CSV file is empty.';
            } else {
                $header = array_map(function ($value) {
                    return strtolower(trim(
                        preg_replace('/^\xEF\xBB\xBF/', '', (string)$value)
                    ));
                }, $header);

                $requiredHeaders = [
                    'order id',
                    'customer name',
                    'order date',
                    'total amount',
                    'order status'
                ];

                if (count(array_diff($requiredHeaders, $header)) > 0) {
                    $errorMessage = 'Invalid CSV headings. Please use the required headings.';
                } else {
                    $columnIndexes = array_flip($header);
                    $importedCount = 0;
                    $duplicateCount = 0;
                    $invalidRows = 0;
                    $unknownCustomers = 0;

                    try {
                        $conn->begin_transaction();

                        $customerStmt = $conn->prepare("
                            SELECT CustomerID
                            FROM customer
                            WHERE LOWER(TRIM(Fullname)) = LOWER(TRIM(?))
                            LIMIT 1
                        ");

                        $duplicateStmt = $conn->prepare("
                            SELECT OrderID
                            FROM `order`
                            WHERE OrderID = ?
                            LIMIT 1
                        ");

                        $insertStmt = $conn->prepare("
                            INSERT INTO `order`
                                (OrderID, CustomerID, OrderDate, TotalAmount, OrderStatus)
                            VALUES (?, ?, ?, ?, ?)
                        ");

                        if (!$customerStmt || !$duplicateStmt || !$insertStmt) {
                            throw new Exception('Unable to prepare database queries.');
                        }

                        while (($row = fgetcsv($handle)) !== false) {
                            $orderID = trim($row[$columnIndexes['order id']] ?? '');
                            $customerName = trim($row[$columnIndexes['customer name']] ?? '');
                            $orderDate = trim($row[$columnIndexes['order date']] ?? '');
                            $amount = trim($row[$columnIndexes['total amount']] ?? '');
                            $status = trim($row[$columnIndexes['order status']] ?? '');

                            $dateObject = DateTime::createFromFormat('!Y-m-d', $orderDate);

                            if (
                                $orderID === '' ||
                                !ctype_digit($orderID) ||
                                $customerName === '' ||
                                !$dateObject ||
                                $dateObject->format('Y-m-d') !== $orderDate ||
                                !is_numeric($amount) ||
                                (float)$amount < 0 ||
                                $status === ''
                            ) {
                                $invalidRows++;
                                continue;
                            }

                            if ((int)$dateObject->format('Y') !== $selectedYear) {
                                continue;
                            }

                            // Find existing customer
                            $customerStmt->bind_param('s', $customerName);
                            $customerStmt->execute();
                            $customerResult = $customerStmt->get_result();

                            if ($customerResult->num_rows === 0) {
                                $unknownCustomers++;
                                continue;
                            }

                            $customerID = (int)$customerResult->fetch_assoc()['CustomerID'];

                            // Prevent duplicate OrderID
                            $numericOrderID = (int)$orderID;

                            $duplicateStmt->bind_param('i', $numericOrderID);
                            $duplicateStmt->execute();

                            if ($duplicateStmt->get_result()->num_rows > 0) {
                                $duplicateCount++;
                                continue;
                            }

                            // Insert order into MySQL
                            $totalAmount = (float)$amount;

                            $insertStmt->bind_param(
                                'iisds',
                                $numericOrderID,
                                $customerID,
                                $orderDate,
                                $totalAmount,
                                $status
                            );

                            if ($insertStmt->execute()) {
                                $importedCount++;
                            } else {
                                throw new Exception('Failed to insert an order record.');
                            }
                        }

                        $customerStmt->close();
                        $duplicateStmt->close();
                        $insertStmt->close();

                        $conn->commit();

                        if ($importedCount > 0) {
                            $successMessage = $importedCount .
                                ' order(s) successfully saved into MySQL for ' .
                                $selectedYear . '.';
                        } else {
                            $errorMessage = 'No new valid order records were imported.';
                        }

                        if ($duplicateCount > 0) {
                            $successMessage .= ' ' . $duplicateCount . ' duplicate order(s) skipped.';
                        }

                        if ($unknownCustomers > 0) {
                            $successMessage .= ' ' . $unknownCustomers . ' order(s) skipped because the customer was not found.';
                        }

                        if ($invalidRows > 0) {
                            $successMessage .= ' ' . $invalidRows . ' invalid row(s) skipped.';
                        }

                    } catch (Throwable $exception) {
                        $conn->rollback();
                        $errorMessage = 'CSV import failed: ' . $exception->getMessage();
                    }
                }
            }

            fclose($handle);
        }
    }
}


/* =====================================
   GET REPORT DATA FROM DATABASE
===================================== */
$records = [];
$databaseRecords = [];
$startDate = $selectedYear . '-01-01';
$endDate = ($selectedYear + 1) . '-01-01';

try {
    $stmt = $conn->prepare("
        SELECT
            o.OrderID,
            o.OrderDate,
            o.TotalAmount,
            o.OrderStatus,
            c.Fullname
        FROM `order` o
        LEFT JOIN customer c
            ON o.CustomerID = c.CustomerID
        WHERE o.OrderDate >= ?
          AND o.OrderDate < ?
        ORDER BY o.OrderDate DESC, o.OrderID DESC
    ");

    if ($stmt) {
        $stmt->bind_param('ss', $startDate, $endDate);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $databaseRecords[] = $row;
        }

        $stmt->close();
    } else {
        $databaseError = true;
    }
} catch (Throwable $exception) {
    $databaseError = true;
}


/* =====================================
   SELECT REPORT DATA SOURCE
===================================== */
$records = [];
$reportSource = 'database';

if (!empty($databaseRecords)) {
    $records = $databaseRecords;
} elseif (isset($demoMonthlySales[$selectedYear])) {
    $reportSource = 'demo';

    foreach ($demoMonthlySales[$selectedYear] as $monthIndex => $amount) {
        $records[] = [
            'OrderID' => 'DEMO-' . $selectedYear . '-' . ($monthIndex + 1),
            'Fullname' => $demoCustomerNames[$monthIndex % count($demoCustomerNames)],
            'OrderDate' => sprintf(
                '%04d-%02d-15',
                $selectedYear,
                $monthIndex + 1
            ),
            'TotalAmount' => $amount,
            'OrderStatus' => $demoStatuses[$monthIndex % count($demoStatuses)]
        ];
    }
}


/* =====================================
   CALCULATE MONTHLY SALES
===================================== */
$monthlySales = array_fill(1, 12, 0);
$totalSales = 0;
$totalOrders = count($records);
$completedOrders = 0;
$pendingOrdersReport = 0;

foreach ($records as $record) {
    $amount = (float)($record['TotalAmount'] ?? 0);
    $orderDate = $record['OrderDate'] ?? '';
    $month = (int)date('n', strtotime($orderDate));
    $status = strtolower(trim($record['OrderStatus'] ?? ''));

    if ($month >= 1 && $month <= 12) {
        $monthlySales[$month] += $amount;
    }

    $totalSales += $amount;

    if ($status === 'completed') {
        $completedOrders++;
    }

    if ($status === 'pending') {
        $pendingOrdersReport++;
    }
}

$averageOrderValue = $totalOrders > 0
    ? $totalSales / $totalOrders
    : 0;

$maxMonthlySales = max($monthlySales);
if ($maxMonthlySales <= 0) {
    $maxMonthlySales = 1;
}

$monthNames = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar',
    4 => 'Apr', 5 => 'May', 6 => 'Jun',
    7 => 'Jul', 8 => 'Aug', 9 => 'Sep',
    10 => 'Oct', 11 => 'Nov', 12 => 'Dec'
];


/* =====================================
   YEARLY SALES COMPARISON - MYSQL
===================================== */
$yearlySales = [];

foreach ($availableYears as $year) {
    $yearlySales[$year] = 0;

    try {
        $yearStart = $year . '-01-01';
        $yearEnd = ($year + 1) . '-01-01';

        $yearStmt = $conn->prepare("
            SELECT COALESCE(SUM(TotalAmount), 0) AS yearly_total
            FROM `order`
            WHERE OrderDate >= ?
              AND OrderDate < ?
        ");

        if ($yearStmt) {
            $yearStmt->bind_param('ss', $yearStart, $yearEnd);
            $yearStmt->execute();

            $yearResult = $yearStmt->get_result();
            $yearRow = $yearResult->fetch_assoc();

            $yearlySales[$year] = (float)$yearRow['yearly_total'];

            $yearStmt->close();
        }
    } catch (Throwable $exception) {
        $databaseError = true;
    }

    // Use demo data only when the database has no sales for that year.
    if (
        $yearlySales[$year] == 0 &&
        isset($demoMonthlySales[$year])
    ) {
        $yearlySales[$year] = array_sum($demoMonthlySales[$year]);
    }
}

$maxYearlySales = max($yearlySales ?: [1]);

if ($maxYearlySales <= 0) {
    $maxYearlySales = 1;
}

/* =====================================
   HANDLE CSV EXPORT
===================================== */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'AquaTrack_Report_' . $selectedYear . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');

    // UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($output, [
        'Order ID',
        'Customer Name',
        'Order Date',
        'Total Amount',
        'Order Status'
    ]);

    foreach ($records as $record) {
        fputcsv($output, [
            $record['OrderID'] ?? '',
            $record['Fullname'] ?? 'Unknown Customer',
            $record['OrderDate'] ?? '',
            number_format((float)($record['TotalAmount'] ?? 0), 2, '.', ''),
            $record['OrderStatus'] ?? ''
        ]);
    }

    fclose($output);
    exit();
}

/* =====================================
   NOTIFICATION DATA
===================================== */
$notifications = [];
$pendingOrders = 0;
$inTransitOrders = 0;
$recentOrders = [];
$products = [];

try {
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

    $result = $conn->query("
        SELECT ProductID, ProductName, StockQuantity
        FROM product
        WHERE StockQuantity <= 50
        ORDER BY StockQuantity ASC
        LIMIT 5
    ");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $products[] = $row;
        }
    } else {
        $databaseError = true;
    }

} catch (Throwable $exception) {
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

/* LOW STOCK NOTIFICATIONS */
foreach ($products as $product) {
    $quantity = (int)$product['StockQuantity'];

    $notifications[] = [
        'id' => 'low-stock-' . $product['ProductID'] . '-' . $quantity,
        'title' => 'Low Stock Alert',
        'message' => $product['ProductName'] .
            ' has only ' . $quantity . ' carton(s) remaining.',
        'icon' => '!',
        'link' => 'manage_stock.php'
    ];
}

$notificationCount = count($notifications);

/* =====================================
   REPORT STATUS LABEL
===================================== */
if ($reportSource === 'imported') {
    $sourceLabel = 'Imported CSV Data';
} elseif ($reportSource === 'demo') {
    $sourceLabel = 'Sample Demonstration Data';
} else {
    $sourceLabel = 'Database Records';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AquaTrack | Reports & Export</title>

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

button, input, select {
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
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    color: #c8dce6;
    font-size: 12px;
    padding: 11px 10px;
    text-decoration: none;
    border-radius: 7px;
}

.logout-link:hover {
    background: #124d70;
    color: white;
}

.logout-icon {
    width: 15px;
    text-align: center;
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

.year-select {
    border: 1px solid #dce8ee;
    background: white;
    border-radius: 7px;
    padding: 10px 13px;
    color: #35546a;
    font-size: 10px;
    outline: none;
    cursor: pointer;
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

.demo-message {
    background: #eaf6fb;
    color: #26728f;
    border: 1px solid #d5edf6;
    padding: 11px 14px;
    border-radius: 7px;
    margin-bottom: 15px;
    font-size: 10px;
}

.source-label {
    display: inline-block;
    padding: 5px 9px;
    background: #e5f6fb;
    color: #078dcc;
    border-radius: 15px;
    font-size: 8px;
    font-weight: bold;
    margin-bottom: 16px;
}

/* SUMMARY CARDS */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 13px;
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
    width: 37px;
    height: 37px;
    min-width: 37px;
    border-radius: 9px;
    display: grid;
    place-items: center;
    background: #e5f6fb;
    color: #078dcc;
    font-size: 17px;
}

.summary-card:nth-child(2) .summary-icon {
    background: #eaf8ef;
    color: #29945b;
}

.summary-card:nth-child(3) .summary-icon {
    background: #fff5df;
    color: #bd851d;
}

.summary-card:nth-child(4) .summary-icon {
    background: #f0edff;
    color: #7865c8;
}

.summary-info {
    min-width: 0;
}

.summary-info span {
    display: block;
    font-size: 8px;
    color: #91a4af;
    margin-bottom: 7px;
}

.summary-info strong {
    display: block;
    font-size: 17px;
    color: #35546a;
    overflow-wrap: anywhere;
}

.summary-info small {
    display: block;
    color: #91a4af;
    font-size: 7px;
    margin-top: 4px;
}

/* REPORT PANELS */
.report-grid {
    display: grid;
    grid-template-columns: 1.4fr 1fr;
    gap: 15px;
    margin-bottom: 18px;
}

.report-panel {
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 12px;
    padding: 17px;
    min-width: 0;
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 18px;
}

.panel-heading h2 {
    color: #35546a;
    font-size: 11px;
    margin-bottom: 5px;
}

.panel-heading p {
    color: #91a4af;
    font-size: 8px;
}

/* MONTHLY BAR CHART */
.monthly-chart {
    height: 205px;
    display: flex;
    align-items: flex-end;
    gap: 9px;
    padding: 10px 2px 0;
    border-bottom: 1px solid #e9f0f3;
}

.month-column {
    flex: 1;
    min-width: 0;
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-end;
    gap: 7px;
}

.month-value {
    color: #8299a7;
    font-size: 7px;
    white-space: nowrap;
}

.month-bar-area {
    height: 145px;
    width: 100%;
    display: flex;
    align-items: flex-end;
    justify-content: center;
}

.month-bar {
    width: min(25px, 80%);
    min-height: 2px;
    background: #078dcc;
    border-radius: 5px 5px 0 0;
    transition: .2s;
}

.month-bar:hover {
    background: #045f8a;
}

.month-label {
    color: #8299a7;
    font-size: 7px;
    padding-bottom: 8px;
}

/* YEARLY COMPARISON */
.yearly-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.yearly-row {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.yearly-label {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    color: #587486;
    font-size: 9px;
}

.yearly-label strong {
    color: #35546a;
    font-size: 9px;
}

.yearly-track {
    width: 100%;
    height: 9px;
    border-radius: 10px;
    background: #edf3f6;
    overflow: hidden;
}

.yearly-fill {
    height: 100%;
    border-radius: 10px;
    background: #078dcc;
}

.yearly-row.current .yearly-fill {
    background: #20a6d5;
}

/* RECORDS TABLE */
.records-panel {
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 12px;
    padding: 17px;
    margin-bottom: 18px;
}

.records-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 15px;
}

.records-heading h2 {
    color: #35546a;
    font-size: 11px;
    margin-bottom: 5px;
}

.records-heading p {
    color: #91a4af;
    font-size: 8px;
}

.records-search {
    width: 220px;
    max-width: 45%;
    border: 1px solid #edf1f3;
    background: #fafcfd;
    border-radius: 5px;
    padding: 9px 10px;
    outline: none;
    font-size: 9px;
}

.records-search:focus {
    border-color: #078dcc;
}

.table-container {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 620px;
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

.order-code {
    font-weight: bold;
}

.status-badge {
    display: inline-block;
    padding: 5px 8px;
    border-radius: 12px;
    font-size: 7px;
    font-weight: bold;
    background: #eaf1f5;
    color: #587486;
}

.status-completed {
    background: #e7f8ef;
    color: #258451;
}

.status-pending {
    background: #fff5df;
    color: #b77b12;
}

.status-transit {
    background: #e5f6fb;
    color: #078dcc;
}

.status-cancelled {
    background: #fff0ee;
    color: #bd5147;
}

.empty-message {
    padding: 20px;
    text-align: center;
    color: #91a4af;
    font-size: 10px;
}

/* IMPORT AND EXPORT */
.export-panel {
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 12px;
    padding: 17px;
    margin-bottom: 20px;
}

.export-heading {
    margin-bottom: 15px;
}

.export-heading h2 {
    font-size: 11px;
    color: #35546a;
    margin-bottom: 5px;
}

.export-heading p {
    font-size: 8px;
    color: #91a4af;
}

.export-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
}

.import-form {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.import-form input[type="file"] {
    max-width: 230px;
    font-size: 9px;
    color: #8299a7;
}

.primary-button,
.secondary-button {
    border: none;
    border-radius: 7px;
    padding: 10px 14px;
    font-size: 9px;
    font-weight: bold;
    cursor: pointer;
    display: inline-block;
}

.primary-button {
    background: #078dcc;
    color: white;
}

.primary-button:hover {
    background: #056f9f;
}

.secondary-button {
    background: #e5f6fb;
    color: #078dcc;
}

.secondary-button:hover {
    background: #d4edf6;
}

.csv-note {
    color: #91a4af;
    font-size: 8px;
    margin-top: 13px;
    line-height: 1.6;
}

/* RESPONSIVE */
@media (max-width: 1050px) {
    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .report-grid {
        grid-template-columns: 1fr;
    }
}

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

    .sidebar-bottom {
        margin-top: auto;
        width: 100%;
        transform: translateY(-15px);
        padding-top: 0;
        padding-bottom: 20px;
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

    .page-header {
        align-items: flex-start;
    }

    .monthly-chart {
        gap: 4px;
    }

    .month-value {
        font-size: 6px;
    }
}

@media (max-width: 450px) {
    .summary-grid {
        grid-template-columns: 1fr;
    }

    .page-header {
        flex-direction: column;
    }

    .records-heading {
        align-items: stretch;
        flex-direction: column;
    }

    .records-search {
        width: 100%;
        max-width: none;
    }

    .export-actions {
        align-items: flex-start;
        flex-direction: column;
    }

    .import-form {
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

            <a href="delivery_tracking.php">
                <span class="nav-icon">♧</span>
                <span>Delivery Tracking</span>
            </a>

            <a href="reports.php" class="active">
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
                    <p class="eyebrow">BUSINESS PERFORMANCE</p>
                    <h1>Reports & Export</h1>
                    <p>Monitor sales performance and download business reports.</p>
                </div>

                <form method="GET">
                    <select name="year"
                            class="year-select"
                            onchange="this.form.submit()">

                        <?php foreach ($availableYears as $year): ?>
                            <option value="<?= (int)$year ?>"
                                <?= $selectedYear === $year ? 'selected' : '' ?>>
                                Year <?= (int)$year ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </form>

            </div>

            <?php if ($databaseError): ?>
                <div class="database-message">
                    Some database information could not be loaded.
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

            <?php if ($reportSource === 'demo'): ?>
                <div class="demo-message">
                    No database records were found for <?= (int)$selectedYear ?>.
                    Sample demonstration data is displayed. Import a CSV file
                    to display your own report records.
                </div>
            <?php elseif ($reportSource === 'imported'): ?>
                <div class="demo-message">
                    The report is currently displaying imported CSV records
                    for <?= (int)$selectedYear ?>.
                </div>
            <?php endif; ?>

            <span class="source-label">
                DATA SOURCE: <?= e($sourceLabel) ?>
            </span>

            <!-- SUMMARY CARDS -->
            <section class="summary-grid">

                <div class="summary-card">
                    <div class="summary-icon">₱</div>

                    <div class="summary-info">
                        <span>Total Sales</span>
                        <strong>RM <?= number_format($totalSales, 2) ?></strong>
                        <small>Sales recorded in <?= (int)$selectedYear ?></small>
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-icon">▤</div>

                    <div class="summary-info">
                        <span>Total Orders</span>
                        <strong><?= number_format($totalOrders) ?></strong>
                        <small>Orders recorded this year</small>
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-icon">✓</div>

                    <div class="summary-info">
                        <span>Completed Orders</span>
                        <strong><?= number_format($completedOrders) ?></strong>
                        <small>Successfully completed orders</small>
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-icon">◷</div>

                    <div class="summary-info">
                        <span>Average Order Value</span>
                        <strong>RM <?= number_format($averageOrderValue, 2) ?></strong>
                        <small>Average sales per order</small>
                    </div>
                </div>

            </section>

            <!-- CHARTS -->
            <section class="report-grid">

                <!-- MONTHLY SALES -->
                <div class="report-panel">

                    <div class="panel-heading">
                        <div>
                            <h2>Monthly Sales Overview</h2>
                            <p>Sales performance for <?= (int)$selectedYear ?></p>
                        </div>
                    </div>

                    <div class="monthly-chart">

                        <?php foreach ($monthlySales as $month => $amount): ?>

                            <?php
                            $barHeight = ($amount / $maxMonthlySales) * 100;
                            ?>

                            <div class="month-column">

                                <span class="month-value">
                                    <?= $amount > 0
                                        ? number_format($amount / 1000, 1) . 'k'
                                        : '0' ?>
                                </span>

                                <div class="month-bar-area">

                                    <div class="month-bar"
                                         style="height: <?= max(2, $barHeight) ?>%;"
                                         title="<?= e($monthNames[$month]) ?>: RM <?= number_format($amount, 2) ?>">
                                    </div>

                                </div>

                                <span class="month-label">
                                    <?= e($monthNames[$month]) ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

                <!-- YEARLY COMPARISON -->
                <div class="report-panel">

                    <div class="panel-heading">
                        <div>
                            <h2>Yearly Sales Comparison</h2>
                            <p>Sales performance by year</p>
                        </div>
                    </div>

                    <div class="yearly-list">

                        <?php foreach ($yearlySales as $year => $amount): ?>

                            <?php
                            $yearBarWidth = ($amount / $maxYearlySales) * 100;
                            ?>

                            <div class="yearly-row <?= $year === $selectedYear ? 'current' : '' ?>">

                                <div class="yearly-label">
                                    <span>
                                        <?= (int)$year ?>
                                        <?= $year === $selectedYear ? '(Selected)' : '' ?>
                                    </span>

                                    <strong>
                                        RM <?= number_format($amount, 2) ?>
                                    </strong>
                                </div>

                                <div class="yearly-track">
                                    <div class="yearly-fill"
                                         style="width: <?= $yearBarWidth ?>%;">
                                    </div>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

            </section>

            <!-- SALES RECORDS -->
            <section class="records-panel">

                <div class="records-heading">

                    <div>
                        <h2>Sales Records</h2>
                        <p>Order transactions for <?= (int)$selectedYear ?></p>
                    </div>

                    <input type="text"
                           id="recordsSearch"
                           class="records-search"
                           placeholder="⌕ Search sales records..."
                           onkeyup="filterRecords()">

                </div>

                <div class="table-container">

                    <table id="recordsTable">

                        <thead>
                            <tr>
                                <th>ORDER ID</th>
                                <th>CUSTOMER NAME</th>
                                <th>ORDER DATE</th>
                                <th>TOTAL AMOUNT</th>
                                <th>ORDER STATUS</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($records as $record): ?>

                                <?php
                                $status = strtolower(trim($record['OrderStatus'] ?? ''));

                                if ($status === 'completed') {
                                    $statusClass = 'status-completed';
                                } elseif ($status === 'pending') {
                                    $statusClass = 'status-pending';
                                } elseif (
                                    in_array(
                                        $status,
                                        ['in transit', 'transit', 'out for delivery', 'shipped'],
                                        true
                                    )
                                ) {
                                    $statusClass = 'status-transit';
                                } elseif ($status === 'cancelled') {
                                    $statusClass = 'status-cancelled';
                                } else {
                                    $statusClass = '';
                                }
                                ?>

                                <tr>

                                    <td class="order-code">
                                        #<?= e($record['OrderID']) ?>
                                    </td>

                                    <td>
                                        <?= e($record['Fullname'] ?? 'Unknown Customer') ?>
                                    </td>

                                    <td>
                                        <?= e(date(
                                            'd M Y',
                                            strtotime($record['OrderDate'])
                                        )) ?>
                                    </td>

                                    <td>
                                        RM <?= number_format(
                                            (float)$record['TotalAmount'],
                                            2
                                        ) ?>
                                    </td>

                                    <td>
                                        <span class="status-badge <?= e($statusClass) ?>">
                                            <?= e($record['OrderStatus']) ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (empty($records)): ?>
                                <tr>
                                    <td colspan="5" class="empty-message">
                                        No sales records found for this year.
                                    </td>
                                </tr>
                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <!-- IMPORT AND EXPORT -->
            <section class="export-panel">

                <div class="export-heading">
                    <h2>Import & Export Reports</h2>
                    <p>Import sales records or download the selected year's report.</p>
                </div>

                <div class="export-actions">

                    <!-- CSV IMPORT -->
                    <form method="POST"
                          enctype="multipart/form-data"
                          class="import-form">

                        <input type="hidden" name="action" value="import_csv">

                        <input type="file"
                               name="report_file"
                               accept=".csv,text/csv"
                               required>

                        <button type="submit" class="secondary-button">
                            ↑ Import CSV
                        </button>

                    </form>

                    <!-- CSV EXPORT -->
                    <a class="primary-button"
                       href="reports.php?year=<?= (int)$selectedYear ?>&export=csv">
                        ↓ Export CSV
                    </a>

                </div>

                <p class="csv-note">
                    CSV file headings required:
                    Order ID, Customer Name, Order Date, Total Amount and Order Status.
                    The Order Date format must be YYYY-MM-DD.
                </p>

            </section>

        </div>

    </main>

</div>

<script>
/* =====================================
   SALES RECORD SEARCH
===================================== */
function filterRecords() {

    const search = document
        .getElementById('recordsSearch')
        .value.toLowerCase();

    const rows = document.querySelectorAll('#recordsTable tbody tr');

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
