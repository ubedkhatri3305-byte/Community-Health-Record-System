<?php
require_once __DIR__ . '/_config.php';
require_once 'validation_helper.php';
ensure_logged_in();
ensure_role('doctor');
ensure_doctor_pic_schema($mysqli);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$doctor = current_user($mysqli);

$msg = "";
$error = "";

/* ================= SUCCESS MESSAGE ================= */
if (isset($_GET['success'])) {
    $msg = "✅ Profile updated successfully";
}

/* ================= GET PROFILE ================= */
$profile = [
    'address' => '',
    'specialization' => '',
    'qualification' => ''
];

$stmt = $mysqli->prepare("SELECT * FROM doctor_profiles WHERE doctor_id=?");
$stmt->bind_param("i", $doctor['id']);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows > 0) {
    $profile = $res->fetch_assoc();
}

/* ================= UPDATE PROFILE ================= */
if (isset($_POST['update_profile'])) {
    chr_verify_csrf();

    try {

        $name  = trim($_POST['name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);

        $address        = trim($_POST['address']);
        $specialization = trim($_POST['specialization']);
        $qualification  = trim($_POST['qualification']);

        if (!$name || !$email) {
            throw new Exception("Name and Email are required");
        }

        $newPic = upload_doctor_photo($_FILES['profile_pic'] ?? [], 'doc_' . (int)$doctor['id']);
        $picToSave = $newPic ?? ($profile['profile_pic'] ?? null);

        /* USERS TABLE */
        $stmt = $mysqli->prepare("
            UPDATE users SET name=?, email=?, phone=? WHERE id=?
        ");
        $stmt->bind_param("sssi", $name, $email, $phone, $doctor['id']);
        $stmt->execute();

        /* CHECK PROFILE */
        $check = $mysqli->prepare("SELECT doctor_id FROM doctor_profiles WHERE doctor_id=?");
        $check->bind_param("i", $doctor['id']);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {

            /* UPDATE */
            $stmt2 = $mysqli->prepare("
                UPDATE doctor_profiles 
                SET address=?, specialization=?, qualification=?, profile_pic=? 
                WHERE doctor_id=?
            ");
            $stmt2->bind_param("ssssi", $address, $specialization, $qualification, $picToSave, $doctor['id']);
            $stmt2->execute();

        } else {

            /* INSERT */
            $stmt2 = $mysqli->prepare("
                INSERT INTO doctor_profiles 
                (doctor_id, address, specialization, qualification, profile_pic)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt2->bind_param("issss", $doctor['id'], $address, $specialization, $qualification, $picToSave);
            $stmt2->execute();
        }

        /* 🔥 REDIRECT (IMPORTANT) */
        header("Location: edit_doctor_profile.php?success=1");
        exit;

    } catch (Exception $e) {
        $error = "❌ " . $e->getMessage();
    }
}

/* ================= CHANGE PASSWORD ================= */
if (isset($_POST['change_password'])) {
    chr_verify_csrf();

    try {

        $old = $_POST['old_password'];
        $new = $_POST['new_password'];
        $con = $_POST['confirm_password'];

        $stmt = $mysqli->prepare("SELECT password FROM users WHERE id=?");
        $stmt->bind_param("i", $doctor['id']);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!password_verify($old, $row['password'])) {
            throw new Exception("Old password incorrect");
        }

        if ($new !== $con) {
            throw new Exception("Passwords do not match");
        }

        if ($pwdErr = validate_strong_password($new)) {
            throw new Exception($pwdErr);
        }

        $hash = password_hash($new, PASSWORD_DEFAULT);

        $stmt = $mysqli->prepare("UPDATE users SET password=? WHERE id=?");
        $stmt->bind_param("si", $hash, $doctor['id']);
        $stmt->execute();

        bump_session_version($mysqli, (int)$doctor['id'], 'doctor');
        $_SESSION['session_version'] = (int)($_SESSION['session_version'] ?? 1) + 1;

        $msg = "? Password updated";

    } catch (Exception $e) {
        $error = "❌ " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Doctor Profile - CHR</title>
<link rel="stylesheet" href="assets/css/styles.css">
<script src="assets/js/form-validation.js" defer></script>
</head>

<body>

<div class="container">

<div class="topbar">
  <h3>👨‍⚕️ Doctor Profile</h3>
  <div>
    <a href="dashboard_doctor.php">Dashboard</a> |
    <a href="logout.php">Logout</a>
  </div>
</div>

<div class="card">

<h2>Edit Profile</h2>

<?php if($msg): ?>
<div class="msg success"><?= $msg ?></div>
<?php endif; ?>

<?php if($error): ?>
<div class="msg error"><?= $error ?></div>
<?php endif; ?>

<?php $curPic = !empty($profile['profile_pic']) ? $profile['profile_pic'] : 'assets/images/logo.png'; ?>
<form method="post" enctype="multipart/form-data">
<?= chr_csrf_field() ?>

<div style="display:flex;align-items:center;gap:14px;margin-bottom:16px;">
    <img id="editDocPicPreview" src="<?= htmlspecialchars($curPic) ?>" alt="Doctor Photo" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:2px solid #bfe3ed;box-shadow:var(--shadow-sm);">
    <div style="flex:1;">
        <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Profile Photo</label>
        <input class="input" type="file" name="profile_pic" accept="image/*" style="margin-bottom:0;" onchange="if(this.files&&this.files[0]){document.getElementById('editDocPicPreview').src=URL.createObjectURL(this.files[0]);}">
    </div>
</div>

<input class="input" name="name" value="<?= htmlspecialchars($doctor['name']) ?>" placeholder="Full Name" required>

<input class="input" name="email" value="<?= htmlspecialchars($doctor['email']) ?>" placeholder="Email" required>

<input class="input" name="phone" value="<?= htmlspecialchars($doctor['phone'] ?? '') ?>" placeholder="Phone">

<input class="input" name="specialization" value="<?= htmlspecialchars($profile['specialization']) ?>" placeholder="Specialization">

<input class="input" name="qualification" value="<?= htmlspecialchars($profile['qualification']) ?>" placeholder="Qualification">

<textarea class="input" name="address" placeholder="Address"><?= htmlspecialchars($profile['address']) ?></textarea>

<button class="btn" name="update_profile">Update Profile</button>

</form>

<hr>

<h3>Change Password</h3>

<form method="post">
<?= chr_csrf_field() ?>

<input class="input" type="password" name="old_password" placeholder="Old Password" required>

<input class="input" type="password" name="new_password" placeholder="New Strong Password" data-strong-password="1" required>

<input class="input" type="password" name="confirm_password" placeholder="Confirm Password" required>

<button class="btn" name="change_password">Change Password</button>

</form>

<hr>

<h3>🌐 Language Preference</h3>
<select class="input" data-chr-lang-select="1" aria-label="Select Language">
  <option value="en">English</option>
  <option value="hi">हिन्दी (Hindi)</option>
  <option value="gu">ગુજરાતી (Gujarati)</option>
</select>

</div>
</div>

</body>
</html>