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

function statusClass($status)
{
    $status = strtolower(trim((string)$status));
    if ($status === 'pending') return 'pending';
    if ($status === 'processing') return 'processing';
    if (in_array($status, ['in transit', 'transit', 'out for delivery'], true)) return 'transit';
    if ($status === 'delivered') return 'delivered';
    return 'processing';
}

/*
 * REPORT DATA RULES
 * 2023-2026: use actual database records when available.
 *            If no actual records exist, use clearly labelled demo records.
 * 2027:      use actual database or imported CSV records only.
 *            No invented sales are added because 2027 is still in progress.
 */

$allowedYears = [2023, 2024, 2025, 2026, 2027];
$currentYear = 2027;
$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : $currentYear;

if (!in_array($selectedYear, $allowedYears, true)) {
    $selectedYear = $currentYear;
}

$startDate = $selectedYear . '-01-01';
$endDate = ($selectedYear + 1) . '-01-01';

$months = [
    1 => 'Jan',
    2 => 'Feb',
    3 => 'Mar',
    4 => 'Apr',
    5 => 'May',
    6 => 'Jun',
    7 => 'Jul',
    8 => 'Aug',
    9 => 'Sep',
    10 => 'Oct',
    11 => 'Nov',
    12 => 'Dec'
];

/* DEMONSTRATION MONTHLY SALES FOR COMPLETED YEARS ONLY */
$demoMonthlySales = [
    2023 => [850, 920, 780, 1100, 1250, 980, 1150, 1300, 1050, 1200, 950, 1400],
    2024 => [1200, 1350, 1100, 1450, 1600, 1500, 1700, 1550, 1800, 1650, 1900, 2100],
    2025 => [1600, 1750, 1900, 1800, 2100, 2200, 1950, 2300, 2400, 2150, 2500, 2800],
    2026 => [2200, 2350, 2500, 2400, 2650, 2800, 2750, 2900, 3100, 2950, 3200, 3500]
];

$demoCustomers = [
    'Ahmad Faiz',
    'Siti Aisyah',
    'Muhammad Amir',
    'Nur Hidayah',
    'Daniel Tan',
    'Lim Wei Jian',
    'Aiman Hakim',
    'Farah Nadia',
    'Raj Kumar',
    'Siti Nur',
    'Amirul Hakim',
    'Nadia Syafiqah'
];

$demoStatuses = [
    'Delivered',
    'Delivered',
    'Processing',
    'Delivered',
    'Pending',
    'Delivered',
    'Processing',
    'Delivered',
    'Delivered',
    'Pending',
    'Delivered',
    'Delivered'
];

/* GET ACTUAL DATABASE RECORDS FOR SELECTED YEAR */
$dbRecords = [];
$dbError = '';

$stmt = $conn->prepare("
    SELECT
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        c.Fullname
    FROM `order` o
    LEFT JOIN customer c ON o.CustomerID = c.CustomerID
    WHERE o.OrderDate >= ? AND o.OrderDate < ?
    ORDER BY o.OrderDate DESC, o.OrderID DESC
");

if ($stmt) {
    $stmt->bind_param("ss", $startDate, $endDate);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $dbRecords[] = [
                'OrderID' => $row['OrderID'],
                'Fullname' => $row['Fullname'] ?? 'Customer',
                'OrderDate' => $row['OrderDate'],
                'TotalAmount' => (float)$row['TotalAmount'],
                'OrderStatus' => $row['OrderStatus'] ?? 'Processing'
            ];
        }
    } else {
        $dbError = 'Unable to retrieve order records from the database.';
    }
    $stmt->close();
} else {
    $dbError = 'Unable to prepare the order report query. Check the database table and column names.';
}

/* IMPORT CSV */
$importMessage = '';
$importError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_csv'])) {
    $postedYear = isset($_POST['year']) ? (int)$_POST['year'] : $selectedYear;
    if (in_array($postedYear, $allowedYears, true)) {
        $selectedYear = $postedYear;
        $startDate = $selectedYear . '-01-01';
        $endDate = ($selectedYear + 1) . '-01-01';
    }

    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $importError = 'Please select a valid CSV file.';
    } else {
        $extension = strtolower(pathinfo($_FILES['csv_file']['name'], PATHINFO_EXTENSION));

        if ($extension !== 'csv') {
            $importError = 'Only CSV files are allowed.';
        } else {
            $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');

            if ($handle === false) {
                $importError = 'Unable to read the uploaded CSV file.';
            } else {
                $header = fgetcsv($handle);
                $importedRecords = [];

                if ($header) {
                    /* Remove UTF-8 BOM from the first heading if present. */
                    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);

                    $header = array_map(function ($value) {
                        return strtolower(trim($value));
                    }, $header);

                    $requiredColumns = [
                        'order id',
                        'customer name',
                        'order date',
                        'total amount',
                        'order status'
                    ];

                    $missingColumns = array_diff($requiredColumns, $header);

                    if (empty($missingColumns)) {
                        $positions = array_flip($header);

                        while (($row = fgetcsv($handle)) !== false) {
                            if (count($row) < count($header)) continue;

                            $orderID = trim($row[$positions['order id']]);
                            $customer = trim($row[$positions['customer name']]);
                            $date = trim($row[$positions['order date']]);
                            $amountText = str_replace([',', 'RM', ' '], '', trim($row[$positions['total amount']]));
                            $status = trim($row[$positions['order status']]);

                            $dateTime = DateTime::createFromFormat('!Y-m-d', $date);

                            if (
                                $orderID === '' ||
                                $customer === '' ||
                                !$dateTime ||
                                $dateTime->format('Y-m-d') !== $date ||
                                !is_numeric($amountText) ||
                                (float)$amountText < 0
                            ) {
                                continue;
                            }

                            if ((int)$dateTime->format('Y') !== $selectedYear) continue;

                            $importedRecords[] = [
                                'OrderID' => $orderID,
                                'Fullname' => $customer,
                                'OrderDate' => $date,
                                'TotalAmount' => (float)$amountText,
                                'OrderStatus' => $status !== '' ? $status : 'Processing'
                            ];
                        }

                        if ($importedRecords) {
                            $_SESSION['imported_report_records'][$selectedYear] = $importedRecords;
                            $importMessage = count($importedRecords) .
                                ' CSV records imported successfully for ' . $selectedYear .
                                '. The imported records are displayed in this report.';
                        } else {
                            $importError = 'No valid records were found for ' . $selectedYear .
                                '. Check the date and required CSV columns.';
                        }
                    } else {
                        $importError = 'CSV columns do not match the required format.';
                    }
                } else {
                    $importError = 'The CSV file is empty.';
                }

                fclose($handle);
            }
        }
    }
}

/* CHOOSE THE DATA SOURCE: IMPORTED CSV > DATABASE > DEMO FOR COMPLETED YEARS */
$usingImportedRecords = false;
$usingDemoRecords = false;
$records = [];

if (
    isset($_SESSION['imported_report_records'][$selectedYear]) &&
    is_array($_SESSION['imported_report_records'][$selectedYear])
) {
    $records = $_SESSION['imported_report_records'][$selectedYear];
    $usingImportedRecords = true;
} elseif (!empty($dbRecords)) {
    $records = $dbRecords;
} elseif ($selectedYear < $currentYear) {
    $usingDemoRecords = true;

    foreach ($demoMonthlySales[$selectedYear] as $index => $sales) {
        $month = $index + 1;
        $records[] = [
            'OrderID' => 'DEMO-' . $selectedYear . '-' . str_pad((string)$month, 3, '0', STR_PAD_LEFT),
            'Fullname' => $demoCustomers[$index],
            'OrderDate' => sprintf('%04d-%02d-15', $selectedYear, $month),
            'TotalAmount' => (float)$sales,
            'OrderStatus' => $demoStatuses[$index]
        ];
    }
}

/* MONTHLY SALES ARE ALWAYS CALCULATED FROM THE DISPLAYED RECORDS */
$monthlySales = array_fill(1, 12, 0.0);

foreach ($records as $record) {
    $month = (int)date('n', strtotime($record['OrderDate']));
    if ($month >= 1 && $month <= 12) {
        $monthlySales[$month] += (float)$record['TotalAmount'];
    }
}

/* CURRENT YEAR: ONLY SHOW MONTHS UP TO THE CURRENT MONTH */
$monthsToDisplay = ($selectedYear === $currentYear) ? (int)date('n') : 12;
if ($selectedYear === $currentYear && $monthsToDisplay < 1) {
    $monthsToDisplay = 1;
}

/* SUMMARY CARDS */
$totalSales = array_sum($monthlySales);
$totalOrders = count($records);

$customerNames = [];
foreach ($records as $record) {
    $customerNames[] = trim($record['Fullname'] ?? 'Customer');
}
$totalCustomers = count(array_unique($customerNames));

$averageOrder = $totalOrders > 0 ? $totalSales / $totalOrders : 0;

/* YEARLY COMPARISON: COMPLETED YEARS 2023-2026 */
$yearlySales = [];

foreach ([2023, 2024, 2025, 2026] as $year) {
    $yearlySales[$year] = array_sum($demoMonthlySales[$year]);
}

/* Replace demo annual totals with real database totals where available. */
$yearResult = $conn->query("
    SELECT YEAR(OrderDate) AS report_year, SUM(TotalAmount) AS total_sales
    FROM `order`
    WHERE OrderDate >= '2023-01-01' AND OrderDate < '2027-01-01'
    GROUP BY YEAR(OrderDate)
");

if ($yearResult) {
    while ($row = $yearResult->fetch_assoc()) {
        $year = (int)$row['report_year'];
        if (isset($yearlySales[$year])) {
            $yearlySales[$year] = (float)$row['total_sales'];
        }
    }
}

/* Use imported records for yearly comparison when the selected year is historical. */
if ($usingImportedRecords && $selectedYear <= 2026) {
    $yearlySales[$selectedYear] = $totalSales;
}

/* EXPORT CSV: exports exactly the records currently displayed */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'AquaTrack_Report_' . $selectedYear . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');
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
            $record['OrderID'],
            $record['Fullname'],
            $record['OrderDate'],
            number_format((float)$record['TotalAmount'], 2, '.', ''),
            $record['OrderStatus']
        ]);
    }

    fclose($output);
    exit();
}

/* CHART MAXIMUMS */
$monthlyValues = array_slice($monthlySales, 0, $monthsToDisplay, true);
$maxMonthlySales = max(1, max($monthlyValues ?: [0]));
$maxYearlySales = max(1, max($yearlySales ?: [0]));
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
            background: #f1f7fa;
            color: #173e56;
        }

        a {
            text-decoration: none;
        }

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
            flex-shrink: 0;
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

        .logout-link:hover {
            background: #124d70;
            border-radius: 7px;
        }

        /* MAIN / TOPBAR */
        .main-content {
            flex: 1;
            min-width: 0;
        }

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
            position: relative;
            padding: 5px;
        }

        .notification-button svg {
            width: 20px;
            height: 20px;
        }

        .notification-dot {
            position: absolute;
            top: 3px;
            right: 2px;
            width: 8px;
            height: 8px;
            background: #078dcc;
            border-radius: 50%;
            border: 1px solid white;
        }

        .notification-dropdown {
            display: none;
            position: absolute;
            top: 39px;
            right: -15px;
            width: 425px;
            max-width: calc(100vw - 35px);
            background: white;
            border: 1px solid #e7eef2;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(30, 60, 80, .12);
            z-index: 999;
            overflow: hidden;
        }

        .notification-dropdown.show {
            display: block;
        }

        .notification-header {
            height: 60px;
            padding: 0 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #edf1f3;
        }

        .notification-header strong {
            font-size: 16px;
            color: #173e56;
        }

        .notification-header button {
            border: none;
            background: transparent;
            color: #078dcc;
            font-size: 11px;
            cursor: pointer;
        }

        .notification-item {
            min-height: 92px;
            padding: 18px 20px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
            border-bottom: 1px solid #edf1f3;
        }

        .notification-circle {
            width: 46px;
            height: 46px;
            min-width: 46px;
            background: #e5f6fb;
            color: #078dcc;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 23px;
        }

        .notification-content {
            flex: 1;
            padding-top: 3px;
        }

        .notification-content strong {
            font-size: 13px;
            color: #173e56;
        }

        .notification-content p {
            font-size: 12px;
            color: #8299a7;
            margin-top: 7px;
        }

        .notification-content small {
            display: block;
            font-size: 10px;
            color: #a0adb4;
            margin-top: 7px;
        }

        .unread-dot {
            width: 7px;
            height: 7px;
            background: #078dcc;
            border-radius: 50%;
            margin-top: 8px;
        }

        .notification-item.read {
            opacity: .65;
        }

        .notification-item.read .unread-dot {
            display: none;
        }

        .notification-footer {
            padding: 13px 20px;
            text-align: center;
            background: #fafcfd;
            color: #91a4af;
            font-size: 10px;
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
            font-size: 12px;
            font-weight: bold;
        }

        .admin-details strong {
            display: block;
            font-size: 10px;
        }

        .admin-details span {
            font-size: 8px;
            color: #91a4af;
        }

        /* CONTENT */
        .content {
            padding: 25px 28px;
            max-width: 1500px;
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
            letter-spacing: 1.5px;
            margin-bottom: 10px;
        }

        .page-header h1 {
            font-size: 21px;
            font-weight: 500;
            margin-bottom: 7px;
        }

        .page-header p {
            font-size: 10px;
            color: #8299a7;
        }

        .year-form {
            display: flex;
            gap: 8px;
        }

        .year-form select {
            height: 36px;
            border: 1px solid #dce8ee;
            border-radius: 6px;
            padding: 0 10px;
            background: white;
            color: #35546a;
        }

        .primary-button {
            height: 36px;
            padding: 0 14px;
            border: none;
            border-radius: 6px;
            background: #078dcc;
            color: white;
            font-size: 10px;
            font-weight: bold;
            cursor: pointer;
        }

        .notice,
        .success-message,
        .error-message {
            padding: 11px 13px;
            border-radius: 7px;
            font-size: 9px;
            margin-bottom: 17px;
        }

        .notice {
            background: #fff8e8;
            border: 1px solid #f3dfad;
            color: #86631d;
        }

        .success-message {
            background: #e8f8ef;
            color: #267849;
            border: 1px solid #ccebd8;
        }

        .error-message {
            background: #fff0ef;
            color: #b13e37;
            border: 1px solid #f2d0ce;
        }

        /* SUMMARY CARDS */
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 13px;
            margin-bottom: 20px;
        }

        .summary-card {
            background: white;
            border: 1px solid #e4edf1;
            border-radius: 11px;
            padding: 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 85px;
        }

        .summary-icon {
            width: 42px;
            height: 42px;
            min-width: 42px;
            border-radius: 10px;
            background: #e5f6fb;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 20px;
        }

        .summary-info p {
            color: #8299a7;
            font-size: 9px;
            margin-bottom: 6px;
        }

        .summary-info h2 {
            font-size: 19px;
        }

        /* CHARTS */
        .chart-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.5fr) minmax(260px, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }

        .chart-card {
            background: white;
            border: 1px solid #e4edf1;
            border-radius: 12px;
            padding: 20px;
            min-width: 0;
        }

        .chart-heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 18px;
        }

        .chart-heading h2 {
            font-size: 14px;
            margin-bottom: 6px;
        }

        .chart-heading p {
            color: #91a4af;
            font-size: 9px;
        }

        .chart-label {
            background: #e5f6fb;
            color: #078dcc;
            border-radius: 5px;
            padding: 5px 8px;
            font-size: 8px;
        }

        .monthly-chart,
        .yearly-chart {
            height: 230px;
            display: flex;
            align-items: flex-end;
            gap: 9px;
            padding: 12px 5px 0;
            border-bottom: 1px solid #dfe9ee;
        }

        .month-column,
        .year-column {
            flex: 1;
            min-width: 0;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-end;
        }

        .bar-value,
        .year-value {
            color: #8299a7;
            font-size: 7px;
            margin-bottom: 5px;
            white-space: nowrap;
        }

        .month-bar,
        .year-bar {
            width: 65%;
            max-width: 35px;
            min-height: 3px;
            background: linear-gradient(180deg, #27b9e5, #078dcc);
            border-radius: 5px 5px 0 0;
        }

        .month-label,
        .year-label {
            color: #8299a7;
            font-size: 8px;
            margin-top: 8px;
            position: relative;
            bottom: -21px;
        }

        .monthly-chart-area,
        .yearly-chart-area {
            padding-bottom: 24px;
        }

        .chart-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 14px;
            color: #91a4af;
            font-size: 8px;
        }

        .chart-legend {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .legend-dot {
            width: 8px;
            height: 8px;
            border-radius: 2px;
            background: #078dcc;
        }

        /* SALES RECORDS / IMPORT EXPORT */
        .records-panel {
            background: white;
            border: 1px solid #e4edf1;
            border-radius: 12px;
            padding: 19px;
            margin-bottom: 20px;
        }

        .records-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 18px;
        }

        .records-heading h2 {
            font-size: 15px;
            margin-bottom: 5px;
        }

        .records-heading p {
            color: #91a4af;
            font-size: 9px;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .export-button,
        .import-button {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            border: none;
            border-radius: 6px;
            padding: 10px 13px;
            font-size: 9px;
            font-weight: bold;
            cursor: pointer;
        }

        .export-button {
            background: #078dcc;
            color: white;
        }

        .import-button {
            background: #e5f6fb;
            color: #078dcc;
        }

        .import-form {
            background: #f7fbfd;
            border: 1px solid #e5eef2;
            border-radius: 8px;
            padding: 13px;
            margin-bottom: 17px;
        }

        .import-form label {
            display: block;
            color: #35546a;
            font-size: 9px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .import-form input {
            max-width: 100%;
            font-size: 9px;
            margin-right: 10px;
        }

        .import-help {
            color: #8299a7;
            font-size: 8px;
            margin-top: 8px;
        }

        .table-container {
            width: 100%;
            overflow-x: auto;
        }

        .records-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .records-table th {
            color: #91a4af;
            font-size: 8px;
            text-align: left;
            padding: 12px 9px;
            border-bottom: 1px solid #edf2f5;
        }

        .records-table td {
            color: #35546a;
            font-size: 9px;
            padding: 13px 9px;
            border-bottom: 1px solid #f0f3f5;
        }

        .order-code,
        .amount {
            font-weight: bold;
        }

        .status {
            display: inline-block;
            padding: 5px 8px;
            border-radius: 12px;
            font-size: 7px;
        }

        .status.pending {
            background: #fff5df;
            color: #b77b12;
        }

        .status.processing {
            background: #eaf2ff;
            color: #4779bc;
        }

        .status.transit {
            background: #e5f6fb;
            color: #0784b9;
        }

        .status.delivered {
            background: #e7f8ef;
            color: #258451;
        }

        .empty-records {
            text-align: center;
            color: #91a4af;
            padding: 30px !important;
        }

        /* INTERACTIVE SALES CHART */
        .month-bar, .year-bar {
            cursor:  pointer;
            transition: all 0.25s ease;
        }

        .month-bar:hover, .year-bar:hover {
            background: linear-gradient(180deg, #65d5f5, #056b9d);
            transform: scaleX(1.12);
        } 

        /* SALES DETAILS MODAL */
        .sales-modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(5, 35, 55, 0.55);
            z-index: 2000;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .sales-modal.show {
            display: flex;
        }

        .sales-modal-content {
            background: white;
            width: 100%;
            max-width: 420px;
            border-radius: 14px;
            padding: 25px;
            position: relative;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.15);
            animation: modalAppear 0.2s ease;
        }

        @keyframes modalAppear {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .sales-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 22px;
        }

        .sales-modal-header h2 {
            font-size: 17px;
            color: #173e56;
        }

        .close-modal {
            border: none;
            background: #edf5f8;
            color: #35546a;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            font-size: 18px;
            cursor: pointer;
        }

        .sales-modal-label {
            color: #8299a7;
            font-size: 11px;
            margin-bottom: 8px;
        }

        .sales-modal-amount {
            font-size: 28px;
            font-weight: bold;
            color: #078dcc;
            margin-bottom: 22px;
        }

        .sales-modal-details {
            border-top: 1px solid #e7eef2;
            padding-top: 15px;
        }

        .sales-detail-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 13px;
            font-size: 11px;
        }

        .sales-detail-row span {
            color: #8299a7;
        }

        .sales-detail-row strong {
            color: #173e56;
        }

        /* RESPONSIVE */
        @media (max-width: 1050px) {
            .summary-cards {
                grid-template-columns: repeat(2, 1fr);
            }

            .chart-grid {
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
                padding: 18px 13px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .year-form {
                width: 100%;
            }

            .year-form select {
                flex: 1;
            }

            .records-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .notification-dropdown {
                width: min(425px, calc(100vw - 85px));
                right: -65px;
            }
        }

        @media (max-width: 450px) {
            .summary-cards {
                gap: 8px;
            }

            .summary-card {
                padding: 10px;
                gap: 7px;
            }

            .summary-icon {
                width: 33px;
                height: 33px;
                min-width: 33px;
                font-size: 16px;
            }

            .summary-info p {
                font-size: 7px;
            }

            .summary-info h2 {
                font-size: 15px;
            }

            .chart-card,
            .records-panel {
                padding: 13px;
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
            </nav>

            <div class="sidebar-bottom">

                <div class="support-card">
                    <div class="support-icon">▣</div>
                    <h4>Need assistance?</h4>
                    <p>Our support team is here.</p>
                    <a href="support.php">Get help →</a>
                </div>

                <a href="../logout.php" class="logout-link"
                    onclick="return confirm('Are you sure you want to log out?')">
                    ↪ &nbsp; Logout
                </a>

            </div>
        </aside>

        <main class="main-content">

            <!-- TOPBAR -->
            <header class="topbar">

                <div class="topbar-search">
                    <span>⌕</span>
                    <input type="text" placeholder="Search page...">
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

                            <span class="notification-dot"
                                id="notificationDot"></span>

                        </button>

                        <div class="notification-dropdown"
                            id="notificationDropdown">

                            <div class="notification-header">

                                <strong>Notifications</strong>

                                <button type="button" id="markAllRead">
                                    Mark all as read
                                </button>

                            </div>

                            <div class="notification-item unread">

                                <div class="notification-circle">✓</div>

                                <div class="notification-content">

                                    <strong>Customer insights</strong>

                                    <p>Top customer ranking is available.</p>

                                    <small>Recent update</small>

                                </div>

                                <span class="unread-dot"></span>

                            </div>

                            <div class="notification-item unread">

                                <div class="notification-circle">!</div>

                                <div class="notification-content">

                                    <strong>Order updates</strong>

                                    <p>Check your latest order records.</p>

                                    <small>Recent update</small>

                                </div>

                                <span class="unread-dot"></span>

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

            <div class="content">

                <!-- PAGE HEADER -->
                <section class="page-header">

                    <div>

                        <p class="eyebrow">BUSINESS PERFORMANCE</p>

                        <h1>Reports & Export</h1>

                        <p>
                            Monitor sales performance and review AquaTrack order records.
                        </p>

                    </div>

                    <form method="GET" class="year-form">

                        <select name="year">

                            <?php foreach ($allowedYears as $year): ?>

                                <option value="<?= $year ?>"
                                    <?= $selectedYear === $year ? 'selected' : '' ?>>

                                    <?= $year ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <button type="submit" class="primary-button">
                            View Report
                        </button>

                    </form>

                </section>

                <!-- IMPORT / ERROR MESSAGES -->

                <?php if ($importMessage !== ''): ?>

                    <div class="success-message">
                        <?= e($importMessage) ?>
                    </div>

                <?php endif; ?>

                <?php if ($importError !== ''): ?>

                    <div class="error-message">
                        <?= e($importError) ?>
                    </div>

                <?php endif; ?>

                <?php if ($dbError !== ''): ?>

                    <div class="error-message">
                        <?= e($dbError) ?>
                    </div>

                <?php endif; ?>

                <!-- DEMO / DATA NOTICE -->

                <?php if ($usingDemoRecords): ?>

                    <div class="notice">

                        Demonstration records are displayed because no actual database
                        records are available for <?= $selectedYear ?>.
                        These are sample records for interface testing,
                        not actual company sales.

                    </div>

                <?php elseif ($usingImportedRecords): ?>

                    <div class="notice">

                        Imported CSV records are currently displayed for
                        <?= $selectedYear ?>.
                        These records are stored in the current admin session
                        and are not inserted into the database.

                    </div>

                <?php elseif ($selectedYear === $currentYear && empty($records)): ?>

                    <div class="notice">

                        No actual database records are available for
                        <?= $selectedYear ?> yet.
                        The year is still in progress, so no future sales are generated.

                    </div>

                <?php endif; ?>

                <!-- SUMMARY CARDS -->
                <section class="summary-cards">

                    <div class="summary-card">

                        <div class="summary-icon">💰</div>

                        <div class="summary-info">

                            <p>Total Sales (<?= $selectedYear ?>)</p>

                            <h2>
                                RM <?= number_format($totalSales, 2) ?>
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

                        <div class="summary-icon">📊</div>

                        <div class="summary-info">

                            <p>Average Order Value</p>

                            <h2>
                                RM <?= number_format($averageOrder, 2) ?>
                            </h2>

                        </div>

                    </div>

                    <div class="summary-card">

                        <div class="summary-icon">👥</div>

                        <div class="summary-info">

                            <p>Total Customers</p>

                            <h2>
                                <?= number_format($totalCustomers) ?>
                            </h2>

                        </div>

                    </div>

                </section>

                <!-- SALES CHARTS -->
                <section class="chart-grid">

                    <!-- MONTHLY SALES REPORT -->
                    <div class="chart-card">

                        <div class="chart-heading">

                            <div>

                                <h2>Monthly Sales Report</h2>

                                <p>
                                    Monthly sales performance for <?= $selectedYear ?>.
                                </p>

                            </div>

                            <span class="chart-label">
                                <?= $selectedYear ?>
                            </span>

                        </div>

                        <div class="monthly-chart-area">

                            <div class="monthly-chart">

                                <?php for (
                                    $month = 1;
                                    $month <= $monthsToDisplay;
                                    $month++
                                ): ?>

                                    <?php

                                    $sales = $monthlySales[$month];

                                    $height = $maxMonthlySales > 0
                                        ? ($sales / $maxMonthlySales) * 170
                                        : 3;

                                    ?>

                                    <div class="month-column">

                                        <span class="bar-value">

                                            <?= $sales > 0
                                                ? number_format($sales / 1000, 1) . 'k'
                                                : '0'
                                            ?>

                                        </span>

                                        <div class="month-bar"

                                            style="height: <?= max(3, $height) ?>px;"

                                            data-type="Monthly"
                                            data-period="<?= e($months[$month] . '' . $selectedYear) ?>"
                                            data-amount="<?= number_format($sales, 2, '.', '') ?>"

                                            role="button"
                                            tabindex="0"
                                            aria-label="<?= e($months[$month]) ?> sales: RM <?= number_format($sales, 2) ?>"

                                            title="<?= e($months[$month]) ?>: RM <?= number_format($sales, 2) ?>">

                                        </div>

                                        <span class="month-label">
                                            <?= e($months[$month]) ?>
                                        </span>

                                    </div>

                                <?php endfor; ?>

                            </div>

                        </div>

                        <div class="chart-footer">

                            <span class="chart-legend">

                                <span class="legend-dot"></span>

                                Monthly Sales (RM)

                            </span>

                            <span>
                                RM <?= number_format($totalSales, 2) ?>
                            </span>

                        </div>

                    </div>

                    <!-- YEARLY SALES REPORT -->
                    <div class="chart-card">

                        <div class="chart-heading">

                            <div>

                                <h2>Yearly Sales Report</h2>

                                <p>
                                    Annual sales comparison from 2023 to 2026.
                                </p>

                            </div>

                            <span class="chart-label">
                                4 Years
                            </span>

                        </div>

                        <div class="yearly-chart-area">

                            <div class="yearly-chart">

                                <?php foreach ($yearlySales as $year => $sales): ?>

                                    <?php

                                    $height = $maxYearlySales > 0
                                        ? ($sales / $maxYearlySales) * 170
                                        : 3;

                                    ?>

                                    <div class="year-column">

                                        <span class="year-value">

                                            <?= $sales > 0
                                                ? number_format($sales / 1000, 1) . 'k'
                                                : '0'
                                            ?>

                                        </span>

                                        <div class="year-bar"

                                            style="height: <?= max(3, $height) ?>px;"

                                            data-type="Yearly"
                                            data-period="<?= $year ?>"
                                            data-amount="<?= number_format($sales, 2, '.', '') ?>"

                                            role="button"
                                            tabindex="0"
                                            aria-label="<?= $year ?> sales: RM <?= number_format($sales, 2) ?>"

                                            title="<?= $year ?>: RM <?= number_format($sales, 2) ?>">

                                        </div>

                                        <span class="year-label">
                                            <?= $year ?>
                                        </span>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>

                        <div class="chart-footer">

                            <span class="chart-legend">

                                <span class="legend-dot"></span>

                                Yearly Sales (RM)

                            </span>

                            <span>2023 - 2026</span>

                        </div>

                    </div>

                </section>

                <!-- IMPORT AND EXPORT -->
                <section class="records-panel">

                    <div class="records-heading">

                        <div>

                            <h2>Sales Records</h2>

                            <p>
                                Order records for <?= $selectedYear ?>.
                            </p>

                        </div>

                        <div class="action-buttons">

                            <a class="export-button"

                                href="?year=<?= $selectedYear ?>&export=csv">

                                ↓ Export CSV

                            </a>

                        </div>

                    </div>

                    <!-- IMPORT CSV FORM -->
                    <form method="POST"
                        enctype="multipart/form-data"
                        class="import-form">

                        <label for="csv_file">
                            Import Sales Records (CSV)
                        </label>

                        <input type="file"
                            name="csv_file"
                            id="csv_file"
                            accept=".csv,text/csv"
                            required>

                        <input type="hidden"
                            name="year"
                            value="<?= $selectedYear ?>">

                        <button type="submit"
                            name="import_csv"
                            class="import-button">

                            ↑ Import CSV

                        </button>

                        <p class="import-help">

                            Required CSV columns: Order ID, Customer Name,
                            Order Date, Total Amount, Order Status.
                            Date format: YYYY-MM-DD.
                            Records must belong to <?= $selectedYear ?>.

                        </p>

                    </form>

                    <!-- SALES RECORDS TABLE -->
                    <div class="table-container">

                        <table class="records-table">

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

                                <?php if (!empty($records)): ?>

                                    <?php foreach ($records as $record): ?>

                                        <tr>

                                            <td class="order-code">
                                                <?= e($record['OrderID']) ?>
                                            </td>

                                            <td>
                                                <?= e($record['Fullname'] ?? 'Customer') ?>
                                            </td>

                                            <td>

                                                <?= e(
                                                    date(
                                                        'd M Y',
                                                        strtotime($record['OrderDate'])
                                                    )
                                                ) ?>

                                            </td>

                                            <td class="amount">

                                                RM <?= number_format(
                                                        (float)$record['TotalAmount'],
                                                        2
                                                    ) ?>

                                            </td>

                                            <td>

                                                <span class="status <?= e(statusClass($record['OrderStatus'])) ?>">

                                                    <?= e($record['OrderStatus']) ?>

                                                </span>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>

                                        <td colspan="5" class="empty-records">

                                            No sales records available for
                                            <?= $selectedYear ?>.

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

    <!-- JAVASCRIPT -->
    <div class="sales-modal" id="salesModal">
        <div class="sales-modal-content">
            <div class="sales-modal-header">
                <h2 id="modalTitle">Sales Details</h2>
                <button type="button" class="close-modal" id="closeSalesModal">
                </button>
            </div>
            
            <div class="sales-modal-body">
                <p class="sales-modal-label" id="modalPeriod">Sales Period</p>
                <div class="sales-modal-amount" id="modalAmount">RM0.00</div>
                <div class="sales-modal-details">
                    <div class="sales-detail-row">
                        <span>Report Type</span>
                        <strong id="modalType">Monthly</strong>
                    </div>

                    <div class="sales-detail-row">
                        <span>Selected Period</span>
                        <strong id="modalSelectedPeriod">January 2027</strong>
                    </div>

                    <div class="sales-detail-row">
                        <span>Sales Status</span>
                        <strong id="modalStatus">Available</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
        /* NOTIFICATION DROPDOWN */

        const notificationButton =
            document.getElementById('notificationButton');

        const notificationDropdown =
            document.getElementById('notificationDropdown');

        const notificationDot =
            document.getElementById('notificationDot');

        const markAllRead =
            document.getElementById('markAllRead');

        notificationButton.addEventListener('click', function(event) {

            event.stopPropagation();

            notificationDropdown.classList.toggle('show');

        });

        /* CLOSE NOTIFICATION WHEN CLICK OUTSIDE */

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

            document.querySelectorAll('.notification-item').forEach(function(item) {

                item.classList.remove('unread');

                item.classList.add('read');

            });

            notificationDot.style.display = 'none';

        });

        /* SEARCH SALES TABLE */

        const searchInput =
            document.querySelector('.topbar-search input');

        searchInput.addEventListener('input', function() {

            const searchValue = this.value.toLowerCase();

            document.querySelectorAll('.records-table tbody tr').forEach(function(row) {

                row.style.display =
                    row.textContent.toLowerCase().includes(searchValue) ?
                    '' :
                    'none';

            });

        });

        /* INTERACTIVE SALES CHART MODAL */
        const salesModal = document.getElementById('salesModal');
        const closeSalesModal = document.getElementById('closeSalesModal');

        const modalTitle = document.getElementById('modalTitle');
        const modalPeriod = document.getElementById('modalPeriod');
        const modalAmount = document.getElementById('modalAmount');
        const modalType = document.getElementById('modalType');
        const modalSelectedPeriod = document.getElementById('modalSelectedPeriod');
        const modalStatus = document.getElementById('modalStatus');

        /* OPEN SALES MODAL */
        function openSalesModal(chartBar) {
            const type = chartBar.dataset.type;
            const period = chartBar.dataset.period;
            const amount = parseFloat(chartBar.dataset.amount) || 0;

            modalTitle.textContent = type + ' Sales Details';
            modalPeriod.textContent = period;
            modalAmount.textContent = 'RM ' + amount.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            modalType.textContent = type;
            modalSelectedPeriod.textContent = period;
            modalStatus.textContent = amount > 0 ? 'Sales Recorded' : 'No Sales Recorded';
            
            salesModal.classList.add('show');
        }

        document.querySelectorAll('.month-bar, .year-bar').forEach(function(bar) {
            bar.addEventListener('click', function() {
                openSalesModal(this);
            });

            bar.addEventListener('keydown', function(event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    openSalesModal(this);
                }
            });
        });

        /* CLOSE POPUP USING X BUTTON */
        closeSalesModal.addEventListener('click', function() {
            salesModal.classList.remove('show');
        });

        /* CLOSE POPUP WHEN CLICKING OUTSIDE */
        salesModal.addEventListener('click', function(event) {
            if (event.target === salesModal) {
                salesModal.classList.remove('show');
            }
        });

        /* CLOSE POPUP USING ESC KEY */
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                salesModal.classList.remove('show');
            }
        });

    </script>

</body>

</html>