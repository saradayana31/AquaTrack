/* =====================================
   MANAGE DELIVERY MODAL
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
        .getElementById('manageDeliveryModal')
        .classList.add('show');
}

function closeManageModal() {
    document
        .getElementById('manageDeliveryModal')
        .classList.remove('show');
}

/* CLOSE MODAL WHEN CLICKING OUTSIDE */
window.addEventListener('click', function(event) {

    const modal =
        document.getElementById('manageDeliveryModal');

    if (event.target === modal) {
        closeManageModal();
    }

});

/* =====================================
   DELIVERY SEARCH AND FILTER
===================================== */
function filterDeliveries() {

    const searchValue = document
        .getElementById('deliverySearch')
        .value.toLowerCase().trim();

    const statusValue = document
        .getElementById('statusFilter')
        .value.toLowerCase();

    const rows = document.querySelectorAll(
        '#deliveryTable tbody tr'
    );

    let visibleCount = 0;

    rows.forEach(function(row) {

        const rowText = row.textContent.toLowerCase();
        const statusCell = row.cells[8];

        const rowStatus = statusCell
            ? statusCell.textContent.toLowerCase().trim()
            : '';

        const matchesSearch =
            rowText.includes(searchValue);

        const matchesStatus =
            statusValue === 'all' ||
            rowStatus === statusValue ||
            (
                statusValue === 'in transit' &&
                (
                    rowStatus === 'transit' ||
                    rowStatus === 'out for delivery' ||
                    rowStatus === 'shipped'
                )
            );

        const showRow = matchesSearch && matchesStatus;

        row.style.display = showRow ? '' : 'none';

        if (showRow && statusCell) {
            visibleCount++;
        }

    });

    const noResult = document.getElementById('deliveryNoResult');

    if (noResult) {
        noResult.style.display =
            visibleCount === 0 ? 'block' : 'none';
    }
}

document
    .getElementById('deliverySearch')
    .addEventListener('input', filterDeliveries);

document
    .getElementById('statusFilter')
    .addEventListener('change', filterDeliveries);

/* =====================================
   PAGE SEARCH SUGGESTIONS
   SAME AS MANAGE STOCK
===================================== */
const pageSearch = document.getElementById('pageSearch');

const searchSuggestions =
    document.getElementById('searchSuggestions');

const menuItems = Array.from(
    document.querySelectorAll('#sidebarMenu a')
);

let selectedSuggestion = -1;

function setSelectedSuggestion(index) {

    const suggestions =
        searchSuggestions.querySelectorAll('.search-suggestion');

    suggestions.forEach(item =>
        item.classList.remove('selected')
    );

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

        if (
            selectedSuggestion >= 0 &&
            suggestions[selectedSuggestion]
        ) {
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
   SAME AS MANAGE STOCK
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

const notificationList =
    document.getElementById('notificationList');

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

        console.error(
            'Unable to save notification status:',
            error
        );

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
            unreadCount > 0
                ? 'Mark all as read'
                : 'All caught up';

    }

    let emptyMessage =
        notificationList.querySelector('.notification-empty');

    if (unreadCount === 0) {

        if (!emptyMessage) {

            emptyMessage = document.createElement('div');

            emptyMessage.className = 'notification-empty';

            emptyMessage.innerHTML = `
                <strong>You're all caught up!</strong>
                <p>There are no new order updates.</p>
            `;

            notificationList.appendChild(emptyMessage);

        }

    } else {

        if (emptyMessage) {
            emptyMessage.remove();
        }

    }

}

/* OPEN NOTIFICATION DROPDOWN */
notificationButton.addEventListener('click', function(event) {

    event.stopPropagation();

    notificationDropdown.classList.toggle('show');

});

/* CLOSE NOTIFICATION WHEN CLICKING OUTSIDE */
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

/* MARK ALL NOTIFICATIONS AS READ */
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

/* INITIALISE NOTIFICATIONS */
updateNotificationStatus();