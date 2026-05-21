<?php
// ============================================
// settings.php – User Settings
// ============================================
require_once 'config/session.php';
require_once 'config/db.php';
requireLogin();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

define('PAGE_TITLE', 'Settings');

$user_id = $_SESSION['user_id'];
$conn    = getDBConnection();

// ── Handle AJAX POST ───────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    // Toggle reminder (called from dashboard too)
    if ($action === 'toggle_reminder') {
        $enabled = (int)($_POST['enabled'] ?? 0);
        $stmt = $conn->prepare('UPDATE users SET reminder_enabled = ? WHERE id = ?');
        $stmt->bind_param('ii', $enabled, $user_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['reminder_enabled'] = $enabled;
        echo json_encode(['success' => true, 'message' => 'Reminder ' . ($enabled ? 'enabled' : 'disabled') . '.']);
        exit();
    }

    // Save reminder preferences
    if ($action === 'save_reminder') {
        $enabled  = (int)($_POST['enabled'] ?? 0);
        $interval = (int)($_POST['interval'] ?? 60);
        $valid    = [30, 60, 90, 120, 150, 180];
        if (!in_array($interval, $valid)) $interval = 60;

        $stmt = $conn->prepare('UPDATE users SET reminder_enabled = ?, reminder_interval = ? WHERE id = ?');
        $stmt->bind_param('iii', $enabled, $interval, $user_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['reminder_enabled']  = $enabled;
        $_SESSION['reminder_interval'] = $interval;
        echo json_encode(['success' => true, 'message' => 'Reminder preferences saved.']);
        exit();
    }

    // Save profile
    if ($action === 'save_profile') {
        $full_name = trim($_POST['full_name'] ?? '');
        $goal      = (int)($_POST['daily_goal'] ?? 2000);
        if (empty($full_name)) {
            echo json_encode(['success' => false, 'message' => 'Full name required.']);
            exit();
        }
        if ($goal < 500 || $goal > 10000) {
            echo json_encode(['success' => false, 'message' => 'Goal must be 500–10,000 ml.']);
            exit();
        }
        $stmt = $conn->prepare('UPDATE users SET full_name = ?, daily_goal = ? WHERE id = ?');
        $stmt->bind_param('sii', $full_name, $goal, $user_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['full_name']  = $full_name;
        $_SESSION['daily_goal'] = $goal;
        echo json_encode(['success' => true, 'message' => 'Profile saved successfully.']);
        exit();
    }

    // Change password
    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new_pw  = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (empty($current) || empty($new_pw) || empty($confirm)) {
            echo json_encode(['success' => false, 'message' => 'All password fields required.']);
            exit();
        }
        if (strlen($new_pw) < 4) {
            echo json_encode(['success' => false, 'message' => 'New password min 4 characters.']);
            exit();
        }
        if ($new_pw !== $confirm) {
            echo json_encode(['success' => false, 'message' => 'New passwords do not match.']);
            exit();
        }

        $stmt = $conn->prepare('SELECT password FROM users WHERE id = ?');
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!password_verify($current, $row['password'])) {
            echo json_encode(['success' => false, 'message' => 'Current password is incorrect.']);
            exit();
        }

        $hashed = password_hash($new_pw, PASSWORD_DEFAULT);
        $stmt   = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->bind_param('si', $hashed, $user_id);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Password updated successfully.']);
        exit();
    }

    // Clear all water logs
    if ($action === 'clear_logs') {
        $stmt = $conn->prepare('DELETE FROM water_logs WHERE user_id = ?');
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'All water logs cleared.']);
        exit();
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit();
}

// ── Fetch user data ────────────────────────
$stmt = $conn->prepare('SELECT username, full_name, daily_goal, reminder_enabled, reminder_interval, created_at FROM users WHERE id = ?');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Totals
$totals_stmt = $conn->prepare('SELECT SUM(amount) as total, COUNT(*) as log_count FROM water_logs WHERE user_id = ?');
$totals_stmt->bind_param('i', $user_id);
$totals_stmt->execute();
$totals = $totals_stmt->get_result()->fetch_assoc();
$totals_stmt->close();

$total_consumed_l = round(($totals['total'] ?? 0) / 1000, 1);
$total_logs       = (int)($totals['log_count'] ?? 0);
$member_since     = date('F j, Y', strtotime($user['created_at']));
?>
<?php include 'includes/header.php'; ?>

<!-- Page Header -->
<div class="page-header">
    <h2>⚙️ Settings</h2>
    <p>Manage your profile, goals, and preferences</p>
</div>

<!-- ── Account Overview ── -->
<div class="settings-section">
    <div class="settings-section-header">
        <span class="settings-icon">👤</span>
        <div>
            <h3>Account Overview</h3>
            <p>Your account stats at a glance</p>
        </div>
    </div>
    <div class="account-stats-grid">
        <div class="stat-box">
            <div class="stat-val"><?= htmlspecialchars($user['username']) ?></div>
            <div class="stat-lbl">Username</div>
        </div>
        <div class="stat-box">
            <div class="stat-val"><?= $total_consumed_l ?>L</div>
            <div class="stat-lbl">Total Consumed</div>
        </div>
        <div class="stat-box">
            <div class="stat-val"><?= $total_logs ?></div>
            <div class="stat-lbl">Total Logs</div>
        </div>
    </div>
    <p class="member-since">Member since <?= $member_since ?></p>
</div>

<!-- ── Profile & Daily Goal ── -->
<div class="settings-section">
    <div class="settings-section-header">
        <span class="settings-icon">✏️</span>
        <div>
            <h3>Profile &amp; Daily Goal</h3>
            <p>Update your display name and hydration target</p>
        </div>
    </div>

    <div id="profileAlert"></div>

    <div class="settings-form-group">
        <label>Full Name</label>
        <input type="text" id="fullNameInput" value="<?= htmlspecialchars($user['full_name']) ?>" placeholder="Your full name">
    </div>
    <div class="settings-form-group">
        <label>Daily Water Goal (ML)</label>
        <input type="number" id="dailyGoalInput" value="<?= $user['daily_goal'] ?>" min="500" max="10000">
        <div class="settings-hint">Recommended: 2,000 – 3,500 ml for most adults. Range: 500 – 10,000 ml.</div>
    </div>
    <div class="preset-pills" id="goalPresets">
        <?php foreach ([1500, 2000, 2500, 3000, 3500] as $g): ?>
            <button class="preset-pill <?= $user['daily_goal'] == $g ? 'active' : '' ?>"
                    onclick="setGoalPreset(<?= $g ?>)"><?= $g ?>ml</button>
        <?php endforeach; ?>
    </div>
    <button class="btn-save" onclick="saveProfile()">💾 Save Profile</button>
</div>

<!-- ── Reminder Preferences ── -->
<div class="settings-section">
    <div class="settings-section-header">
        <span class="settings-icon">🔔</span>
        <div>
            <h3>Reminder Preferences</h3>
            <p>Control how and when you get hydration reminders</p>
        </div>
    </div>

    <div id="reminderAlert"></div>

    <div class="reminder-toggle-row-settings">
        <div class="rtl-text">
            <strong>Enable Reminders</strong>
            <span>Get reminded to drink water throughout the day</span>
        </div>
        <label class="toggle-switch">
            <input type="checkbox" id="reminderEnabled" <?= $user['reminder_enabled'] ? 'checked' : '' ?>>
            <span class="toggle-slider"></span>
        </label>
    </div>

    <div class="settings-form-group">
        <label>Reminder Interval</label>
        <div class="interval-slider-row">
            <input type="range" id="intervalSlider" class="interval-slider"
                   min="30" max="180" step="30" value="<?= $user['reminder_interval'] ?>"
                   oninput="updateSliderDisplay(this.value)">
            <span class="interval-value" id="intervalDisplay"><?= $user['reminder_interval'] ?> min</span>
        </div>
        <div class="settings-hint">Every <?= $user['reminder_interval'] ?> minutes (30, 60, 90, 120, 150, or 180 min).</div>
    </div>
    <div class="preset-pills">
        <?php foreach ([30, 60, 90, 120, 150, 180] as $m): ?>
            <button class="preset-pill <?= $user['reminder_interval'] == $m ? 'active' : '' ?>"
                    onclick="setIntervalPreset(<?= $m ?>)"><?= $m ?>m</button>
        <?php endforeach; ?>
    </div>
    <button class="btn-save" onclick="saveReminder()">🔔 Save Preferences</button>
</div>

<!-- ── Change Password ── -->
<div class="settings-section">
    <div class="settings-section-header">
        <span class="settings-icon">🔒</span>
        <div>
            <h3>Change Password</h3>
            <p>Keep your account secure with a strong password</p>
        </div>
    </div>

    <div id="passwordAlert"></div>

    <div class="settings-form-group">
        <label>Current Password</label>
        <input type="password" id="currentPassword" placeholder="Enter your current password">
    </div>
    <div class="settings-form-group">
        <label>New Password</label>
        <input type="password" id="newPassword" placeholder="Min 4 characters">
    </div>
    <div class="settings-form-group">
        <label>Confirm New Password</label>
        <input type="password" id="confirmPassword" placeholder="Repeat new password">
    </div>
    <button class="btn-save" onclick="changePassword()">🔐 Update Password</button>
</div>

<!-- ── Danger Zone ── -->
<div class="danger-zone">
    <div class="danger-header">
        <span class="dh-icon">⚠️</span>
        <div>
            <h3>Danger Zone</h3>
            <p>Irreversible actions — proceed with caution</p>
        </div>
    </div>
    <div class="danger-action">
        <div class="danger-action-text">
            <strong>Clear All Water Logs</strong>
            <span>Permanently delete every water log for your account.</span>
        </div>
        <button class="btn-danger" onclick="clearAllLogs()">🗑 Reset Today</button>
    </div>
</div>

<script>
// ============================================
// Settings JavaScript
// ============================================

function showAlert(containerId, message, type) {
    const el = document.getElementById(containerId);
    el.innerHTML = `<div class="alert alert-${type}" style="margin-bottom:14px">${message}</div>`;
    setTimeout(() => el.innerHTML = '', 4000);
}

// ---------- Goal Presets ----------
function setGoalPreset(val) {
    document.getElementById('dailyGoalInput').value = val;
    document.querySelectorAll('#goalPresets .preset-pill').forEach(p => {
        p.classList.toggle('active', parseInt(p.textContent) === val);
    });
}

// ---------- Interval Presets ----------
function updateSliderDisplay(val) {
    document.getElementById('intervalDisplay').textContent = val + ' min';
    document.querySelectorAll('.preset-pill[data-interval]').forEach(p => {
        p.classList.toggle('active', parseInt(p.dataset.interval) === parseInt(val));
    });
}

function setIntervalPreset(val) {
    const slider = document.getElementById('intervalSlider');
    slider.value = val;
    document.getElementById('intervalDisplay').textContent = val + ' min';
    document.querySelectorAll('#intervalPills .preset-pill').forEach(p => {
        p.classList.toggle('active', parseInt(p.textContent) === val);
    });
}

// ---------- Save Profile ----------
function saveProfile() {
    const full_name  = document.getElementById('fullNameInput').value.trim();
    const daily_goal = parseInt(document.getElementById('dailyGoalInput').value);
    fetch('settings.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=save_profile&full_name=${encodeURIComponent(full_name)}&daily_goal=${daily_goal}`
    })
    .then(r => r.json())
    .then(data => {
        showAlert('profileAlert', data.message, data.success ? 'success' : 'error');
        if (data.success) showToast(data.message, 'success');
    });
}

// ---------- Save Reminder ----------
function saveReminder() {
    const enabled  = document.getElementById('reminderEnabled').checked ? 1 : 0;
    const interval = document.getElementById('intervalSlider').value;
    fetch('settings.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=save_reminder&enabled=${enabled}&interval=${interval}`
    })
    .then(r => r.json())
    .then(data => {
        showAlert('reminderAlert', data.message, data.success ? 'success' : 'error');
        if (data.success) showToast(data.message, 'success');
    });
}

// ---------- Change Password ----------
function changePassword() {
    const current = document.getElementById('currentPassword').value;
    const newPw   = document.getElementById('newPassword').value;
    const confirm = document.getElementById('confirmPassword').value;
    fetch('settings.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=change_password&current_password=${encodeURIComponent(current)}&new_password=${encodeURIComponent(newPw)}&confirm_password=${encodeURIComponent(confirm)}`
    })
    .then(r => r.json())
    .then(data => {
        showAlert('passwordAlert', data.message, data.success ? 'success' : 'error');
        if (data.success) {
            showToast(data.message, 'success');
            document.getElementById('currentPassword').value = '';
            document.getElementById('newPassword').value     = '';
            document.getElementById('confirmPassword').value = '';
        }
    });
}

// ---------- Clear Logs ----------
function clearAllLogs() {
    if (!confirm('Are you sure? This will permanently delete ALL your water logs.')) return;
    fetch('settings.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=clear_logs'
    })
    .then(r => r.json())
    .then(data => {
        showToast(data.message, data.success ? 'info' : 'error');
    });
}
</script>

<?php include 'includes/footer.php'; ?>
