<?php
session_start();
require_once '../db_connect.php';

// Customer login verification
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
  header('Location: ../login.php');
  exit;
}

$customerId = (int) $_SESSION['user_id'];
$customerName = $_SESSION['user_name'] ?? 'Customer';
$initials = strtoupper(substr($customerName, 0, 2));

// CSRF token
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Retrieve customer support tickets
$stmt = $conn->prepare(
  'SELECT id, ticket_code, subject, category, priority, status, updated_at
     FROM support_tickets
     WHERE customer_id = ?
     ORDER BY updated_at DESC'
);

$stmt->bind_param('i', $customerId);
$stmt->execute();
$tickets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError = $_SESSION['flash_error'] ?? null;

unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>AquaTrack | Customer Support</title>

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
      margin-bottom: 18px;
    }

    .back-link {
      display: inline-block;
      color: #078dcc;
      font-size: 10px;
      font-weight: bold;
      margin-bottom: 22px;
    }

    /* RESPONSE HOURS */
    .callout {
      background: #e5f6fb;
      border-left: 4px solid #078dcc;
      border-radius: 8px;
      padding: 15px;
      margin-bottom: 18px;
      color: #42677b;
      font-size: 10px;
      line-height: 1.7;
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
    }

    /* FORM */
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
    .field select,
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
    .field select:focus,
    .field textarea:focus {
      border-color: #078dcc;
    }

    .field textarea {
      min-height: 110px;
      resize: vertical;
    }

    .grid-2 {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 15px;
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

    .btn-outline {
      background: #e8f6fb;
      color: #078dcc;
      padding: 7px 12px;
      font-size: 9px;
    }

    .btn-outline:hover {
      background: #d5eff8;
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

    /* TICKET TABLE */
    .table-wrapper {
      overflow-x: auto;
    }

    .ticket-table {
      width: 100%;
      border-collapse: collapse;
      min-width: 650px;
    }

    .ticket-table th {
      background: #f4f9fb;
      color: #648092;
      font-size: 9px;
      text-align: left;
      padding: 13px 10px;
      border-bottom: 1px solid #e7eef2;
    }

    .ticket-table td {
      padding: 14px 10px;
      font-size: 10px;
      color: #45677b;
      border-bottom: 1px solid #edf2f5;
    }

    .ticket-table tr:last-child td {
      border-bottom: none;
    }

    .ticket-code {
      font-weight: bold;
      color: #078dcc;
    }

    .status-badge {
      display: inline-block;
      padding: 5px 9px;
      border-radius: 20px;
      font-size: 8px;
      font-weight: bold;
      text-transform: capitalize;
    }

    .badge-open {
      background: #e4f3ff;
      color: #2678ae;
    }

    .badge-in_progress {
      background: #fff3d9;
      color: #a87516;
    }

    .badge-resolved {
      background: #e5f7ed;
      color: #328458;
    }

    .badge-closed {
      background: #edf0f2;
      color: #697984;
    }

    .empty-message {
      font-size: 11px;
      color: #91a2ac;
      padding: 12px 0;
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

      .grid-2 {
        grid-template-columns: 1fr;
        gap: 0;
      }

      .card {
        padding: 16px;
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

        <a href="support.php" class="active">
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
          Customer Portal / Support
        </div>

        <div class="user-info">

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

        <p class="eyebrow">HELP &amp; ASSISTANCE</p>

        <h1 class="page-heading">Customer Support</h1>

        <p class="page-sub">
          Submit a request or track replies from the AquaTrack operations team.
        </p>

        <div class="callout">
          <strong>Response Hours:</strong>
          Our support team replies Monday–Saturday, 9:00 AM – 6:00 PM (MYT).
          Include your order code if applicable.
        </div>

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

        <!-- NEW SUPPORT TICKET -->
        <div class="card">

          <h2 class="card-title">Submit a new ticket</h2>

          <p class="card-sub">
            Tell us what happened and our team will get back to you shortly.
          </p>

          <form action="../actions/ticket_create.php" method="POST">

            <input type="hidden"
              name="csrf_token"
              value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

            <div class="field">
              <label for="subject">Subject *</label>

              <input type="text"
                id="subject"
                name="subject"
                required
                maxlength="150"
                placeholder="e.g. Delayed carton delivery">
            </div>

            <div class="grid-2">

              <div class="field">
                <label for="category">Category</label>

                <select id="category" name="category">
                  <option value="delivery">Delivery &amp; Tracking</option>
                  <option value="billing">Billing &amp; Payment</option>
                  <option value="water_quality">Water Quality / Damaged Carton</option>
                  <option value="account">Account Issue</option>
                  <option value="other">Other</option>
                </select>
              </div>

              <div class="field">
                <label for="priority">Priority</label>

                <select id="priority" name="priority">
                  <option value="low">Low</option>
                  <option value="medium" selected>Medium</option>
                  <option value="high">High</option>
                </select>
              </div>

            </div>

            <div class="field">
              <label for="message">Message *</label>

              <textarea id="message"
                name="message"
                required
                placeholder="Describe your issue clearly..."></textarea>
            </div>

            <button type="submit" class="btn">
              Submit Support Ticket
            </button>

          </form>

        </div>

        <!-- TICKET HISTORY -->
        <div class="card">

          <h2 class="card-title">Your tickets</h2>

          <p class="card-sub">
            Click any ticket to view the conversation or send a follow-up reply.
          </p>

          <?php if (empty($tickets)): ?>

            <p class="empty-message">
              No support tickets yet.
            </p>

          <?php else: ?>

            <div class="table-wrapper">

              <table class="ticket-table">

                <thead>
                  <tr>
                    <th>Ticket ID</th>
                    <th>Subject</th>
                    <th>Category</th>
                    <th>Status</th>
                    <th>Last Updated</th>
                    <th></th>
                  </tr>
                </thead>

                <tbody>

                  <?php foreach ($tickets as $t): ?>

                    <tr>

                      <td>
                        <span class="ticket-code">
                          <?= htmlspecialchars($t['ticket_code'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                      </td>

                      <td>
                        <?= htmlspecialchars($t['subject'], ENT_QUOTES, 'UTF-8') ?>
                      </td>

                      <td style="text-transform:capitalize;">
                        <?= htmlspecialchars(str_replace('_', ' ', $t['category']), ENT_QUOTES, 'UTF-8') ?>
                      </td>

                      <td>
                        <span class="status-badge badge-<?= htmlspecialchars($t['status'], ENT_QUOTES, 'UTF-8') ?>">
                          <?= htmlspecialchars(str_replace('_', ' ', $t['status']), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                      </td>

                      <td>
                        <?= htmlspecialchars(date('d M Y, H:i', strtotime($t['updated_at'])), ENT_QUOTES, 'UTF-8') ?>
                      </td>

                      <td>
                        <a class="btn btn-outline"
                          href="ticket_view.php?id=<?= (int)$t['id'] ?>">
                          View
                        </a>
                      </td>

                    </tr>

                  <?php endforeach; ?>

                </tbody>

              </table>

            </div>

          <?php endif; ?>

        </div>

      </div>

    </main>

  </div>

  <script>
    document.addEventListener("DOMContentLoaded", function() {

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

    });
  </script>

</body>

</html>