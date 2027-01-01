<?php
session_start();
require_once '../db_connect.php';

// Customer login verification
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
  header('Location: ../login.php');
  exit;
}

$userId = (int) $_SESSION['user_id'];
$customerName = $_SESSION['user_name'] ?? 'Customer';
$initials = strtoupper(substr($customerName, 0, 2));

// CSRF token
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Retrieve customer information
$stmt = $conn->prepare(
  'SELECT CustomerID, Fullname, Email, PhoneNo, DeliveryAddress
     FROM customer
     WHERE CustomerID = ?'
);

$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
  exit('Customer account not found.');
}

// Profile summary initials
$profileInitials = strtoupper(
  implode('', array_map(
    fn($part) => substr($part, 0, 1),
    preg_split('/\s+/', trim($user['Fullname']))
  ))
);

$profileInitials = substr($profileInitials, 0, 2);

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError = $_SESSION['flash_error'] ?? null;

unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>AquaTrack | My Profile</title>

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

    .topbar-title {
      font-size: 12px;
      color: #557184;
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

    .back-link {
      display: inline-block;
      color: #078dcc;
      font-size: 10px;
      font-weight: bold;
      margin-bottom: 22px;
    }

    .eyebrow {
      font-size: 8px;
      font-weight: bold;
      letter-spacing: 1.4px;
      color: #2886aa;
      margin-bottom: 7px;
    }

    .page-heading {
      font-size: 24px;
      font-weight: 500;
      color: #15384f;
      margin-bottom: 8px;
    }

    .page-sub {
      font-size: 11px;
      color: #91a2ac;
      line-height: 1.6;
      margin-bottom: 20px;
    }

    /* PROFILE SUMMARY CARD */
    .profile-summary {
      background: white;
      border: 1px solid #edf2f5;
      border-radius: 12px;
      padding: 25px;
      margin-bottom: 18px;
      display: flex;
      align-items: center;
      gap: 22px;
      box-shadow: 0 5px 18px rgba(26, 75, 99, .04);
    }

    .profile-summary-avatar {
      width: 75px;
      height: 75px;
      flex-shrink: 0;
      border-radius: 18px;
      background: #dff5fc;
      color: #078bc4;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 23px;
      font-weight: bold;
    }

    .profile-summary-info {
      flex: 1;
    }

    .profile-summary-label {
      color: #2886aa;
      font-size: 8px;
      font-weight: bold;
      letter-spacing: 1px;
      margin-bottom: 8px;
    }

    .profile-summary h2 {
      font-size: 17px;
      color: #294b60;
      margin-bottom: 6px;
    }

    .profile-summary-email {
      font-size: 10px;
      color: #91a2ac;
      margin-bottom: 10px;
    }

    .profile-summary-badge {
      display: inline-block;
      background: #e5f7ed;
      color: #328458;
      padding: 6px 12px;
      border-radius: 20px;
      font-size: 9px;
      font-weight: bold;
    }

    /* ALERTS */
    .alert {
      padding: 12px 15px;
      border-radius: 7px;
      margin-bottom: 15px;
      font-size: 11px;
    }

    .alert.success {
      background: #e7f7ee;
      color: #287b4d;
    }

    .alert.error {
      background: #fdecec;
      color: #b33b3b;
    }

    /* CARDS */
    .card {
      background: white;
      border: 1px solid #edf2f5;
      border-radius: 12px;
      padding: 22px;
      margin-bottom: 18px;
      box-shadow: 0 5px 18px rgba(26, 75, 99, .04);
    }

    .card-title {
      font-size: 15px;
      font-weight: 600;
      color: #294b60;
      margin-bottom: 7px;
    }

    .card-sub {
      font-size: 10px;
      color: #91a2ac;
      margin-bottom: 20px;
      line-height: 1.6;
    }

    /* FORM */
    .grid-2 {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 15px;
    }

    .field {
      margin-bottom: 16px;
    }

    .field label {
      display: block;
      font-size: 10px;
      font-weight: bold;
      color: #45677b;
      margin-bottom: 7px;
    }

    .field input,
    .field textarea {
      width: 100%;
      padding: 11px 12px;
      border: 1px solid #dce8ee;
      border-radius: 7px;
      outline: none;
      font-size: 11px;
      color: #35546a;
      background: white;
    }

    .field input:focus,
    .field textarea:focus {
      border-color: #078dcc;
    }

    .field input[readonly] {
      background: #f3f7f9;
      color: #8499a5;
      cursor: not-allowed;
    }

    .field textarea {
      min-height: 90px;
      resize: vertical;
    }

    .btn {
      display: inline-block;
      border: none;
      background: #078dcc;
      color: white;
      border-radius: 7px;
      padding: 11px 17px;
      font-size: 10px;
      font-weight: bold;
      cursor: pointer;
    }

    .btn:hover {
      background: #056e9f;
    }

    /* CHAT BUTTON */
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

      .profile-details {
        display: none;
      }

      .profile-summary {
        align-items: center;
        flex-direction: column;
        text-align: center;
      }

      .grid-2 {
        grid-template-columns: 1fr;
        gap: 0;
      }

      .card {
        padding: 16px;
      }

      .topbar {
        padding: 0 12px;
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

        <a href="profile.php" class="active">
          <span class="nav-icon">♙</span>
          My Profile
        </a>

      </nav>

      <div class="sidebar-bottom">

        <div class="support-card">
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

        <div class="topbar-title">
          Customer Portal / My Profile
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

            <button type="button"
              class="avatar"
              id="profileAvatar">

              <?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?>

            </button>

            <div class="profile-details">
              <strong>
                <?= htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8') ?>
              </strong>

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

        <a href="customer-dashboard.php" class="back-link">
          ← Back to Dashboard
        </a>

        <p class="eyebrow">ACCOUNT SETTINGS</p>

        <h1 class="page-heading">My Profile</h1>

        <p class="page-sub">
          Keep your personal and delivery details up to date.
        </p>

        <!-- PROFILE SUMMARY -->
        <div class="profile-summary">

          <div class="profile-summary-avatar">
            <?= htmlspecialchars($profileInitials, ENT_QUOTES, 'UTF-8') ?>
          </div>

          <div class="profile-summary-info">

            <p class="profile-summary-label">
              CUSTOMER PROFILE
            </p>

            <h2>
              <?= htmlspecialchars($user['Fullname'], ENT_QUOTES, 'UTF-8') ?>
            </h2>

            <p class="profile-summary-email">
              <?= htmlspecialchars($user['Email'], ENT_QUOTES, 'UTF-8') ?>
            </p>

            <span class="profile-summary-badge">
              ● Customer Account
            </span>

          </div>

        </div>

        <!-- FLASH MESSAGES -->
        <?php if ($flashSuccess): ?>
          <div class="alert success">
            <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <?php if ($flashError): ?>
          <div class="alert error">
            <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <!-- PERSONAL & DELIVERY DETAILS -->
        <div class="card">

          <h2 class="card-title">
            Personal &amp; Delivery Details
          </h2>

          <p class="card-sub">
            These details will be used to pre-fill your water carton orders.
          </p>

          <form action="../actions/profile_update.php" method="POST">

            <input type="hidden"
              name="csrf_token"
              value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

            <input type="hidden" name="action" value="details">

            <div class="grid-2">

              <div class="field">

                <label for="fullname">Full Name *</label>

                <input type="text"
                  id="fullname"
                  name="fullname"
                  required
                  value="<?= htmlspecialchars($user['Fullname'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                  placeholder="e.g. Amir Mohamad">

              </div>

              <div class="field">

                <label for="email">Email Address</label>

                <input type="email"
                  id="email"
                  value="<?= htmlspecialchars($user['Email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                  readonly>

              </div>

              <div class="field">

                <label for="phone_no">Phone Number</label>

                <input type="text"
                  id="phone_no"
                  name="phone_no"
                  value="<?= htmlspecialchars($user['PhoneNo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                  placeholder="+60 12-345 6789">

              </div>

            </div>

            <div class="field">

              <label for="delivery_address">
                Default Delivery Address
              </label>

              <textarea id="delivery_address"
                name="delivery_address"
                placeholder="Street address, city/area, postcode"><?= htmlspecialchars($user['DeliveryAddress'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>

            </div>

            <button type="submit" class="btn">
              Save Profile Changes
            </button>

          </form>

        </div>

        <!-- SECURITY & PASSWORD -->
        <div class="card">

          <h2 class="card-title">
            Security &amp; Password
          </h2>

          <p class="card-sub">
            Use at least 8 characters for a strong account password.
          </p>

          <form action="../actions/profile_update.php" method="POST">

            <input type="hidden"
              name="csrf_token"
              value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

            <input type="hidden" name="action" value="password">

            <div class="field">

              <label for="current_password">
                Current Password *
              </label>

              <input type="password"
                id="current_password"
                name="current_password"
                required
                placeholder="Enter current password">

            </div>

            <div class="grid-2">

              <div class="field">

                <label for="new_password">
                  New Password *
                </label>

                <input type="password"
                  id="new_password"
                  name="new_password"
                  required
                  minlength="8"
                  placeholder="At least 8 characters">

              </div>

              <div class="field">

                <label for="confirm_password">
                  Confirm New Password *
                </label>

                <input type="password"
                  id="confirm_password"
                  name="confirm_password"
                  required
                  minlength="8"
                  placeholder="Re-enter new password">

              </div>

            </div>

            <button type="submit" class="btn">
              Update Password
            </button>

          </form>

        </div>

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