<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_dpdp_helper.php';
require_once __DIR__ . '/validation_helper.php';
ensure_logged_in();
ensure_role('admin');
ensure_dpdp_schema($mysqli);

$admin = current_user($mysqli);
$msg = '';
$err = '';

/* ================= HANDLE ADMIN ACTIONS ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();
    $action = $_POST['admin_action'] ?? '';

    if ($action === 'update_grievance') {
        $gid       = (int)($_POST['grievance_id'] ?? 0);
        $newStatus = $_POST['status'] ?? 'in_review';
        $note      = trim($_POST['admin_note'] ?? '');

        if (!in_array($newStatus, ['open', 'in_review', 'resolved'], true)) {
            $err = 'Invalid grievance status.';
        } elseif ($gid <= 0) {
            $err = 'Invalid grievance ID.';
        } else {
            $stmt = $mysqli->prepare("UPDATE dpdp_grievances SET status = ?, admin_note = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("ssi", $newStatus, $note, $gid);
            if ($stmt->execute()) {
                // Notify the user who submitted the grievance
                $gRowRes = $mysqli->prepare("SELECT user_id, category FROM dpdp_grievances WHERE id = ? LIMIT 1");
                $gRowRes->bind_param("i", $gid);
                $gRowRes->execute();
                if ($gRow = $gRowRes->get_result()->fetch_assoc()) {
                    $statusLabel = $newStatus === 'in_review' ? 'Accepted (In Review)' : ucfirst($newStatus);
                    $nMsg = "Your privacy grievance (#$gid - " . $gRow['category'] . ") status was updated to: $statusLabel." . ($note !== '' ? " Note: $note" : "");
                    $nStmt = @$mysqli->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                    if ($nStmt) {
                        $nStmt->bind_param("is", $gRow['user_id'], $nMsg);
                        $nStmt->execute();
                    }
                }
                $msg = "Grievance #$gid updated to " . ($newStatus === 'in_review' ? 'In Review (Accepted)' : ucfirst($newStatus)) . ".";
            } else {
                $err = "Failed to update grievance.";
            }
        }
    } elseif ($action === 'save_billing_settings') {
        $subEnabled = !empty($_POST['subscriptions_enabled']) ? '1' : '0';
        $gateway    = $_POST['payment_gateway'] ?? 'manual';
        if (!in_array($gateway, ['manual', 'razorpay', 'stripe'], true)) {
            $gateway = 'manual';
        }
        foreach ([
            'subscriptions_enabled' => $subEnabled,
            'payment_gateway' => $gateway,
        ] as $k => $v) {
            $s = $mysqli->prepare("INSERT INTO billing_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            $s->bind_param("ss", $k, $v);
            $s->execute();
        }
        $msg = "Future subscription & payment gateway settings saved.";
    } elseif ($action === 'add_plan') {
        $pName = trim($_POST['plan_name'] ?? '');
        $pPrice = (float)($_POST['price_inr'] ?? 0);
        $pDays  = max(1, (int)($_POST['duration_days'] ?? 30));
        $pFeat  = trim($_POST['features'] ?? '');
        if ($pName === '') {
            $err = "Plan name is required.";
        } else {
            $s = $mysqli->prepare("INSERT INTO subscription_plans (name, price_inr, duration_days, features, is_active) VALUES (?, ?, ?, ?, 1)");
            $s->bind_param("sdis", $pName, $pPrice, $pDays, $pFeat);
            $s->execute();
            $msg = "Subscription plan '$pName' added.";
        }
    } elseif ($action === 'update_hospital_sub') {
        $hid      = (int)($_POST['hospital_id'] ?? 0);
        $planName = trim($_POST['plan_name'] ?? 'Free / Trial');
        $status   = $_POST['sub_status'] ?? 'trial';
        $amount   = (float)($_POST['amount'] ?? 0);
        $payRef   = trim($_POST['payment_ref'] ?? '');
        $endsAt   = !empty($_POST['ends_at']) ? $_POST['ends_at'] : date('Y-m-d', strtotime('+30 days'));

        if ($hid > 0 && in_array($status, ['trial', 'active', 'past_due', 'cancelled'], true)) {
            $s = $mysqli->prepare("
                INSERT INTO hospital_subscriptions (hospital_id, plan_name, amount, currency, status, payment_gateway, payment_ref, starts_at, ends_at)
                VALUES (?, ?, ?, 'INR', ?, 'manual', ?, CURDATE(), ?)
                ON DUPLICATE KEY UPDATE
                    plan_name = VALUES(plan_name),
                    amount = VALUES(amount),
                    status = VALUES(status),
                    payment_ref = VALUES(payment_ref),
                    ends_at = VALUES(ends_at)
            ");
            $s->bind_param("isdsss", $hid, $planName, $amount, $status, $payRef, $endsAt);
            $s->execute();
            $msg = "Updated subscription for hospital #$hid.";
        } else {
            $err = "Invalid hospital subscription details.";
        }
    } elseif ($action === 'update_admin_creds') {
        $newEmail = trim($_POST['admin_email'] ?? '');
        $newPass  = $_POST['admin_password'] ?? '';
        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $err = "Please enter a valid admin email.";
        } else {
            if ($newPass !== '') {
                $pwdErr = validate_strong_password($newPass);
                if ($pwdErr !== null) {
                    $err = $pwdErr;
                } else {
                    $hash = password_hash($newPass, PASSWORD_DEFAULT);
                    $s = $mysqli->prepare("UPDATE users SET email = ?, password = ? WHERE id = ? AND role = 'admin'");
                    $s->bind_param("ssi", $newEmail, $hash, $admin['id']);
                    $s->execute();
                    bump_session_version($mysqli, (int)$admin['id'], 'admin');
                    $_SESSION['session_version'] = (int)($_SESSION['session_version'] ?? 1) + 1;
                    $admin['email'] = $newEmail;
                    $msg = "Admin email and password updated.";
                }
            } else {
                $s = $mysqli->prepare("UPDATE users SET email = ? WHERE id = ? AND role = 'admin'");
                $s->bind_param("si", $newEmail, $admin['id']);
                $s->execute();
                $admin['email'] = $newEmail;
                $msg = "Admin email updated.";
            }
        }
    }
}

/* ================= FETCH DATA FOR ADMIN PANEL ================= */
$grievances = $mysqli->query("
    SELECT g.*,
           COALESCE(u.name, h.name, 'User') AS submitter_name,
           COALESCE(u.email, h.email, '') AS submitter_email
    FROM dpdp_grievances g
    LEFT JOIN users u ON g.user_role NOT IN ('hospital','laboratory') AND u.id = g.user_id
    LEFT JOIN hospitals h ON g.user_role IN ('hospital','laboratory') AND h.id = g.user_id
    ORDER BY FIELD(g.status, 'open', 'in_review', 'resolved'), g.created_at DESC
");

$hospitals = $mysqli->query("
    SELECT h.id, h.name, h.type, h.address, h.created_at,
           hs.plan_name, hs.status AS sub_status, hs.amount AS sub_amount, hs.ends_at, hs.payment_ref
    FROM hospitals h
    LEFT JOIN hospital_subscriptions hs ON hs.hospital_id = h.id
    ORDER BY h.created_at DESC
");

$plansRes = $mysqli->query("SELECT * FROM subscription_plans ORDER BY price_inr ASC");
$plans = [];
if ($plansRes) {
    while ($p = $plansRes->fetch_assoc()) {
        $plans[] = $p;
    }
}

$billingSettings = ['subscriptions_enabled' => '0', 'payment_gateway' => 'manual', 'currency' => 'INR'];
$bsRes = @$mysqli->query("SELECT setting_key, setting_value FROM billing_settings");
if ($bsRes) {
    while ($row = $bsRes->fetch_assoc()) {
        $billingSettings[$row['setting_key']] = $row['setting_value'];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Admin Dashboard - CHR</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#3b99ae">
<link rel="manifest" href="manifest.json">
<link rel="icon" type="image/png" href="assets/images/logo.png">
<link rel="stylesheet" href="assets/css/styles.css">
<script src="assets/js/pwa-prompt.js" defer></script>
</head>
<body>

<!-- ADMIN MENU BAR DRAWER -->
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar(false)"></div>
<aside class="patient-sidebar" id="adminSidebar" aria-label="Admin Menu">
  <div class="sidebar-header">
    <div style="font-weight:800;font-size:1.05rem;color:var(--primary-dark);">⚙️ CHR Admin Menu</div>
    <button type="button" class="sidebar-close-btn" onclick="toggleAdminSidebar(false)" aria-label="Close Menu">✕</button>
  </div>
  <nav class="sidebar-nav">
    <a href="hospital_add.php">➕ Add Hospital</a>
    <a href="privacy_dpdp.php">🛡️ Privacy Policy</a>
    <a href="delete_account.php" style="color:#b91c1c;">🗑️ Delete Account</a>
    <a href="logout.php" class="sidebar-logout">🚪 Logout</a>
  </nav>

  <div class="card" style="padding:14px;margin-top:14px;">
    <h3 class="header-title" style="font-size:0.95rem;">🔐 Single-Admin Login Settings</h3>
    <p style="font-size:12px;color:var(--text-muted);margin-bottom:10px;">Only one administrator account exists on this website.</p>
    <form method="post">
      <?= chr_csrf_field() ?>
      <input type="hidden" name="admin_action" value="update_admin_creds">
      <label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px;">Admin Email</label>
      <input class="input" type="email" name="admin_email" value="<?= htmlspecialchars($admin['email']) ?>" required>
      <label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px;">New Password (leave blank to keep current)</label>
      <input class="input" type="password" name="admin_password" placeholder="Optional new strong password">
      <button type="submit" class="btn">Update Admin Credentials</button>
    </form>
  </div>
</aside>

<div class="container">

<div class="topbar">
  <div style="display:flex;align-items:center;gap:12px;">
    <button type="button" class="sidebar-toggle-btn" onclick="toggleAdminSidebar(true)">☰ Menu</button>
    <div class="brand">CHR Admin</div>
  </div>
  <div>
    <span><?=htmlspecialchars($admin['name'])?></span>
  </div>
</div>

<?php if ($msg): ?>
  <div class="msg success" style="margin-top:12px;">✅ <?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
  <div class="msg error" style="margin-top:12px;">❌ <?= htmlspecialchars($err) ?></div>
<?php endif; ?>

<!-- HERO BANNER -->
<div class="hero-banner">
  <div class="hero-content">
    <span class="hero-badge">Admin Portal</span>
    <h1>Grievance &amp; Network Overview</h1>
    <p>Accept and resolve user privacy grievances, manage registered hospitals, and configure future hospital subscription plans.</p>
    <div class="hero-actions">
      <a href="hospital_add.php" class="btn">➕ Add Hospital</a>
    </div>
  </div>
  <div class="hero-media">
    <img src="assets/images/service-care.jpg" alt="Medical Facility">
  </div>
</div>

<!-- GRIEVANCES MANAGEMENT -->
<div class="card" style="margin-top:20px;">
  <h3 class="header-title">🛡️ User Grievances (Accept &amp; Update)</h3>
  <?php if (!$grievances || $grievances->num_rows === 0): ?>
    <p style="color:var(--text-muted);font-size:13.5px;margin-top:8px;">No grievances submitted yet.</p>
  <?php else: ?>
    <div style="display:flex;flex-direction:column;gap:14px;margin-top:12px;">
      <?php while ($g = $grievances->fetch_assoc()): ?>
        <div style="border:1px solid var(--card-border);border-radius:12px;padding:14px;background:#f8fbfc;">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
            <div>
              <strong>#<?= (int)$g['id'] ?> &bull; <?= htmlspecialchars($g['category']) ?></strong>
              <div style="font-size:12.5px;color:var(--text-muted);">
                By: <?= htmlspecialchars($g['submitter_name']) ?> (<?= htmlspecialchars(ucfirst($g['user_role'])) ?><?= $g['submitter_email'] ? ' &bull; ' . htmlspecialchars($g['submitter_email']) : '' ?>)
                &bull; <?= date("d M Y, h:i A", strtotime($g['created_at'])) ?>
              </div>
            </div>
            <span class="badge <?= $g['status'] === 'resolved' ? 'badge-accepted' : 'badge-pending' ?>">
              <?= $g['status'] === 'in_review' ? 'Accepted / In Review' : htmlspecialchars(ucfirst($g['status'])) ?>
            </span>
          </div>

          <p style="font-size:13.5px;color:var(--text-secondary);margin-bottom:10px;">
            <?= nl2br(htmlspecialchars($g['description'])) ?>
          </p>

          <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <?= chr_csrf_field() ?>
            <input type="hidden" name="admin_action" value="update_grievance">
            <input type="hidden" name="grievance_id" value="<?= (int)$g['id'] ?>">
            <select name="status" class="input" style="width:auto;min-width:170px;margin-bottom:0;">
              <option value="open" <?= $g['status'] === 'open' ? 'selected' : '' ?>>Open</option>
              <option value="in_review" <?= $g['status'] === 'in_review' ? 'selected' : '' ?>>Accept (In Review)</option>
              <option value="resolved" <?= $g['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
            </select>
            <input type="text" name="admin_note" class="input" value="<?= htmlspecialchars($g['admin_note'] ?? '') ?>" placeholder="Response / resolution note for user..." style="flex:1;min-width:200px;margin-bottom:0;">
            <button type="submit" class="btn" style="width:auto;padding:9px 16px;">Save Update</button>
          </form>
        </div>
      <?php endwhile; ?>
    </div>
  <?php endif; ?>
</div>

<div style="margin-top:20px;display:flex;gap:16px;flex-wrap:wrap;">

<!-- LEFT COLUMN: FUTURE SUBSCRIPTION SETTINGS -->
<div style="flex:1;min-width:280px;display:flex;flex-direction:column;gap:16px;">
  <div class="card">
    <h3 class="header-title">💳 Future Hospital Subscriptions &amp; Payments</h3>
    <p style="font-size:12.5px;color:var(--text-muted);margin-bottom:10px;">
      Currently <strong><?= $billingSettings['subscriptions_enabled'] === '1' ? 'Enabled' : 'Disabled (Free Access)' ?></strong>. Turn on anytime in the future when you want to charge hospitals.
    </p>
    <form method="post">
      <?= chr_csrf_field() ?>
      <input type="hidden" name="admin_action" value="save_billing_settings">
      <label style="display:flex;align-items:center;gap:8px;font-size:13px;margin-bottom:10px;cursor:pointer;">
        <input type="checkbox" name="subscriptions_enabled" value="1" <?= $billingSettings['subscriptions_enabled'] === '1' ? 'checked' : '' ?>>
        <span>Enable Hospital Subscription Billing</span>
      </label>
      <label style="font-size:12.5px;font-weight:600;display:block;margin-bottom:4px;">Payment Gateway (Future Integration)</label>
      <select name="payment_gateway" class="input">
        <option value="manual" <?= $billingSettings['payment_gateway'] === 'manual' ? 'selected' : '' ?>>Manual / Invoice</option>
        <option value="razorpay" <?= $billingSettings['payment_gateway'] === 'razorpay' ? 'selected' : '' ?>>Razorpay (INR / UPI)</option>
        <option value="stripe" <?= $billingSettings['payment_gateway'] === 'stripe' ? 'selected' : '' ?>>Stripe (Cards)</option>
      </select>
      <button type="submit" class="btn">Save Billing Settings</button>
    </form>

    <hr style="margin:14px 0;">
    <strong style="font-size:13px;">Subscription Plans</strong>
    <?php foreach ($plans as $pl): ?>
      <div class="row" style="padding:7px 0;font-size:12.5px;">
        <div>
          <strong><?= htmlspecialchars($pl['name']) ?></strong>
          <div style="font-size:11.5px;color:var(--text-muted);"><?= htmlspecialchars($pl['features'] ?? '') ?></div>
        </div>
        <span>₹<?= number_format((float)$pl['price_inr'], 0) ?> / <?= (int)$pl['duration_days'] ?>d</span>
      </div>
    <?php endforeach; ?>

    <form method="post" style="margin-top:10px;">
      <?= chr_csrf_field() ?>
      <input type="hidden" name="admin_action" value="add_plan">
      <input class="input" type="text" name="plan_name" placeholder="New plan name" required>
      <div style="display:flex;gap:8px;">
        <input class="input" type="number" step="0.01" name="price_inr" placeholder="Price (INR)" required>
        <input class="input" type="number" name="duration_days" value="30" placeholder="Days" required>
      </div>
      <input class="input" type="text" name="features" placeholder="Plan features summary">
      <button type="submit" class="btn btn-secondary">+ Add Subscription Plan</button>
    </form>
  </div>
</div>

<!-- RIGHT COLUMN: REGISTERED HOSPITALS & SUBSCRIPTION ASSIGNMENT -->
<div style="flex:2;min-width:340px;">
  <div class="card">
    <h3 class="header-title">🏥 Registered Hospitals &amp; Subscription Status</h3>

    <div class="table" style="margin-top:12px;">
      <?php if (!$hospitals || $hospitals->num_rows === 0): ?>
        <div class="row">No hospitals registered yet.</div>
      <?php else: ?>
        <?php while ($h = $hospitals->fetch_assoc()): ?>
          <div style="border-bottom:1px solid var(--card-border);padding:12px 0;">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
              <div>
                <strong><?= htmlspecialchars($h['name']) ?></strong>
                <span class="badge badge-pending" style="margin-left:6px;"><?= htmlspecialchars(ucfirst($h['type'] ?? 'hospital')) ?></span>
                <div style="font-size:12px;color:var(--muted);margin-top:3px;">
                  <?= htmlspecialchars($h['address']) ?> &bull; Joined <?= date("d M Y", strtotime($h['created_at'])) ?>
                </div>
              </div>
              <div style="font-size:12px;text-align:right;">
                Plan: <strong><?= htmlspecialchars($h['plan_name'] ?? 'Free / Trial') ?></strong><br>
                Status: <strong><?= htmlspecialchars(ucfirst($h['sub_status'] ?? 'trial')) ?></strong>
                <?= !empty($h['ends_at']) ? ' &bull; Until ' . htmlspecialchars($h['ends_at']) : '' ?>
              </div>
            </div>

            <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px;align-items:center;">
              <?= chr_csrf_field() ?>
              <input type="hidden" name="admin_action" value="update_hospital_sub">
              <input type="hidden" name="hospital_id" value="<?= (int)$h['id'] ?>">
              <select name="plan_name" class="input" style="width:auto;margin-bottom:0;font-size:12px;padding:6px 8px;">
                <?php foreach ($plans as $pl): ?>
                  <option value="<?= htmlspecialchars($pl['name']) ?>" <?= ($h['plan_name'] ?? '') === $pl['name'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($pl['name']) ?> (₹<?= number_format((float)$pl['price_inr'], 0) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
              <select name="sub_status" class="input" style="width:auto;margin-bottom:0;font-size:12px;padding:6px 8px;">
                <option value="trial" <?= ($h['sub_status'] ?? 'trial') === 'trial' ? 'selected' : '' ?>>Trial</option>
                <option value="active" <?= ($h['sub_status'] ?? '') === 'active' ? 'selected' : '' ?>>Active (Paid)</option>
                <option value="past_due" <?= ($h['sub_status'] ?? '') === 'past_due' ? 'selected' : '' ?>>Past Due</option>
                <option value="cancelled" <?= ($h['sub_status'] ?? '') === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
              </select>
              <input type="number" step="0.01" name="amount" value="<?= htmlspecialchars((string)($h['sub_amount'] ?? '0')) ?>" placeholder="₹ Amount" class="input" style="width:95px;margin-bottom:0;font-size:12px;padding:6px 8px;">
              <input type="date" name="ends_at" value="<?= htmlspecialchars($h['ends_at'] ?? date('Y-m-d', strtotime('+30 days'))) ?>" class="input" style="width:auto;margin-bottom:0;font-size:12px;padding:6px 8px;">
              <input type="text" name="payment_ref" value="<?= htmlspecialchars($h['payment_ref'] ?? '') ?>" placeholder="Txn / Ref ID" class="input" style="width:120px;margin-bottom:0;font-size:12px;padding:6px 8px;">
              <button type="submit" class="btn" style="width:auto;padding:6px 12px;font-size:12px;">Update Sub</button>
            </form>
          </div>
        <?php endwhile; ?>
      <?php endif; ?>
    </div>

  </div>
</div>

</div>

</div>

<script>
function toggleAdminSidebar(open) {
  var sidebar = document.getElementById('adminSidebar');
  var backdrop = document.getElementById('sidebarBackdrop');
  if (!sidebar || !backdrop) return;
  sidebar.classList.toggle('open', !!open);
  backdrop.classList.toggle('open', !!open);
}
</script>
</body>
</html>
