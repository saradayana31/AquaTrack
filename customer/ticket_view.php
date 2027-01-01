<?php
session_start();
require_once '../db_connect.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: ../login.php');
    exit;
}

$customerId = (int) $_SESSION['user_id'];
$ticketId   = (int) ($_GET['id'] ?? 0);

$stmt = $conn->prepare('SELECT * FROM support_tickets WHERE id = ? AND customer_id = ?');
$stmt->bind_param('ii', $ticketId, $customerId);
$stmt->execute();
$ticket = $stmt->get_result()->fetch_assoc();

if (!$ticket) {
    $_SESSION['flash_error'] = 'Ticket not found.';
    header('Location: support.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$mStmt = $conn->prepare(
    'SELECT sender_role, message, created_at FROM ticket_messages WHERE ticket_id = ? ORDER BY created_at ASC'
);
$mStmt->bind_param('i', $ticketId);
$mStmt->execute();
$messages = $mStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($ticket['ticket_code']) ?> | AquaTrack</title>
    <link rel="stylesheet" href="../assets/aquatrack-portal.css">
</head>

<body>
    <div class="aq-shell">
        <?php include '../includes/customer_sidebar.php'; ?>

        <main class="aq-main">
            <p class="aq-eyebrow"><a href="support.php" style="color:var(--aq-blue); text-decoration:none;">&larr; Back to Support</a></p>
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
                <div>
                    <h1 class="aq-page-title" style="margin-bottom:4px;"><?= htmlspecialchars($ticket['subject']) ?></h1>
                    <p class="aq-page-sub" style="margin:0;"><?= htmlspecialchars($ticket['ticket_code']) ?> &bull; <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $ticket['category']))) ?></p>
                </div>
                <span class="aq-badge badge-<?= htmlspecialchars($ticket['status']) ?>"><?= htmlspecialchars(str_replace('_', ' ', $ticket['status'])) ?></span>
            </div>

            <?php if ($flashSuccess): ?><div class="aq-alert success"><?= htmlspecialchars($flashSuccess) ?></div><?php endif; ?>
            <?php if ($flashError): ?><div class="aq-alert error"><?= htmlspecialchars($flashError) ?></div><?php endif; ?>

            <div class="aq-card">
                <?php foreach ($messages as $m): ?>
                    <div class="aq-msg <?= htmlspecialchars($m['sender_role']) ?>">
                        <div class="aq-msg-meta">
                            <?= $m['sender_role'] === 'customer' ? 'You' : 'AquaTrack Support' ?> &bull; <?= htmlspecialchars(date('d M Y, H:i', strtotime($m['created_at']))) ?>
                        </div>
                        <div><?= nl2br(htmlspecialchars($m['message'])) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="aq-card">
                <h2 class="aq-card-title">Reply to this ticket</h2>
                <form action="../actions/ticket_reply.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                    <div class="aq-field">
                        <textarea name="message" required placeholder="Type your reply..."></textarea>
                    </div>
                    <button type="submit" class="aq-btn">Send Reply</button>
                </form>
            </div>
        </main>
    </div>
</body>

</html>