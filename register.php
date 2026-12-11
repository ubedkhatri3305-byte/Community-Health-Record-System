<?php
// register.php
require_once __DIR__ . '/api/_private/config.php';
require_once 'validation_helper.php';

// If already logged in
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard_patient.php");
    exit;
}

$err = "";
$countryRules = get_country_phone_rules();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();

    $name         = trim($_POST['name'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $pass         = $_POST['password'] ?? '';
    $country_code = trim($_POST['country_code'] ?? '+91');
    $raw_phone    = trim($_POST['phone'] ?? '');
    $address      = trim($_POST['address'] ?? '');

    $pwdErr = validate_strong_password($pass);
    $phoneRes = validate_country_phone($country_code, $raw_phone);

    if ($name === "" || $email === "" || $pass === "" || $raw_phone === "") {
        $err = "âŒ Please fill all required fields";
    } elseif ($pwdErr !== null) {
        $err = "âŒ " . $pwdErr;
    } elseif (!$phoneRes['ok']) {
        $err = "âŒ " . $phoneRes['error'];
    } else {
        $phone = $phoneRes['formatted'];

        // Check if email already exists
        $chk = $mysqli->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $chk->bind_param("s", $email);
        $chk->execute();
        $chk->store_result();

        if ($chk->num_rows > 0) {
            $err = "âŒ This email is already registered! Please login or use a different email.";
        } else {
            // Hash password
            $password = password_hash($pass, PASSWORD_DEFAULT);

            // Normal registration = PATIENT
            $role = "patient";

            $stmt = $mysqli->prepare(
                "INSERT INTO users (name, email, password, role, phone, address)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );

            if (!$stmt) {
                $err = "Database error: " . $mysqli->error;
            } else {
                $stmt->bind_param(
                    "ssssss",
                    $name,
                    $email,
                    $password,
                    $role,
                    $phone,
                    $address
                );

                try {
                    if ($stmt->execute()) {
                        header("Location: index.php?msg=" . urlencode("âœ… Account created successfully! Please login."));
                        exit;
                    } else {
                        $err = "âŒ Registration failed. Please try again.";
                    }
                } catch (Throwable $e) {
                    if ($e->getCode() == 1062 || str_contains($e->getMessage(), 'Duplicate entry')) {
                        $err = "âŒ This email is already registered! Please login or use a different email.";
                    } else {
                        $err = "âŒ Registration error: " . $e->getMessage();
                    }
                }
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>Patient Registration - CHR</title>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <link rel="icon" type="image/png" href="assets/images/logo.png">
  <link rel="stylesheet" href="assets/css/styles.css">
  <script src="assets/js/form-validation.js" defer></script>
</head>
<body>
  <div class="center" style="min-height:100vh; padding:28px 14px;">
    <div class="card form">
      <div class="logo">
        <img src="assets/images/logo.png" alt="Community Health Record System Logo">
      </div>
      <h2 style="margin-bottom:4px;">Patient Registration</h2>
      <p style="text-align:center;color:var(--text-muted);font-size:13px;margin-bottom:20px;">Join the Community Health Record System</p>

      <?php if(!empty($err)): ?>
        <div class="msg error" style="margin-bottom:16px;">
          <?=htmlspecialchars($err)?>
        </div>
      <?php endif; ?>

      <form method="post" style="margin-top:6px;" data-validate-auth="1">
        <?= chr_csrf_field() ?>
        <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Full Name *</label>
        <input class="input" type="text" name="name" placeholder="John Doe" required />

        <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Email Address *</label>
        <input class="input" type="email" name="email" placeholder="name@example.com" required />

        <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Password *</label>
        <input class="input" type="password" name="password" placeholder="Create strong password" data-strong-password="1" required />

        <div data-country-phone-group="1">
          <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Mobile Number (Country Format) *</label>
          <div style="display:flex;gap:8px;align-items:flex-start;">
            <select name="country_code" class="input" style="width:44%;margin-bottom:4px;" required>
              <?php foreach ($countryRules as $code => $r): ?>
                <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($r['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <input class="input" type="text" name="phone" style="width:56%;margin-bottom:4px;" required />
          </div>
          <div class="js-phone-hint" style="font-size:11.5px;color:var(--text-muted);margin-bottom:12px;"></div>
        </div>

        <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Address</label>
        <textarea class="input" name="address" placeholder="City, State" rows="2"></textarea>

        <button class="btn" type="submit" style="margin-top:8px;">Complete Registration</button>
      </form>

      <div style="border-top:1px solid var(--card-border);margin:20px 0 16px 0;"></div>
      <a class="link" href="index.php" style="margin-top:0;">Already have an account? Sign in &rarr;</a>
    </div>
  </div>
</body>
</html>
