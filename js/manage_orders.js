/* =====================================
   MANAGE ORDER MODAL
===================================== */
function openManageModal(orderID, currentStatus) {

    document.getElementById('manageOrderID').value = orderID;

    document.getElementById('displayOrderID').value =
        'Order #' + orderID;

    const statusSelect =
        document.getElementById('manageOrderStatus');

    const normalizedStatus =
        String(currentStatus).toLowerCase().trim();

    if (
        normalizedStatus === 'out for delivery' ||
        normalizedStatus === 'transit' ||
        normalizedStatus === 'shipped'
    ) {
        statusSelect.value = 'In Transit';
    } else {
        statusSelect.value = currentStatus;
    }

    document
        .getElementById('manageOrderModal')
        .classList.add('show');
}

function closeManageModal() {
    document
        .getElementById('manageOrderModal')
        .classList.remove('show');
}

/* =====================================
   SEARCH AND FILTER ORDERS
===================================== */
function filterOrders() {

    const searchValue = document
        .getElementById('orderSearch')
        .value.toLowerCase()
        .trim();

    const statusValue = document
        .getElementById('statusFilter')
        .value.toLowerCase();

    const rows = document.querySelectorAll(
        '#ordersTable tbody tr'
    );

    rows.forEach(function(row) {

        const rowText = row.textContent.toLowerCase();
        const statusCell = row.cells[7];

        const rowStatus = statusCell
            ? statusCell.textContent.toLowerCase().trim()
            : '';

        let matchesStatus = statusValue === 'all';

        if (statusValue === 'in transit') {
            matchesStatus =
                rowStatus === 'in transit' ||
                rowStatus === 'transit' ||
                rowStatus === 'out for delivery' ||
                rowStatus === 'shipped';
        } else if (statusValue !== 'all') {
            matchesStatus = rowStatus === statusValue;
        }

        const matchesSearch = rowText.includes(searchValue);

        row.style.display =
            matchesSearch && matchesStatus ? '' : 'none';
    });
}

/* =====================================
   TOPBAR PAGE SEARCH
===================================== */
const pageSearch = document.getElementById('pageSearch');
const searchSuggestions = document.getElementById('searchSuggestions');

const pageLinks = Array.from(
    searchSuggestions.querySelectorAll('a')
);

let selectedSuggestion = -1;

function showPageSuggestions() {

    const value = pageSearch.value.toLowerCase().trim();

    let visibleCount = 0;

    pageLinks.forEach(function(link) {

        const matches = link.textContent.toLowerCase().includes(value);

        link.style.display = matches ? 'block' : 'none';

        if (matches) {
            visibleCount++;
        }

        link.classList.remove('selected');
    });

    selectedSuggestion = -1;

    if (visibleCount > 0) {
        searchSuggestions.classList.add('show');
    } else {
        searchSuggestions.classList.remove('show');
    }
}

pageSearch.addEventListener('input', showPageSuggestions);

pageSearch.addEventListener('focus', showPageSuggestions);

pageSearch.addEventListener('keydown', function(event) {

    const visibleLinks = pageLinks.filter(function(link) {
        return link.style.display !== 'none';
    });

    if (event.key === 'ArrowDown') {
        event.preventDefault();

        if (visibleLinks.length === 0) return;

        selectedSuggestion =
            (selectedSuggestion + 1) % visibleLinks.length;

        updateSelectedSuggestion(visibleLinks);
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();

        if (visibleLinks.length === 0) return;

        selectedSuggestion =
            selectedSuggestion <= 0
                ? visibleLinks.length - 1
                : selectedSuggestion - 1;

        updateSelectedSuggestion(visibleLinks);
    }

    if (event.key === 'Enter') {
        event.preventDefault();

        if (
            selectedSuggestion >= 0 &&
            visibleLinks[selectedSuggestion]
        ) {
            window.location.href =
                visibleLinks[selectedSuggestion].href;
        } else if (visibleLinks.length === 1) {
            window.location.href = visibleLinks[0].href;
        }
    }

    if (event.key === 'Escape') {
        searchSuggestions.classList.remove('show');
        pageSearch.blur();
    }
});

function updateSelectedSuggestion(visibleLinks) {

    pageLinks.forEach(function(link) {
        link.classList.remove('selected');
    });

    const selected = visibleLinks[selectedSuggestion];

    if (selected) {
        selected.classList.add('selected');
        selected.scrollIntoView({ block: 'nearest' });
    }
}

/* =====================================
   NOTIFICATION SYSTEM
===================================== */
const notificationButton =
    document.getElementById('notificationButton');

const notificationDropdown =
    document.getElementById('notificationDropdown');

const notificationDot =
    document.getElementById('notificationDot');

const notificationList =
    document.getElementById('notificationList');

const notificationCountLabel =
    document.getElementById('notificationCountLabel');

const markAllReadButton =
    document.getElementById('markAllRead');

const notificationStorageKey =
    document.body.dataset.notificationKey;

let readNotifications = [];

try {
    readNotifications = JSON.parse(
        localStorage.getItem(notificationStorageKey) || '[]'
    );

    if (!Array.isArray(readNotifications)) {
        readNotifications = [];
    }
} catch (error) {
    readNotifications = [];
}

function updateNotifications() {

    const notificationItems = Array.from(
        notificationList.querySelectorAll('.notification-item')
    );

    let unreadCount = 0;

    notificationItems.forEach(function(item) {

        const notificationID =
            item.dataset.notificationId;

        const isRead =
            readNotifications.includes(notificationID);

        if (isRead) {
            item.classList.remove('unread');
            item.classList.add('is-read');
        } else {
            item.classList.remove('is-read');
            item.classList.add('unread');
            unreadCount++;
        }

    }); // Tutup forEach

    notificationCountLabel.textContent =
        'Notifications (' + unreadCount + ')';

    if (notificationDot) {
        if (unreadCount > 0) {
            notificationDot.classList.add('show');
        } else {
            notificationDot.classList.remove('show');
        }
    }

    if (markAllReadButton) {
        markAllReadButton.style.display =
            unreadCount > 0 ? 'inline' : 'none';
    }

    localStorage.setItem(
        notificationStorageKey,
        JSON.stringify(readNotifications)
    );
}

/* Open and close notification dropdown */
notificationButton.addEventListener('click', function(event) {

    event.stopPropagation();

    notificationDropdown.classList.toggle('show');
});

/* Mark one notification as read */
notificationList.addEventListener('click', function(event) {

    const item = event.target.closest('.notification-item');

    if (!item) return;

    const notificationID = item.dataset.notificationId;

    if (!readNotifications.includes(notificationID)) {
        readNotifications.push(notificationID);
    }

    localStorage.setItem(
        notificationStorageKey,
        JSON.stringify(readNotifications)
    );

    updateNotifications();
});

/* Mark all notifications as read */
markAllReadButton.addEventListener('click', function() {

    const notificationItems = notificationList.querySelectorAll(
        '.notification-item'
    );

    notificationItems.forEach(function(item)  {

        const notificationID =
            item.dataset.notificationId;

        if (!readNotifications.includes(notificationID)) {
            readNotifications.push(notificationID);
        }
    });

    updateNotifications();
});

/* Close dropdown when clicking outside */
document.addEventListener('click', function(event) {

    if (!event.target.closest('.notification-wrapper')) {
        notificationDropdown.classList.remove('show');
    }

    if (!event.target.closest('.topbar-search')) {
        searchSuggestions.classList.remove('show');
    }
});

/* Initial notification state */
updateNotifications();

/* =====================================
   CLOSE MODAL WHEN CLICKING OUTSIDE
===================================== */
window.addEventListener('click', function(event) {

    const modal = document.getElementById('manageOrderModal');

    if (event.target === modal) {
        closeManageModal();
    }
});