<?php
session_start();
require_once '../db_connect.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: ../login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$stmt = $conn->prepare(
    'SELECT CustomerID, Fullname, Email, PhoneNo, DeliveryAddress FROM customer WHERE CustomerID = ?'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Profile | AquaTrack</title>
  <link rel="stylesheet" href="../assets/aquatrack-portal.css">
</head>
<body>
<div class="aq-shell">
  <?php include '../includes/customer_sidebar.php'; ?>

  <main class="aq-main">
    <main class="aq-main">
    <p style="margin:0 0 10px;">
      <a href="customer-dashboard.php" style="color:var(--aq-blue); text-decoration:none; font-size:13px; font-weight:600;">&larr; Back to Dashboard</a>
    </p>
    
    <p class="aq-eyebrow">Customer Account</p>
    <h1 class="aq-page-title">My profile</h1>
    <p class="aq-page-sub">Manage your contact details, default delivery address, and password.</p>

    <?php if ($flashSuccess): ?>
      <div class="aq-alert success"><?= htmlspecialchars($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if ($flashError): ?>
      <div class="aq-alert error"><?= htmlspecialchars($flashError) ?></div>
    <?php endif; ?>

    <!-- Account & Delivery Details -->
    <div class="aq-card">
      <h2 class="aq-card-title">Personal &amp; delivery details</h2>
      <p class="aq-card-sub">These details will be used to pre-fill your water carton orders.</p>

      <form action="../actions/profile_update.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <input type="hidden" name="action" value="details">

        <div class="aq-grid-2">
          <div class="aq-field">
            <label for="fullname">Full name *</label>
            <input type="text" id="fullname" name="fullname" required
                   value="<?= htmlspecialchars($user['Fullname'] ?? '') ?>" placeholder="e.g. Amir Mohamad">
          </div>
          <div class="aq-field">
            <label for="email">Email address</label>
            <input type="email" id="email" value="<?= htmlspecialchars($user['Email'] ?? '') ?>" readonly>
          </div>
          <div class="aq-field">
            <label for="phone_no">Phone number</label>
            <input type="text" id="phone_no" name="phone_no"
                   value="<?= htmlspecialchars($user['PhoneNo'] ?? '') ?>" placeholder="+60 12-345 6789">
          </div>
        </div>

        <div class="aq-field">
          <label for="delivery_address">Default delivery address</label>
          <textarea id="delivery_address" name="delivery_address" placeholder="Street address, city/area, postcode"><?= htmlspecialchars($user['DeliveryAddress'] ?? '') ?></textarea>
        </div>

        <button type="submit" class="aq-btn">Save Profile Changes</button>
      </form>
    </div>

    <!-- Security / Password -->
    <div class="aq-card">
      <h2 class="aq-card-title">Security &amp; password</h2>
      <p class="aq-card-sub">Use at least 8 characters for a strong account password.</p>

      <form action="../actions/profile_update.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <input type="hidden" name="action" value="password">

        <div class="aq-field">
          <label for="current_password">Current password *</label>
          <input type="password" id="current_password" name="current_password" required placeholder="Enter current password">
        </div>
        <div class="aq-grid-2">
          <div class="aq-field">
            <label for="new_password">New password *</label>
            <input type="password" id="new_password" name="new_password" required minlength="8" placeholder="At least 8 characters">
          </div>
          <div class="aq-field">
            <label for="confirm_password">Confirm new password *</label>
            <input type="password" id="confirm_password" name="confirm_password" required minlength="8" placeholder="Re-enter new password">
          </div>
        </div>

        <button type="submit" class="aq-btn">Update Password</button>
      </form>
    </div>
  </main>
</div>
</body>
</html>
