<?php
require_once __DIR__ . '/_config.php';
require_once 'validation_helper.php';
require_once __DIR__ . '/_dpdp_helper.php';
ensure_doctor_pic_schema($mysqli);
ensure_dpdp_schema($mysqli);

$error = "";
$countryRules = get_country_phone_rules();

/* 🔒 Only hospital can register doctor */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hospital') {
    header("Location: index.php");
    exit;
}

$hospital_id = $_SESSION['user_id'];

/* GET HOSPITAL NAME */
$hospital = $mysqli->prepare("SELECT name FROM hospitals WHERE id=?");
$hospital->bind_param("i", $hospital_id);
$hospital->execute();
$hospitalData = $hospital->get_result()->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();

    $name  = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $country_code = trim($_POST['country_code'] ?? '+91');
    $raw_phone    = trim($_POST['phone'] ?? '');
    $spec  = trim($_POST['specialization'] ?? '');
    $qualification = trim($_POST['qualification'] ?? '');
    $loc   = trim($_POST['location'] ?? '');
    $dpdp_consent = !empty($_POST['dpdp_consent']) ? 1 : 0;

    $pwdErr = validate_strong_password($password);
    $phoneRes = validate_country_phone($country_code, $raw_phone);

    if (empty($name) || empty($email) || empty($password) || empty($raw_phone)) {
        $error = "❌ Please fill all required fields!";
    } elseif ($pwdErr !== null) {
        $error = "❌ " . $pwdErr;
    } elseif (!$phoneRes['ok']) {
        $error = "❌ " . $phoneRes['error'];
    } elseif (!$dpdp_consent) {
        $error = "❌ Explicit consent under the DPDP Act 2023 is required.";
    } else {
        $phone = $phoneRes['formatted'];
        $pass  = password_hash($password, PASSWORD_DEFAULT);
        try {
            $profile_pic = upload_doctor_photo($_FILES['profile_pic'] ?? [], 'doc');

            /* CHECK EMAIL */
            $chk = $mysqli->prepare("SELECT id FROM users WHERE email=? LIMIT 1");
            $chk->bind_param("s", $email);
            $chk->execute();
            $chk->store_result();

            if ($chk->num_rows > 0) {
                $error = "❌ Email already exists!";
            } else {
                /* INSERT DOCTOR INTO USERS */
                $stmt = $mysqli->prepare("
                    INSERT INTO users
                    (name, email, password, role, phone, specialization, location, hospital_id, dpdp_consent, dpdp_consent_at, dpdp_consent_version)
                    VALUES (?, ?, ?, 'doctor', ?, ?, ?, ?, 1, NOW(), '2023-v1')
                ");

                $stmt->bind_param(
                    "ssssssi",
                    $name,
                    $email,
                    $pass,
                    $phone,
                    $spec,
                    $loc,
                    $hospital_id
                );

                if ($stmt->execute()) {
                    $new_doc_id = $stmt->insert_id;

                    /* INSERT INTO DOCTOR PROFILES */
                    $stmt_prof = $mysqli->prepare("
                        INSERT INTO doctor_profiles (doctor_id, specialization, qualification, address, profile_pic)
                        VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            specialization=VALUES(specialization),
                            qualification=VALUES(qualification),
                            profile_pic=COALESCE(VALUES(profile_pic), profile_pic)
                    ");
                    $stmt_prof->bind_param("issss", $new_doc_id, $spec, $qualification, $loc, $profile_pic);
                    $stmt_prof->execute();

                    // Update qualification in users table if column exists
                    $qUpd = @$mysqli->prepare("UPDATE users SET qualification = ? WHERE id = ?");
                    if ($qUpd) {
                        $qUpd->bind_param("si", $qualification, $new_doc_id);
                        $qUpd->execute();
                    }

                    header("Location: hospital_dashboard.php");
                    exit;
                } else {
                    $error = "❌ Error registering doctor!";
                }
            }
        } catch (Throwable $e) {
            if ($e->getCode() == 1062 || str_contains($e->getMessage(), 'Duplicate entry')) {
                $error = "❌ Email already exists!";
            } else {
                $error = "❌ Registration error: " . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Register Doctor</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="assets/images/logo.png">
<link rel="stylesheet" href="assets/css/styles.css">
<script src="assets/js/form-validation.js" defer></script>
</head>

<body>

<div class="center" style="min-height:100vh">
<div class="card form">

<div class="logo">
    <img src="assets/images/logo.png" alt="Community Health Record System Logo">
</div>
<h2>Doctor Registration</h2>

<?php if($error): ?>
<div style="background:#fdecea;color:#b91c1c;padding:10px;border-radius:8px;text-align:center;margin-bottom:10px;">
<?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" data-validate-auth="1">
<?= chr_csrf_field() ?>

<label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:5px;">Doctor Profile Photo</label>
<div style="display:flex;align-items:center;gap:12px;margin-bottom:14px;">
    <img id="docPicPreview" src="assets/images/logo.png" alt="Doctor Preview" style="width:58px;height:58px;border-radius:50%;object-fit:cover;border:2px solid #bfe3ed;">
    <input class="input" type="file" name="profile_pic" accept="image/*" style="margin-bottom:0;" onchange="if(this.files&&this.files[0]){document.getElementById('docPicPreview').src=URL.createObjectURL(this.files[0]);}">
</div>

<input class="input" name="name" placeholder="Full Name" required>

<input class="input" type="email" name="email" placeholder="Email" required>

<input class="input" type="password" name="password" placeholder="Strong Password" data-strong-password="1" required>

<div data-country-phone-group="1">
    <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:5px;">Mobile Number (Country Format) *</label>
    <div style="display:flex;gap:8px;align-items:flex-start;">
        <select name="country_code" class="input" style="width:44%;margin-bottom:4px;" required>
            <?php foreach ($countryRules as $code => $r): ?>
                <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($r['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <input class="input" type="text" name="phone" style="width:56%;margin-bottom:4px;" required>
    </div>
    <div class="js-phone-hint" style="font-size:11.5px;color:var(--text-muted);margin-bottom:12px;"></div>
</div>

<input class="input" name="specialization" placeholder="Specialization" required>

<!-- ✅ NEW FIELD -->
<input class="input" name="qualification" placeholder="Qualification (MBBS, MD, etc)" required>

<input class="input" name="location" placeholder="Location" required>

<!-- Hospital name (readonly) -->
<input class="input" value="Hospital: <?= htmlspecialchars($hospitalData['name']) ?>" disabled>

<div style="background:rgba(13,148,136,0.06);border:1px solid rgba(13,148,136,0.22);border-radius:10px;padding:12px;margin:8px 0 12px 0;font-size:12.5px;line-height:1.5;">
  <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;">
    <input type="checkbox" name="dpdp_consent" value="1" required>
    <span>I confirm explicit consent for doctor profile processing and compliance with the <a href="privacy_dpdp.php" target="_blank" style="color:var(--primary);font-weight:600;">DPDP Act 2023 Privacy Notice</a>.</span>
  </label>
</div>

<button class="btn" type="submit">Register Doctor</button>

</form>

<hr style="margin:14px 0">

<a class="link" href="hospital_dashboard.php">⬅ Back to Dashboard</a>

</div>
</div>

</body>
</html>