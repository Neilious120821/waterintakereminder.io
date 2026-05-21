<?php
// ============================================
// history.php – Water Intake History
// ============================================
require_once 'config/session.php';
require_once 'config/db.php';
requireLogin();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

define('PAGE_TITLE', 'History');

$user_id    = $_SESSION['user_id'];
$daily_goal = $_SESSION['daily_goal'];
$conn       = getDBConnection();

// ── Handle AJAX ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'get_history') {
        $month = $_POST['month'] ?? date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
        $start = $month . '-01';
        $end   = date('Y-m-t', strtotime($start));

        $stmt = $conn->prepare('
            SELECT log_date, SUM(amount) as total, COUNT(*) as logs
            FROM water_logs
            WHERE user_id = ? AND log_date BETWEEN ? AND ?
            GROUP BY log_date
            ORDER BY log_date DESC
        ');
        $stmt->bind_param('iss', $user_id, $start, $end);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        echo json_encode(['success' => true, 'rows' => $rows, 'goal' => $daily_goal]);
        exit();
    }

    if ($action === 'get_day_detail') {
        $date = $_POST['date'] ?? '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            echo json_encode(['success' => false]);
            exit();
        }
        $stmt = $conn->prepare('SELECT id, amount, logged_at FROM water_logs WHERE user_id = ? AND log_date = ? ORDER BY logged_at ASC');
        $stmt->bind_param('is', $user_id, $date);
        $stmt->execute();
        $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        echo json_encode(['success' => true, 'logs' => $logs]);
        exit();
    }

    echo json_encode(['success' => false]);
    exit();
}

// ── Initial data (current month) ───────────
$cur_month = date('Y-m');
$start_m   = $cur_month . '-01';
$end_m     = date('Y-m-t', strtotime($start_m));

$stmt = $conn->prepare('
    SELECT log_date, SUM(amount) as total, COUNT(*) as logs
    FROM water_logs
    WHERE user_id = ? AND log_date BETWEEN ? AND ?
    GROUP BY log_date ORDER BY log_date DESC
');
$stmt->bind_param('iss', $user_id, $start_m, $end_m);
$stmt->execute();
$history_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Summary stats (all time)
$all_stmt = $conn->prepare('
    SELECT
        SUM(amount) as total_ml,
        COUNT(*) as total_logs,
        COUNT(DISTINCT log_date) as total_days,
        MAX(amount) as max_single
    FROM water_logs WHERE user_id = ?
');
$all_stmt->bind_param('i', $user_id);
$all_stmt->execute();
$all = $all_stmt->get_result()->fetch_assoc();
$all_stmt->close();

$total_l      = round(($all['total_ml'] ?? 0) / 1000, 1);
$total_logs   = (int)($all['total_logs']   ?? 0);
$total_days   = (int)($all['total_days']   ?? 0);
$max_single   = (int)($all['max_single']   ?? 0);

// Days goal met
$goal_stmt = $conn->prepare('
    SELECT COUNT(*) as goal_days FROM (
        SELECT log_date FROM water_logs WHERE user_id = ?
        GROUP BY log_date HAVING SUM(amount) >= ?
    ) t
');
$goal_stmt->bind_param('ii', $user_id, $daily_goal);
$goal_stmt->execute();
$goal_days_row = $goal_stmt->get_result()->fetch_assoc();
$goal_stmt->close();
$goal_days = (int)($goal_days_row['goal_days'] ?? 0);
?>
<?php include 'includes/header.php'; ?>

<!-- Page Header -->
<div class="topbar">
    <div>
        <h2>📋 History</h2>
        <div class="date-sub">Your complete water intake record</div>
    </div>
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <input type="month" id="monthPicker" value="<?= $cur_month ?>" onchange="loadHistory(this.value)">
    </div>
</div>

<!-- Summary Cards -->
<div class="history-summary">
    <div class="summary-card">
        <div class="sc-icon">💧</div>
        <div class="sc-value"><?= $total_l ?>L</div>
        <div class="sc-label">Total Consumed</div>
    </div>
    <div class="summary-card">
        <div class="sc-icon">📝</div>
        <div class="sc-value"><?= $total_logs ?></div>
        <div class="sc-label">Total Logs</div>
    </div>
    <div class="summary-card">
        <div class="sc-icon">🎯</div>
        <div class="sc-value"><?= $goal_days ?></div>
        <div class="sc-label">Days Goal Met</div>
    </div>
    <div class="summary-card">
        <div class="sc-icon">⚡</div>
        <div class="sc-value"><?= $max_single ?>ml</div>
        <div class="sc-label">Largest Single Log</div>
    </div>
</div>

<!-- History Table -->
<div class="history-table-wrap">
    <div class="history-table-header">
        <h3>Daily Breakdown</h3>
        <span style="font-size:.82rem;color:var(--text-light)">Click a row to see details</span>
    </div>
    <div id="historyTableBody">
        <?php if (empty($history_rows)): ?>
            <div class="empty-state" style="padding:32px">No water logs this month. Start tracking!</div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Total</th>
                    <th>Logs</th>
                    <th>Progress</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody id="historyTbody">
                <?php foreach ($history_rows as $row):
                    $pct     = min(100, round($row['total'] / $daily_goal * 100));
                    $status  = $pct >= 100 ? 'success' : ($pct >= 50 ? 'warning' : 'info');
                    $label   = $pct >= 100 ? '✅ Goal Met' : ($pct >= 50 ? '⚡ Halfway' : '💧 Started');
                    $dateF   = date('l, M j, Y', strtotime($row['log_date']));
                ?>
                <tr class="history-row" onclick="showDayDetail('<?= $row['log_date'] ?>')" style="cursor:pointer;">
                    <td><?= $dateF ?></td>
                    <td><strong><?= number_format($row['total']) ?> ml</strong></td>
                    <td><?= $row['logs'] ?> logs</td>
                    <td>
                        <div class="bar-wrap">
                            <div class="bar-fill" style="width:<?= $pct ?>%"></div>
                        </div>
                        <span style="font-size:.72rem;color:var(--text-light);margin-top:3px;display:block"><?= $pct ?>%</span>
                    </td>
                    <td><span class="badge badge-<?= $status ?>"><?= $label ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- Day Detail Modal -->
<div id="dayDetailModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:500;align-items:center;justify-content:center;padding:16px;">
    <div style="background:#fff;border-radius:14px;padding:28px;max-width:480px;width:100%;max-height:80vh;overflow-y:auto;position:relative;">
        <button onclick="closeModal()" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:1.4rem;cursor:pointer;color:var(--text-light)">✕</button>
        <h3 id="modalTitle" style="font-size:1.1rem;font-weight:700;margin-bottom:6px;color:var(--blue-primary)"></h3>
        <p id="modalSub" style="font-size:.82rem;color:var(--text-mid);margin-bottom:18px"></p>
        <div id="modalContent"></div>
    </div>
</div>

<script>
const DAILY_GOAL_H = <?= $daily_goal ?>;

function loadHistory(month) {
    fetch('history.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=get_history&month=' + month
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) return;
        const body = document.getElementById('historyTableBody');
        if (data.rows.length === 0) {
            body.innerHTML = '<div class="empty-state" style="padding:32px">No water logs this month.</div>';
            return;
        }
        const rows = data.rows.map(row => {
            const pct    = Math.min(100, Math.round(row.total / data.goal * 100));
            const status = pct >= 100 ? 'success' : (pct >= 50 ? 'warning' : 'info');
            const label  = pct >= 100 ? '✅ Goal Met' : (pct >= 50 ? '⚡ Halfway' : '💧 Started');
            const dateF  = new Date(row.log_date + 'T00:00:00').toLocaleDateString('en-US', { weekday:'long', month:'short', day:'numeric', year:'numeric' });
            return `
                <tr class="history-row" onclick="showDayDetail('${row.log_date}')" style="cursor:pointer;">
                    <td>${dateF}</td>
                    <td><strong>${parseInt(row.total).toLocaleString()} ml</strong></td>
                    <td>${row.logs} logs</td>
                    <td>
                        <div class="bar-wrap"><div class="bar-fill" style="width:${pct}%"></div></div>
                        <span style="font-size:.72rem;color:var(--text-light);margin-top:3px;display:block">${pct}%</span>
                    </td>
                    <td><span class="badge badge-${status}">${label}</span></td>
                </tr>`;
        }).join('');
        body.innerHTML = `
            <table>
                <thead><tr><th>Date</th><th>Total</th><th>Logs</th><th>Progress</th><th>Status</th></tr></thead>
                <tbody>${rows}</tbody>
            </table>`;
    });
}

function showDayDetail(date) {
    fetch('history.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=get_day_detail&date=' + date
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) return;
        const d     = new Date(date + 'T00:00:00');
        const dateF = d.toLocaleDateString('en-US', { weekday:'long', month:'long', day:'numeric', year:'numeric' });
        const total = data.logs.reduce((s, l) => s + parseInt(l.amount), 0);
        document.getElementById('modalTitle').textContent = '💧 ' + dateF;
        document.getElementById('modalSub').textContent   = `Total: ${total.toLocaleString()} ml · ${data.logs.length} logs`;

        if (data.logs.length === 0) {
            document.getElementById('modalContent').innerHTML = '<div class="empty-state">No logs for this day.</div>';
        } else {
            document.getElementById('modalContent').innerHTML = data.logs.map(l => {
                const t = new Date(l.logged_at.replace(' ', 'T')).toLocaleTimeString([], {hour:'2-digit', minute:'2-digit'});
                return `<div class="timeline-item" style="margin-bottom:8px;">
                    <div class="timeline-dot"></div>
                    <div class="timeline-info">
                        <div class="t-time">${t}</div>
                        <div class="t-amount">${l.amount} ml</div>
                    </div>
                </div>`;
            }).join('');
        }

        const modal = document.getElementById('dayDetailModal');
        modal.style.display = 'flex';
        modal.onclick = function(e) { if (e.target === modal) closeModal(); };
    });
}

function closeModal() {
    document.getElementById('dayDetailModal').style.display = 'none';
}

document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });
</script>

<?php include 'includes/footer.php'; ?>
