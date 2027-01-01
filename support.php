<?php
session_start();
require_once '../db_connect.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: ../login.php');
    exit;
}

$customerId = (int) $_SESSION['user_id'];
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$stmt = $conn->prepare(
    'SELECT id, ticket_code, subject, category, priority, status, updated_at
     FROM support_tickets WHERE customer_id = ? ORDER BY updated_at DESC'
);
$stmt->bind_param('i', $customerId);
$stmt->execute();
$tickets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customer Support | AquaTrack</title>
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
    <p class="aq-eyebrow">Help &amp; Assistance</p>
    <h1 class="aq-page-title">Customer support</h1>
    
    <p class="aq-page-sub">Submit a request or track replies from the AquaTrack operations team.</p>

    <div class="aq-callout">
      <div><strong>Response Hours:</strong> Our support team replies Monday–Saturday, 9:00 AM – 6:00 PM (MYT). Include your order code if applicable.</div>
    </div>

    <?php if ($flashSuccess): ?>
      <div class="aq-alert success"><?= htmlspecialchars($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if ($flashError): ?>
      <div class="aq-alert error"><?= htmlspecialchars($flashError) ?></div>
    <?php endif; ?>

    <!-- New Support Ticket -->
    <div class="aq-card">
      <h2 class="aq-card-title">Submit a new ticket</h2>
      <p class="aq-card-sub">Tell us what happened and our team will get back to you shortly.</p>

      <form action="../actions/ticket_create.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

        <div class="aq-field">
          <label for="subject">Subject *</label>
          <input type="text" id="subject" name="subject" required placeholder="e.g. Delayed carton delivery">
        </div>

        <div class="aq-grid-2">
          <div class="aq-field">
            <label for="category">Category</label>
            <select id="category" name="category">
              <option value="delivery">Delivery &amp; Tracking</option>
              <option value="billing">Billing &amp; Payment</option>
              <option value="water_quality">Water Quality / Damaged Carton</option>
              <option value="account">Account Issue</option>
              <option value="other">Other</option>
            </select>
          </div>
          <div class="aq-field">
            <label for="priority">Priority</label>
            <select id="priority" name="priority">
              <option value="low">Low</option>
              <option value="medium" selected>Medium</option>
              <option value="high">High</option>
            </select>
          </div>
        </div>

        <div class="aq-field">
          <label for="message">Message *</label>
          <textarea id="message" name="message" required placeholder="Describe your issue clearly..."></textarea>
        </div>

        <button type="submit" class="aq-btn">Submit Support Ticket</button>
      </form>
    </div>

    <!-- Ticket History -->
    <div class="aq-card">
      <h2 class="aq-card-title">Your tickets</h2>
      <p class="aq-card-sub">Click any ticket to view the conversation or send a follow-up reply.</p>

      <?php if (empty($tickets)): ?>
        <p style="font-size:14px; color:var(--aq-muted); margin:0;">No support tickets yet.</p>
      <?php else: ?>
        <div style="overflow-x:auto;">
          <table class="aq-table">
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
                  <td><strong><?= htmlspecialchars($t['ticket_code']) ?></strong></td>
                  <td><?= htmlspecialchars($t['subject']) ?></td>
                  <td style="text-transform:capitalize;"><?= htmlspecialchars(str_replace('_', ' ', $t['category'])) ?></td>
                  <td><span class="aq-badge badge-<?= htmlspecialchars($t['status']) ?>"><?= htmlspecialchars(str_replace('_', ' ', $t['status'])) ?></span></td>
                  <td style="color:var(--aq-muted);"><?= htmlspecialchars(date('d M Y, H:i', strtotime($t['updated_at']))) ?></td>
                  <td><a class="aq-btn aq-btn-outline" style="padding:6px 12px; font-size:13px;" href="ticket_view.php?id=<?= (int) $t['id'] ?>">View</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>
</body>
</html>
