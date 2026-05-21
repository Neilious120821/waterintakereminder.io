<?php
// ============================================
// dashboard.php – Today's Dashboard
// ============================================
require_once 'config/session.php';
require_once 'config/db.php';
requireLogin();

// No-cache headers (prevent back-button after logout)
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

define('PAGE_TITLE', 'Water Intake Reminder');

$user_id     = $_SESSION['user_id'];
$daily_goal  = $_SESSION['daily_goal'];
$conn        = getDBConnection();
$today       = date('Y-m-d');

// ── Handle AJAX / POST actions ─────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    // Add water log
    if ($action === 'add_water') {
        $amount = (int)($_POST['amount'] ?? 0);
        if ($amount > 0 && $amount <= 5000) {
            $stmt = $conn->prepare('INSERT INTO water_logs (user_id, amount) VALUES (?, ?)');
            $stmt->bind_param('ii', $user_id, $amount);
            $stmt->execute();
            $stmt->close();
            echo json_encode(['success' => true, 'message' => "+{$amount}ml logged!"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid amount (1-5000 ml).']);
        }
        exit();
    }

    // Delete single log
    if ($action === 'delete_log') {
        $log_id = (int)($_POST['log_id'] ?? 0);
        $stmt   = $conn->prepare('DELETE FROM water_logs WHERE id = ? AND user_id = ?');
        $stmt->bind_param('ii', $log_id, $user_id);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true]);
        exit();
    }

    // Reset today
    if ($action === 'reset_today') {
        $stmt = $conn->prepare('DELETE FROM water_logs WHERE user_id = ? AND log_date = ?');
        $stmt->bind_param('is', $user_id, $today);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Today\'s logs cleared.']);
        exit();
    }

    // Fetch data (AJAX refresh)
    if ($action === 'fetch_data') {
        $stmt = $conn->prepare('SELECT id, amount, logged_at FROM water_logs WHERE user_id = ? AND log_date = ? ORDER BY logged_at DESC');
        $stmt->bind_param('is', $user_id, $today);
        $stmt->execute();
        $result = $stmt->get_result();
        $logs   = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $total = array_sum(array_column($logs, 'amount'));
        echo json_encode(['success' => true, 'logs' => $logs, 'total' => $total, 'goal' => $daily_goal]);
        exit();
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit();
}

// ── Fetch today's logs for initial render ──
$stmt = $conn->prepare('SELECT id, amount, logged_at FROM water_logs WHERE user_id = ? AND log_date = ? ORDER BY logged_at DESC');
$stmt->bind_param('is', $user_id, $today);
$stmt->execute();
$result     = $stmt->get_result();
$today_logs = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$total_today = array_sum(array_column($today_logs, 'amount'));
$pct         = $daily_goal > 0 ? min(100, round($total_today / $daily_goal * 100)) : 0;
$remaining   = max(0, $daily_goal - $total_today);
$logs_count  = count($today_logs);
$full_name   = $_SESSION['full_name'];
$reminder_on = (int)($_SESSION['reminder_enabled'] ?? 0);
$next_time   = '---:---';

// Circle SVG dimensions
$radius      = 52;
$circumf     = round(2 * pi() * $radius, 2);
$dash_offset = round($circumf * (1 - $pct / 100), 2);

$today_label = date('l, F j, Y');
?>
<?php include 'includes/header.php'; ?>

<!-- Top Bar -->
<div class="topbar">
    <div>
        <h2>Today's Progress</h2>
        <div class="date-sub"><?= $today_label ?></div>
    </div>
    <div class="progress-badge <?= $pct >= 100 ? 'goal-met' : '' ?>" id="progressBadge">
        <?= $pct >= 100 ? '🎉' : '▲' ?> <span id="badgePct"><?= $pct ?>%</span> – <?= $pct >= 100 ? 'Goal reached!' : 'Keep going!' ?>
    </div>
</div>

<!-- Dashboard Grid -->
<div class="dashboard-grid">

    <!-- Daily Goal Card -->
    <div class="card">
        <div class="card-title">Daily Goal</div>
        <div class="goal-ring-wrap">
            <div class="ring-container">
                <svg width="130" height="130" viewBox="0 0 130 130" class="cup-svg">
                    <!-- Background circle -->
                    <circle cx="65" cy="65" r="<?= $radius ?>"
                            fill="none" stroke="#e0f0ff" stroke-width="10"/>
                    <!-- Progress circle -->
                    <circle cx="65" cy="65" r="<?= $radius ?>"
                            fill="none" stroke="#2563eb" stroke-width="10"
                            stroke-linecap="round"
                            stroke-dasharray="<?= $circumf ?>"
                            stroke-dashoffset="<?= $dash_offset ?>"
                            id="progressCircle"
                            style="transition: stroke-dashoffset .6s ease;"/>
                </svg>
                <div class="ring-center">
                    <div class="ring-ml" id="totalMl"><?= number_format($total_today) ?></div>
                    <div class="ring-label">ml drunk<br>of <?= number_format($daily_goal) ?> ml</div>
                    <div class="ring-pct" id="pctText"><?= $pct ?>%</div>
                </div>
            </div>
            <div class="goal-stats">
                <div class="goal-stat">
                    <div class="stat-label">Remaining</div>
                    <div class="stat-value" id="remainingMl"><?= number_format($remaining) ?> ml</div>
                </div>
                <div class="goal-stat">
                    <div class="stat-label">Logs Today</div>
                    <div class="stat-value" id="logsCount"><?= $logs_count ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Add Card -->
    <div class="card">
        <div class="quick-add-title">Quick Add Water</div>
        <div class="cup-grid">
            <?php
            $cups = [
                ['ml' => 150,  'fill' => 25],
                ['ml' => 250,  'fill' => 45],
                ['ml' => 350,  'fill' => 65],
                ['ml' => 500,  'fill' => 85],
            ];
            foreach ($cups as $cup):
                $fillY    = 70 - ($cup['fill'] * 0.55);
                $fillH    = $cup['fill'] * 0.55;
            ?>
            <button class="cup-btn" onclick="addWater(<?= $cup['ml'] ?>)" title="Add <?= $cup['ml'] ?>ml">
                <svg width="50" height="70" viewBox="0 0 50 70" class="cup-svg">
                    <path class="cup-body" d="M8 10 L5 65 Q5 68 8 68 L42 68 Q45 68 45 65 L42 10 Z"/>
                    <clipPath id="clip<?= $cup['ml'] ?>">
                        <path d="M8 10 L5 65 Q5 68 8 68 L42 68 Q45 68 45 65 L42 10 Z"/>
                    </clipPath>
                    <rect class="water-fill" x="5" y="<?= $fillY ?>" width="40" height="<?= $fillH + 10 ?>"
                          clip-path="url(#clip<?= $cup['ml'] ?>)"/>
                    <rect class="cup-shine" x="13" y="14" width="5" height="35" rx="2"/>
                </svg>
                <span class="cup-label"><?= $cup['ml'] ?>ml</span>
            </button>
            <?php endforeach; ?>
        </div>

        <div class="custom-add-row">
            <input type="number" id="customAmount" placeholder="Custom amount (ml)" min="1" max="5000">
            <button class="btn-add" onclick="addCustomWater()">+Add</button>
        </div>
        <button class="btn-reset" onclick="resetToday()">↺ Reset Today</button>
    </div>

    <!-- Reminder Status Card -->
    <div class="card reminder-status-card">
        <div class="card-title">Reminder Status</div>
        <div class="reminder-toggle-row">
            <span>Reminders <?= $reminder_on ? 'Active' : 'Inactive' ?></span>
            <label class="toggle-switch">
                <input type="checkbox" id="reminderToggleDash" <?= $reminder_on ? 'checked' : '' ?> onchange="toggleReminderDash(this)">
                <span class="toggle-slider"></span>
            </label>
        </div>
        <div class="next-reminder-box">
            <div class="next-label">Next Reminder</div>
            <div class="next-time" id="next-reminder-time">
                <?= $reminder_on ? '---' : 'Set reminders in Settings' ?>
            </div>
        </div>
        <div class="recent-logs-section">
            <div class="logs-title">Recent Logs</div>
            <div id="recentLogsList">
                <?php if (empty($today_logs)): ?>
                    <div class="empty-state">No logs yet</div>
                <?php else: ?>
                    <?php foreach (array_slice($today_logs, 0, 4) as $log): ?>
                        <div class="recent-log-item">
                            <span class="log-amount">+<?= $log['amount'] ?>ml</span>
                            <span class="log-time"><?= date('h:i A', strtotime($log['logged_at'])) ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Timeline Card -->
<div class="card timeline-card">
    <div class="timeline-header">
        <h3>Today's Intake Timeline</h3>
        <span class="timeline-total">Total: <span id="timelineTotal"><?= number_format($total_today) ?></span> ml</span>
    </div>
    <div class="timeline-list" id="timelineList">
        <?php if (empty($today_logs)): ?>
            <div class="empty-state">No water logged yet. Start drinking! 💧</div>
        <?php else: ?>
            <?php foreach ($today_logs as $log): ?>
                <div class="timeline-item" id="log-<?= $log['id'] ?>">
                    <div class="timeline-dot"></div>
                    <div class="timeline-info">
                        <div class="t-time"><?= date('h:i A', strtotime($log['logged_at'])) ?></div>
                        <div class="t-amount"><?= $log['amount'] ?>ml</div>
                    </div>
                    <button class="timeline-delete" onclick="deleteLog(<?= $log['id'] ?>)" title="Delete">🗑</button>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
// ============================================
// Dashboard JavaScript
// ============================================
const DAILY_GOAL  = <?= $daily_goal ?>;
const CIRCUMF     = <?= $circumf ?>;

function updateUI(total) {
    const pct    = Math.min(100, Math.round(total / DAILY_GOAL * 100));
    const remain = Math.max(0, DAILY_GOAL - total);

    document.getElementById('totalMl').textContent    = total.toLocaleString();
    document.getElementById('pctText').textContent    = pct + '%';
    document.getElementById('remainingMl').textContent = remain.toLocaleString() + ' ml';
    document.getElementById('timelineTotal').textContent = total.toLocaleString();

    const offset = CIRCUMF * (1 - pct / 100);
    document.getElementById('progressCircle').style.strokeDashoffset = offset;

    const badge  = document.getElementById('progressBadge');
    const badgePct = document.getElementById('badgePct');
    badgePct.textContent = pct + '%';
    if (pct >= 100) {
        badge.classList.add('goal-met');
        badge.innerHTML = '🎉 <span id="badgePct">' + pct + '%</span> – Goal reached!';
    }
}

function refreshData() {
    fetch('dashboard.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=fetch_data'
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) return;
        updateUI(data.total);

        // Update logs count
        document.getElementById('logsCount').textContent = data.logs.length;

        // Update timeline
        const timeline = document.getElementById('timelineList');
        if (data.logs.length === 0) {
            timeline.innerHTML = '<div class="empty-state">No water logged yet. Start drinking! 💧</div>';
        } else {
            timeline.innerHTML = data.logs.map(log => `
                <div class="timeline-item" id="log-${log.id}">
                    <div class="timeline-dot"></div>
                    <div class="timeline-info">
                        <div class="t-time">${formatTime(log.logged_at)}</div>
                        <div class="t-amount">${log.amount}ml</div>
                    </div>
                    <button class="timeline-delete" onclick="deleteLog(${log.id})" title="Delete">🗑</button>
                </div>
            `).join('');
        }

        // Update recent logs sidebar
        const recent = document.getElementById('recentLogsList');
        if (data.logs.length === 0) {
            recent.innerHTML = '<div class="empty-state">No logs yet</div>';
        } else {
            recent.innerHTML = data.logs.slice(0, 4).map(log => `
                <div class="recent-log-item">
                    <span class="log-amount">+${log.amount}ml</span>
                    <span class="log-time">${formatTime(log.logged_at)}</span>
                </div>
            `).join('');
        }
    });
}

function formatTime(datetime) {
    const d = new Date(datetime.replace(' ', 'T'));
    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

function addWater(amount) {
    fetch('dashboard.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=add_water&amount=' + amount
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(data.message, 'success');
            refreshData();
        } else {
            showToast(data.message, 'error');
        }
    });
}

function addCustomWater() {
    const input  = document.getElementById('customAmount');
    const amount = parseInt(input.value);
    if (!amount || amount <= 0 || amount > 5000) {
        showToast('Enter a valid amount (1-5000 ml).', 'error');
        return;
    }
    addWater(amount);
    input.value = '';
}

function deleteLog(logId) {
    if (!confirm('Delete this water log?')) return;
    fetch('dashboard.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=delete_log&log_id=' + logId
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast('Log deleted.', 'info');
            refreshData();
        }
    });
}

function resetToday() {
    if (!confirm('Clear all water logs for today?')) return;
    fetch('dashboard.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=reset_today'
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(data.message, 'info');
            refreshData();
        }
    });
}

function toggleReminderDash(checkbox) {
    fetch('settings.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=toggle_reminder&enabled=' + (checkbox.checked ? 1 : 0)
    })
    .then(r => r.json())
    .then(data => {
        showToast(data.message || 'Reminder updated.', data.success ? 'success' : 'error');
    });
}

// Allow Enter key on custom input
document.getElementById('customAmount').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') addCustomWater();
});
</script>

<?php include 'includes/footer.php'; ?>
