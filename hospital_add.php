<?php
require_once __DIR__ . '/_config.php';
require_once 'validation_helper.php';
require_once __DIR__ . '/_dpdp_helper.php';
ensure_dpdp_schema($mysqli);

$msg = "";
$countryRules = get_country_phone_rules();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();

    $type    = $_POST['type'];
    $name    = trim($_POST['name']);
    $country = $_POST['country'];
    $state   = $_POST['state'];
    $city    = $_POST['city'];
    $country_code = trim($_POST['country_code'] ?? '+91');
    $raw_phone    = trim($_POST['phone'] ?? '');
    $latitude = isset($_POST['latitude']) ? (float)$_POST['latitude'] : NULL;
    $longitude = isset($_POST['longitude']) ? (float)$_POST['longitude'] : NULL;

    // Format time for MySQL TIME column (H:i:s)
    function formatMySQLTime($time, $fallback = '09:00:00') {
        if (empty($time)) return $fallback;
        $ts = strtotime($time);
        return $ts !== false ? date('H:i:s', $ts) : $fallback;
    }

    $open  = formatMySQLTime($_POST['open_time'] ?? '', '09:00:00');
    $close = formatMySQLTime($_POST['close_time'] ?? '', '18:00:00');

    $email   = trim($_POST['email']);
    $password= $_POST['password'];
    $dpdp_consent = !empty($_POST['dpdp_consent']) ? 1 : 0;

    $pwdErr = validate_strong_password($password);
    $phoneRes = validate_country_phone($country_code, $raw_phone);

    if (!$type || !$name || !$country || !$state || !$city || !$raw_phone || !$email || !$password) {
        $msg = "Please fill all fields!";
    } elseif ($pwdErr !== null) {
        $msg = $pwdErr;
    } elseif (!$phoneRes['ok']) {
        $msg = $phoneRes['error'];
    } elseif (!$dpdp_consent) {
        $msg = "Explicit consent under the DPDP Act 2023 is required to register.";
    } else {
        $phone = $phoneRes['formatted'];

        $stmt = $mysqli->prepare("SELECT id FROM hospitals WHERE email=?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $msg = "This email address is already registered!";
        } else {

            $address = "$city, $state, $country";
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $mysqli->prepare("
                INSERT INTO hospitals
                (type, name, address, phone, open_time, close_time, email, password, latitude, longitude, dpdp_consent, dpdp_consent_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
            ");

            $stmt->bind_param("ssssssssdd",
                $type, $name, $address, $phone, $open, $close, $email, $password_hash, $latitude, $longitude
            );

            try {
                if ($stmt->execute()) {
                    $msg = "Registered Successfully! You can now log in.";
                } else {
                    $msg = "Registration failed. Please try again.";
                }
            } catch (Throwable $e) {
                if ($e->getCode() == 1062) {
                    $msg = "This email address is already registered!";
                } else {
                    $msg = "Registration error: " . $e->getMessage();
                }
            }
        }
    }
}
?>

<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Register Hospital / Laboratory</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="assets/images/logo.png">
<link rel="stylesheet" href="assets/css/styles.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous" />
<script src="assets/js/form-validation.js" defer></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous" defer></script>
<script src="assets/js/hospital-add.js" defer></script>
<style>
.card.form {
    max-width: 660px;
}
.time-box, .coord-grid {
    display: flex;
    gap: 12px;
}
.coord-box {
    background: #f8fafc;
    border: 1px solid #d5e8ef;
    border-radius: 14px;
    padding: 16px;
    margin: 14px 0;
}
#miniMap {
    height: 240px;
    width: 100%;
    border-radius: 10px;
    margin-top: 12px;
    border: 1px solid #cbd5e1;
}
.gps-btn {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: #ffffff;
    border: none;
    padding: 8px 15px;
    font-size: 13px;
    font-weight: 600;
    border-radius: 9999px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.2s ease;
}
.gps-btn:hover {
    filter: brightness(1.06);
    transform: translateY(-1px);
}
.quick-badge {
    background: #e6f2f6;
    color: #143947;
    padding: 4px 10px;
    border-radius: 9999px;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    border: 1px solid #cce3ec;
}
.quick-badge:hover {
    background: #d0eaf2;
}
@media (max-width: 600px) {
    .time-box, .coord-grid {
        flex-direction: column;
    }
}
</style>
</head>

<body>

<div class="center" style="min-height:100vh">
<div class="card form">

<div class="logo">
  <img src="assets/images/logo.png" alt="Community Health Record System Logo">
</div>
<h2>Register Hospital / Laboratory</h2>

<?php if($msg): ?>
<div style="background:#d1fae5;color:#065f46;padding:10px;border-radius:8px;text-align:center;">
<?=htmlspecialchars($msg)?>
</div>
<?php endif; ?>

<form method="post" data-validate-auth="1">
<?= chr_csrf_field() ?>

<label>Register As</label>
<select name="type" class="input" required>
    <option value="">Select</option>
    <option value="hospital">Hospital</option>
    <option value="laboratory">Laboratory</option>
</select>

<input class="input" name="name" placeholder="Hospital / Lab Name" required>

<label>Email</label>
<input class="input" name="email" type="email" required>

<label>Password</label>
<input class="input" name="password" type="password" placeholder="Strong Password" data-strong-password="1" required>

<!-- LIVE LOCATION -->
<button type="button" class="btn" id="useLocationBtn">📍 Use My Location</button>

<label>Country</label>
<select name="country" id="country" class="input" required >
    <option value="">Select Country</option>
</select>

<label>State</label>
<select name="state" id="state" class="input" required >
    <option value="">Select State</option>
</select>

<label>City</label>
<select name="city" id="city" class="input" required>
    <option value="">Select City</option>
</select>

<div data-country-phone-group="1">
    <label>Mobile Number (Country Format)</label>
    <div style="display:flex;gap:8px;align-items:flex-start;">
        <select name="country_code" id="country_code" class="input" style="width:44%;margin-bottom:4px;" required>
            <?php foreach ($countryRules as $code => $r): ?>
                <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($r['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <input class="input" name="phone" id="phone" style="width:56%;margin-bottom:4px;" required>
    </div>
    <div class="js-phone-hint" style="font-size:11.5px;color:var(--text-muted);margin-bottom:12px;"></div>
</div>

<!-- OPERATING HOURS (WORKING TIME) -->
<div style="margin-top:14px;background:#f8fafc;padding:14px;border-radius:14px;border:1px solid #d5e8ef;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
        <label style="margin:0;font-weight:700;font-size:13px;color:var(--primary-dark);">🕐 Operating Hours (Working Time)</label>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <span class="quick-badge js-quick-hours" data-open="08:00" data-close="20:00">8 AM - 8 PM</span>
            <span class="quick-badge js-quick-hours" data-open="09:00" data-close="18:00">9 AM - 6 PM</span>
            <span class="quick-badge js-quick-hours" data-open="00:00" data-close="00:00">24/7 Open</span>
        </div>
    </div>
    <div class="time-box">
        <div style="flex:1;">
            <small style="color:var(--text-muted);display:block;margin-bottom:4px;">Opening Time:</small>
            <input type="time" name="open_time" id="open_time" value="00:00" class="input" style="margin-bottom:0;">
        </div>
        <div style="flex:1;">
            <small style="color:var(--text-muted);display:block;margin-bottom:4px;">Closing Time:</small>
            <input type="time" name="close_time" id="close_time" value="00:00" class="input" style="margin-bottom:0;">
        </div>
    </div>
    <small style="color:var(--text-muted);margin-top:8px;display:block;">
        💡 <em>Tip: For 24-hour round-the-clock emergency service, select "24/7 Open" (00:00 - 00:00).</em>
    </small>
</div>

<!--  GPS MAP COORDINATES & LIVE LOCATION -->
<div class="coord-box">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px;">
        <div>
            <strong style="color:var(--primary-dark);font-size:14px;">📍 GPS Map Coordinates</strong>
            <div style="font-size:12px;color:var(--text-muted);">Enables patients to find you on the interactive map &amp; get accurate driving distance</div>
        </div>
        <button type="button" class="gps-btn" id="fetchGpsBtn">🎯 Fetch Live GPS Location
        </button>
    </div>

    <div id="gpsStatusMsg" style="display:none;font-size:12px;padding:8px 12px;border-radius:8px;margin-bottom:10px;"></div>

    <div class="coord-grid">
        <div style="flex:1;">
            <label style="font-size:12.5px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Latitude</label>
            <input type="number" step="any" name="latitude" id="latitude" value="" placeholder="e.g. 23.45608700" class="input" style="margin-bottom:0;">
        </div>
        <div style="flex:1;">
            <label style="font-size:12.5px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Longitude</label>
            <input type="number" step="any" name="longitude" id="longitude" value="" placeholder="e.g. 73.29223000" class="input" style="margin-bottom:0;">
        </div>
    </div>

    <div style="font-size:12px;color:var(--text-secondary);margin-top:10px;">
         🗺️ <em>You can also click anywhere on the map or drag the marker pin to set your exact hospital entrance location:</em>
    </div>

    <div id="miniMap"></div>
</div>

<div style="background:rgba(13,148,136,0.06);border:1px solid rgba(13,148,136,0.22);border-radius:10px;padding:12px;margin:12px 0;font-size:12.5px;line-height:1.5;">
  <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;">
    <input type="checkbox" name="dpdp_consent" value="1" required>
    <span>I confirm our organization will process patient data lawfully in accordance with the <a href="privacy_dpdp.php" target="_blank" style="color:var(--primary);font-weight:600;">Privacy Policy</a> and give explicit consent for facility account registration.</span>
  </label>
</div>

<button class="btn" style="margin-top:10px">Save</button>

<!-- BACK BUTTON -->
<button type="button" class="btn" id="backBtn" style="margin-top:10px;background:#6b7280;">
⬅ Back
</button>

</form>

</div>
</div>

</body>
</html>