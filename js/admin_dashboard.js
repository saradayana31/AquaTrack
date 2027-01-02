/* =====================================
   SEARCH SUGGESTIONS
===================================== */

const pageSearch = document.getElementById('pageSearch');
const searchSuggestions = document.getElementById('searchSuggestions');

const menuItems = Array.from(
    document.querySelectorAll('#sidebarMenu a')
);

let selectedSuggestion = -1;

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
        searchSuggestions.innerHTML =
            '<div class="search-no-result">No matching menu found.</div>';

        searchSuggestions.classList.add('show');
        return;
    }

    matches.forEach((item, index) => {

        const suggestion = document.createElement('div');
        suggestion.className = 'search-suggestion';

        const icon = document.createElement('span');
        icon.className = 'suggestion-icon';
        icon.textContent = item.querySelector('.nav-icon').textContent;

        const label = document.createElement('span');
        label.textContent = item.querySelector('span:not(.nav-icon)').textContent;

        suggestion.appendChild(icon);
        suggestion.appendChild(label);

        suggestion.addEventListener('click', () => {
            window.location.href = item.href;
        });

        suggestion.addEventListener('mouseenter', () => {
            setSelectedSuggestion(index);
        });

        searchSuggestions.appendChild(suggestion);

    });

    searchSuggestions.classList.add('show');
}

function setSelectedSuggestion(index) {

    const suggestions = searchSuggestions.querySelectorAll('.search-suggestion');

    suggestions.forEach(item => item.classList.remove('selected'));

    if (index >= 0 && index < suggestions.length) {
        selectedSuggestion = index;
        suggestions[index].classList.add('selected');
    }
}

pageSearch.addEventListener('input', showSearchSuggestions);

pageSearch.addEventListener('focus', showSearchSuggestions);

pageSearch.addEventListener('keydown', function(event) {

    const suggestions = searchSuggestions.querySelectorAll('.search-suggestion');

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

/* LOAD SAVED READ NOTIFICATIONS */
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

/* CHECK WHETHER NOTIFICATION IS READ */
function isNotificationRead(id) {
    return readNotifications.includes(id);
}

/* SAVE NOTIFICATION STATUS */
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

/* UPDATE UNREAD COUNT */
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

    /* UPDATE NOTIFICATION NUMBER */
    if (notificationCountLabel) {

        notificationCountLabel.textContent =
            'Notifications (' + unreadCount + ')';

    }

    /* UPDATE BLUE NOTIFICATION DOT */
    if (notificationDot) {

        notificationDot.style.display =
            unreadCount > 0 ? 'block' : 'none';

    }

    /* UPDATE MARK ALL BUTTON */
    if (markAllRead) {

        markAllRead.textContent =
            unreadCount > 0
                ? 'Mark all as read'
                : 'All caught up';

    }

}

/* OPEN NOTIFICATION DROPDOWN */
notificationButton.addEventListener('click', function(event) {

    event.stopPropagation();

    notificationDropdown.classList.toggle('show');

});

/* CLOSE WHEN CLICKING OUTSIDE */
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

        /*
         * The original link still works.
         * Customer order notifications open Manage Orders.
         */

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