/* PAGE SEARCH */
const pageSearch = document.getElementById('pageSearch');
const searchSuggestions = document.getElementById('searchSuggestions');
const sidebarLinks = [...document.querySelectorAll('#sidebarMenu a')];

let selectedSuggestion = -1;

pageSearch.addEventListener('input', function () {
    const value = this.value.toLowerCase().trim();

    searchSuggestions.innerHTML = '';
    selectedSuggestion = -1;

    if (!value) {
        searchSuggestions.classList.remove('show');
        return;
    }

    const matches = sidebarLinks.filter(link =>
        link.textContent.toLowerCase().includes(value)
    );

    if (matches.length === 0) {
        searchSuggestions.innerHTML =
            '<div style="padding:12px;font-size:10px;color:#8299a7;">No matching page found.</div>';
    } else {
        matches.forEach(link => {
            const suggestion = document.createElement('a');
            suggestion.href = link.href;
            suggestion.textContent = link.textContent.trim();
            searchSuggestions.appendChild(suggestion);
        });
    }

    searchSuggestions.classList.add('show');
});

pageSearch.addEventListener('keydown', function (event) {
    const suggestions = [...searchSuggestions.querySelectorAll('a')];

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        selectedSuggestion = Math.min(
            selectedSuggestion + 1,
            suggestions.length - 1
        );
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        selectedSuggestion = Math.max(selectedSuggestion - 1, 0);
    } else if (event.key === 'Enter') {
        event.preventDefault();

        if (suggestions.length > 0) {
            const index = selectedSuggestion >= 0
                ? selectedSuggestion
                : 0;

            suggestions[index].click();
        }
    } else if (event.key === 'Escape') {
        searchSuggestions.classList.remove('show');
        return;
    }

    suggestions.forEach((item, index) => {
        item.classList.toggle(
            'selected',
            index === selectedSuggestion
        );
    });
});

document.addEventListener('click', function (event) {
    if (!event.target.closest('.topbar-search')) {
        searchSuggestions.classList.remove('show');
    }
});

/* NOTIFICATIONS */
const notificationButton =
    document.getElementById('notificationButton');

const notificationDropdown =
    document.getElementById('notificationDropdown');

const notificationDot =
    document.getElementById('notificationDot');

const markAllRead =
    document.getElementById('markAllRead');

const notificationItems = [
    ...document.querySelectorAll(
        '.notification-item[data-notification]'
    )
];

const notificationStorageKey =
    'aquatrack_notifications_admin_<?= $adminID ?>';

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

/* CHECK SAVED READ STATUS */
notificationItems.forEach(item => {
    const id = item.dataset.notification;

    if (readNotifications.includes(id)) {
        item.classList.remove('unread');
        item.classList.add('read');
    }
});

/* UPDATE NOTIFICATION DOT */
function updateNotificationStatus() {

    const unreadItems = document.querySelectorAll(
        '.notification-item.unread[data-notification]'
    );

    notificationDot.style.display =
        unreadItems.length > 0 ? 'block' : 'none';

    localStorage.setItem(
        notificationStorageKey,
        JSON.stringify(readNotifications)
    );
}

updateNotificationStatus();

/* OPEN AND CLOSE NOTIFICATION */
notificationButton.addEventListener('click', function (event) {
    event.stopPropagation();

    notificationDropdown.classList.toggle('show');
});

document.addEventListener('click', function (event) {
    if (
        !notificationDropdown.contains(event.target) &&
        !notificationButton.contains(event.target)
    ) {
        notificationDropdown.classList.remove('show');
    }
});

/* MARK INDIVIDUAL NOTIFICATION AS READ */
notificationItems.forEach(item => {

    item.addEventListener('click', function () {

        const id = this.dataset.notification;

        if (!readNotifications.includes(id)) {
            readNotifications.push(id);
        }

        this.classList.remove('unread');
        this.classList.add('read');

        updateNotificationStatus();
    });

});

/* MARK ALL NOTIFICATIONS AS READ */
markAllRead.addEventListener('click', function () {

    notificationItems.forEach(item => {

        const id = item.dataset.notification;

        if (!readNotifications.includes(id)) {
            readNotifications.push(id);
        }

        item.classList.remove('unread');
        item.classList.add('read');

    });

    updateNotificationStatus();

});

/* CUSTOMER TABLE SEARCH */
const customerSearch =
    document.getElementById('customerSearch');

const customerRows =
    document.querySelectorAll('#customerTableBody tr');

const noSearchResults =
    document.getElementById('noSearchResults');

if (customerSearch) {

    customerSearch.addEventListener('input', function () {

        const value = this.value.toLowerCase().trim();
        let visibleCount = 0;

        customerRows.forEach(row => {

            const match = row.textContent
                .toLowerCase()
                .includes(value);

            row.style.display = match ? '' : 'none';

            if (match) {
                visibleCount++;
            }

        });

        noSearchResults.style.display =
            visibleCount === 0 ? 'block' : 'none';

    });

}