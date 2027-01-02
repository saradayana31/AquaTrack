/* NOTIFICATION DROPDOWN */
const notificationButton =
    document.getElementById('notificationButton');

const notificationDropdown =
    document.getElementById('notificationDropdown');

const notificationDot =
    document.getElementById('notificationDot');

const markAllRead =
    document.getElementById('markAllRead');

notificationButton.addEventListener('click', function(event) {
    
event.stopPropagation();

notificationDropdown.classList.toggle('show');

});

/* CLOSE NOTIFICATION WHEN CLICK OUTSIDE */

document.addEventListener('click', function(event) {

    if (
        !notificationDropdown.contains(event.target) &&
        !notificationButton.contains(event.target)
    ) {
        notificationDropdown.classList.remove('show');
    }

});

/* MARK ALL NOTIFICATIONS AS READ */

markAllRead.addEventListener('click', function() {

    document.querySelectorAll('.notification-item').forEach(function(item) {

        item.classList.remove('unread');

        item.classList.add('read');

    });

    notificationDot.style.display = 'none';

});

/* SEARCH SALES TABLE */

const searchInput =
    document.querySelector('.topbar-search input');

    searchInput.addEventListener('input', function() {

        const searchValue = this.value.toLowerCase();

        document.querySelectorAll('.records-table tbody tr').forEach(function(row) {

            row.style.display =
            row.textContent.toLowerCase().includes(searchValue) ?
            '' :
            'none';

        });
    });

    /* INTERACTIVE SALES CHART MODAL */
    const salesModal = document.getElementById('salesModal');
    const closeSalesModal = document.getElementById('closeSalesModal');

    const modalTitle = document.getElementById('modalTitle');
    const modalPeriod = document.getElementById('modalPeriod');
    const modalAmount = document.getElementById('modalAmount');
    const modalType = document.getElementById('modalType');
    const modalSelectedPeriod = document.getElementById('modalSelectedPeriod');
    const modalStatus = document.getElementById('modalStatus');

    /* OPEN SALES MODAL */
        
    function openSalesModal(chartBar) {
            
        const type = chartBar.dataset.type;
        const period = chartBar.dataset.period;
        const amount = parseFloat(chartBar.dataset.amount) || 0;

        modalTitle.textContent = type + ' Sales Details';
        modalPeriod.textContent = period;
        modalAmount.textContent = 'RM ' + amount.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        modalType.textContent = type;
        modalSelectedPeriod.textContent = period;
        modalStatus.textContent = amount > 0 ? 'Sales Recorded' : 'No Sales Recorded';
            
        salesModal.classList.add('show');
    }

    document.querySelectorAll('.month-bar, .year-bar').forEach(function(bar) {
        bar.addEventListener('click', function() {
            openSalesModal(this);
        });

        bar.addEventListener('keydown', function(event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openSalesModal(this);
            }
        });
    });

    /* CLOSE POPUP USING X BUTTON */
    closeSalesModal.addEventListener('click', function() {
        salesModal.classList.remove('show');
    });

    /* CLOSE POPUP WHEN CLICKING OUTSIDE */
    salesModal.addEventListener('click', function(event) {
        if (event.target === salesModal) {
            salesModal.classList.remove('show');
        }
    });

    /* CLOSE POPUP USING ESC KEY */
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            salesModal.classList.remove('show');
        }
    });