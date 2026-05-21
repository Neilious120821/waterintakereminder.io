    </main><!-- end .main-content -->
</div><!-- end .app-wrapper -->

<script>
// ============================================
// Mobile Sidebar Toggle
// ============================================
const hamburgerBtn   = document.getElementById('hamburgerBtn');
const sidebar        = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');

if (hamburgerBtn) {
    hamburgerBtn.addEventListener('click', () => {
        sidebar.classList.toggle('open');
        sidebarOverlay.classList.toggle('open');
    });
}

if (sidebarOverlay) {
    sidebarOverlay.addEventListener('click', () => {
        sidebar.classList.remove('open');
        sidebarOverlay.classList.remove('open');
    });
}

// ============================================
// Toast Notification System
// ============================================
function showToast(message, type = 'info', duration = 3500) {
    const container = document.getElementById('toast-container');
    if (!container) return;
    const icons = { success: '✅', error: '❌', info: '💧', reminder: '🔔' };
    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.innerHTML = `<span>${icons[type] || '💧'}</span><span>${message}</span>`;
    container.appendChild(toast);
    setTimeout(() => {
        toast.classList.add('hiding');
        setTimeout(() => toast.remove(), 300);
    }, duration);
}

// ============================================
// Reminder System (Browser-based countdown)
// ============================================
(function() {
    const reminderEnabled  = <?= isset($_SESSION['reminder_enabled'])  ? (int)$_SESSION['reminder_enabled']  : 0 ?>;
    const reminderInterval = <?= isset($_SESSION['reminder_interval']) ? (int)$_SESSION['reminder_interval'] : 60 ?>;

    if (!reminderEnabled || reminderInterval <= 0) return;

    const intervalMs = reminderInterval * 60 * 1000;
    const storageKey = 'wt_last_reminder_<?= $_SESSION['user_id'] ?? 0 ?>';
    const now = Date.now();
    const lastReminder = parseInt(localStorage.getItem(storageKey) || '0', 10);

    function scheduleReminder(delay) {
        setTimeout(function fire() {
            showToast('💧 Time to drink water! Stay hydrated!', 'reminder', 6000);
            localStorage.setItem(storageKey, Date.now());
            updateNextReminderDisplay(reminderInterval);
            setTimeout(fire, intervalMs);
        }, delay);
    }

    const elapsed = now - lastReminder;
    const delay   = elapsed >= intervalMs ? 1000 : intervalMs - elapsed;
    scheduleReminder(delay);

    function updateNextReminderDisplay(minutesFromNow) {
        const el = document.getElementById('next-reminder-time');
        if (!el) return;
        const d = new Date(Date.now() + minutesFromNow * 60000);
        el.textContent = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    // Initial display
    const initialDelay = lastReminder ? Math.max(0, intervalMs - (now - lastReminder)) : intervalMs;
    const nextTime = new Date(now + initialDelay);
    window.addEventListener('DOMContentLoaded', () => {
        const el = document.getElementById('next-reminder-time');
        if (el) el.textContent = nextTime.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    });
})();
</script>
</body>
</html>
