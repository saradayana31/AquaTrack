<?php $current = basename($_SERVER['PHP_SELF']); ?>
<aside class="aq-sidebar">
    <div class="aq-brand">
        <div class="aq-logo-box">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2">
                <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z" />
            </svg>
        </div>
        <div>
            <div class="aq-brand-title"><span>AQUA</span>TRACK</div>
            <div class="aq-brand-sub">SUPPLY &amp; DELIVERY</div>
        </div>
    </div>

    <nav class="aq-nav">
        <a href="catalog.php" class="<?= $current === 'catalog.php' ? 'active' : '' ?>">Product Catalog</a>
        <a href="place_order.php" class="<?= $current === 'place_order.php' ? 'active' : '' ?>">Place Order</a>
        <a href="track_order.php" class="<?= $current === 'track_order.php' ? 'active' : '' ?>">Track Order</a>
        <a href="support.php" class="<?= in_array($current, ['support.php', 'ticket_view.php']) ? 'active' : '' ?>">Customer Support</a>
        <a href="profile.php" class="<?= $current === 'profile.php' ? 'active' : '' ?>">My Profile</a>
        <a href="../logout.php" style="margin-top:auto; color:#fca5a5;">Sign Out</a>
    </nav>

    <div class="aq-sidebar-foot">&copy; <?= date('Y') ?> AquaTrack Malaysia</div>
</aside>