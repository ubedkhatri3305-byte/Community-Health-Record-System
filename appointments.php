<?php
require_once __DIR__ . '/api/_private/config.php';
require_once 'token_helper.php';
require_once 'validation_helper.php';
ensure_logged_in();
ensure_role('patient');
ensure_token_schema($mysqli);
ensure_doctor_pic_schema($mysqli);

$user = current_user($mysqli);
$msg = "";

/* ================= LOCATION ================= */
$lat = isset($_GET['lat']) ? (float)$_GET['lat'] : 0;
$lng = isset($_GET['lng']) ? (float)$_GET['lng'] : 0;

/* ================= DOCTOR LEAVES ================= */
$doctorLeaves = [];
$res = $mysqli->query("SELECT doctor_id, leave_date FROM doctor_leaves");

while ($row = $res->fetch_assoc()) {
    $doctorLeaves[$row['doctor_id']][] = $row['leave_date'];
}

/* ================= SAVE APPOINTMENT ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();

    $doctor_id   = (int)($_POST['doctor_id'] ?? 0);
    $hospital_id = (int)($_POST['hospital_id'] ?? 0);
    $date        = !empty($_POST['appt_date']) ? $_POST['appt_date'] : date('Y-m-d');
    $reason      = trim($_POST['reason'] ?? '');
    $time        = '00:00:00'; // Token-wise booking (no fixed time slot)

    try {
        /* âŒ CHECK DOCTOR LEAVE */
        $checkLeave = $mysqli->prepare("
            SELECT 1 FROM doctor_leaves 
            WHERE doctor_id=? AND leave_date=?
        ");
        $checkLeave->bind_param("is", $doctor_id, $date);
        $checkLeave->execute();
        $checkLeave->store_result();

        if ($checkLeave->num_rows > 0) {
            $msg = "âŒ Doctor is on leave. Please select another date.";
        } else {
            $stmt = $mysqli->prepare("
                INSERT INTO appointments 
                (patient_id, doctor_id, appt_date, appt_time, reason, status)
                VALUES (?, ?, ?, ?, ?, 'pending')
            ");
            $stmt->bind_param("iisss",
                $user['id'], $doctor_id, $date, $time, $reason
            );
            $stmt->execute();

            $docMsg = "ðŸ“… New appointment request from " . ($user['name'] ?? 'Patient') . " for $date" . ($reason ? " (Reason: $reason)" : "") . ".";
            $docNotif = $mysqli->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
            if ($docNotif) {
                $docNotif->bind_param("is", $doctor_id, $docMsg);
                $docNotif->execute();
            }

            $msg = "âœ… Appointment Requested! Your Token Number will be sent via notification once the doctor accepts.";
        }
    } catch (Throwable $e) {
        $msg = "âŒ Error requesting appointment: " . $e->getMessage();
    }
}

/* ================= HOSPITAL QUERY ================= */
if ($lat && $lng) {

    $sql = "
    SELECT 
        id, name, city, open_time, close_time,
        CASE 
            WHEN (open_time = '00:00:00' AND close_time = '00:00:00') OR open_time = close_time OR (open_time IS NULL AND close_time IS NULL) THEN 1
            WHEN open_time < close_time THEN (TIME(NOW()) >= open_time AND TIME(NOW()) <= close_time)
            ELSE (TIME(NOW()) >= open_time OR TIME(NOW()) <= close_time)
        END AS is_open,

        ROUND(
            6371 * acos(
                cos(radians(?)) *
                cos(radians(latitude)) *
                cos(radians(longitude) - radians(?)) +
                sin(radians(?)) *
                sin(radians(latitude))
            ), 2
        ) AS distance

    FROM hospitals
    WHERE LOWER(type)='hospital'
    ORDER BY distance ASC
    ";

    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("ddd", $lat, $lng, $lat);
    $stmt->execute();
    $hospitals = $stmt->get_result();

} else {

    $hospitals = $mysqli->query("
        SELECT 
            id, name, city, open_time, close_time,
            CASE 
                WHEN (open_time = '00:00:00' AND close_time = '00:00:00') OR open_time = close_time OR (open_time IS NULL AND close_time IS NULL) THEN 1
                WHEN open_time < close_time THEN (TIME(NOW()) >= open_time AND TIME(NOW()) <= close_time)
                ELSE (TIME(NOW()) >= open_time OR TIME(NOW()) <= close_time)
            END AS is_open
        FROM hospitals
        WHERE LOWER(type)='hospital'
        ORDER BY name
    ");
}

/* ================= DOCTORS ================= */
$doctors = $mysqli->query("
    SELECT
        u.id,
        u.name,
        u.hospital_id,
        COALESCE(NULLIF(dp.specialization, ''), u.specialization, 'General Physician') AS specialization,
        COALESCE(dp.qualification, '') AS qualification,
        COALESCE(NULLIF(dp.profile_pic, ''), 'assets/images/logo.png') AS profile_pic
    FROM users u
    LEFT JOIN doctor_profiles dp ON dp.doctor_id = u.id
    WHERE u.role = 'doctor'
    ORDER BY u.name ASC
");
$doctorRows = [];
while ($d = $doctors->fetch_assoc()) {
    $doctorRows[] = $d;
}
?>

<!doctype html>
<html>
<head>
<title>Book Appointment</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" type="image/png" href="assets/images/logo.png">
<link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>

<div class="container">

<div class="topbar">
<div class="brand">CHR</div>
<div>
<a href="dashboard_patient.php">Dashboard</a>
<a href="logout.php">Logout</a>
</div>
</div>

<div class="card form" style="margin-top:20px;">
<div class="logo">
    <img src="assets/images/logo.png" alt="CHR Logo">
</div>
<h2>Book Appointment</h2>

<?php if($msg): ?>
<div style="background:#ecfeff;color:#0369a1;padding:10px;border-radius:8px;text-align:center;">
<?= htmlspecialchars($msg) ?>
</div>
<?php endif; ?>

<form method="post">
<?= chr_csrf_field() ?>

<!-- ðŸ” SEARCH -->
<label>Search Hospital (Type name or city)</label>

<input type="text" id="hospital_input" class="input" placeholder="Type hospital or city...">

<div id="hospital_list"
style="border:1px solid #ccc;border-radius:8px;max-height:200px;overflow-y:auto;display:none;background:#fff;">

<?php while($h = $hospitals->fetch_assoc()): ?>
<div class="hospital-item"
     data-id="<?= $h['id'] ?>"
     data-name="<?= strtolower($h['name']) ?>"
     data-city="<?= strtolower($h['city']) ?>"
     style="padding:8px;cursor:pointer;border-bottom:1px solid #eee;display:flex;justify-content:space-between;align-items:center;">

<div style="flex:1;">
<?= $h['name'] ?> (<?= $h['city'] ?>)

<?php if(isset($h['distance'])): ?>
 - <?= $h['distance'] ?> km
<?php endif; ?>

<br>
<small>
<?php if($h['is_open']): ?>
ðŸŸ¢ OPEN (<?= substr($h['open_time'],0,5) ?> - <?= substr($h['close_time'],0,5) ?>)
<?php else: ?>
ðŸ”´ CLOSED (<?= substr($h['open_time'],0,5) ?> - <?= substr($h['close_time'],0,5) ?>)
<?php endif; ?>
</small>
</div>

<a href="hospital_map.php?id=<?= $h['id'] ?>" 
   target="_blank"
   style="padding:5px 10px;background:#10b981;color:white;border-radius:4px;text-decoration:none;font-size:12px;margin-left:8px;"
   onclick="event.stopPropagation();">
ðŸ“ Map
</a>

</div>
<?php endwhile; ?>

</div>

<input type="hidden" name="hospital_id" id="hospital_id">

<!-- ï¿½ VIEW HOSPITAL LOCATION -->
<button type="button" id="view_location_btn" 
        style="display:none;margin-top:10px;background:#10b981;"
        onclick="viewHospitalLocation()">
ðŸ“ View Selected Hospital Location
</button>

<!-- ï¿½ðŸ‘¨â€âš•ï¸ DOCTOR -->
<!-- DOCTOR SWIPE CAROUSEL & SELECT -->
<div class="doc-carousel-wrap" id="doctor_carousel_wrap" style="display:none;">
    <div class="doc-carousel-header">
        <label style="margin:0;font-weight:700;font-size:13px;color:var(--primary-dark);">Swipe &amp; Select Doctor</label>
        <div class="doc-carousel-nav">
            <button type="button" class="doc-nav-btn" onclick="scrollDocCarousel(-190)" aria-label="Previous doctor">â€¹</button>
            <button type="button" class="doc-nav-btn" onclick="scrollDocCarousel(190)" aria-label="Next doctor">â€º</button>
        </div>
    </div>
    <div class="doc-carousel" id="doctor_carousel">
        <?php foreach ($doctorRows as $d): ?>
        <div class="doc-swipe-card"
             data-id="<?= (int)$d['id'] ?>"
             data-hospital="<?= (int)$d['hospital_id'] ?>"
             onclick="selectDoctorCard(<?= (int)$d['id'] ?>)">
            <img src="<?= htmlspecialchars($d['profile_pic']) ?>" alt="Dr. <?= htmlspecialchars($d['name']) ?>">
            <div class="doc-swipe-name">Dr. <?= htmlspecialchars($d['name']) ?></div>
            <div class="doc-swipe-spec">
                <?= htmlspecialchars($d['specialization']) ?>
                <?php if (!empty($d['qualification'])): ?>
                    <br><?= htmlspecialchars($d['qualification']) ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <div id="no_docs_msg" style="display:none;font-size:13px;color:var(--text-muted);padding:8px 0;">No doctors registered for this hospital yet.</div>
</div>

<label>Doctor</label>
<select name="doctor_id" id="doctor_select" class="input" required>
<option value="">Select Doctor</option>

<?php foreach ($doctorRows as $d): ?>
<option 
    value="<?= (int)$d['id'] ?>" 
    data-hospital="<?= (int)$d['hospital_id'] ?>"
    data-leaves='<?= json_encode($doctorLeaves[$d['id']] ?? []) ?>'
>
Dr. <?= htmlspecialchars($d['name']) ?> (<?= htmlspecialchars($d['specialization']) ?>)
</option>
<?php endforeach; ?>

</select>

<label>Date</label>
<input type="date" name="appt_date" class="input" min="<?= date('Y-m-d') ?>" required>

<div id="leave_msg" style="color:red;font-size:13px;"></div>

<div style="background:var(--primary-light);border:1px solid #bfe3ed;color:var(--primary-dark);padding:10px 14px;border-radius:var(--radius);font-size:13px;margin-bottom:14px;">
  ðŸŽ« <strong>Token-Wise Queue:</strong> No fixed time slot needed. Once accepted, you will receive your <strong>Token Number</strong> via notification and can track the live running token on your dashboard.
</div>

<textarea name="reason" class="input" rows="3" placeholder="Reason"></textarea>

<button class="btn" style="margin-top:10px;">Book Appointment</button>

</form>

<a href="dashboard_patient.php" class="link">Back</a>

</div>
</div>

<script>
/* ðŸ“ LOCATION PERMISSION */
if (navigator.geolocation && !window.location.search.includes("lat")) {

    navigator.geolocation.getCurrentPosition(
        function(pos) {
            let lat = pos.coords.latitude;
            let lng = pos.coords.longitude;
            window.location.href = "?lat=" + lat + "&lng=" + lng;
        },
        function() {
            console.log("Location denied");
        }
    );
}

/* ðŸ” SEARCH */
const input = document.getElementById("hospital_input");
const list = document.getElementById("hospital_list");
const items = document.querySelectorAll(".hospital-item");
const hidden = document.getElementById("hospital_id");

input.addEventListener("focus", () => list.style.display = "block");

input.addEventListener("keyup", function () {
    let val = this.value.toLowerCase();
    list.style.display = "block";

    items.forEach(item => {
        let name = item.dataset.name;
        let city = item.dataset.city;

        item.style.display =
            (name.includes(val) || city.includes(val)) ? "block" : "none";
    });
});

/* SELECT */
items.forEach(item => {
    item.addEventListener("click", function () {
        input.value = this.innerText.split('\n')[0]; // Get first line only
        hidden.value = this.dataset.id;
        list.style.display = "none";
        filterDoctors(this.dataset.id);
        
        // Show view location button
        document.getElementById("view_location_btn").style.display = "block";
    });
});

/* ðŸ“ VIEW HOSPITAL LOCATION */
function viewHospitalLocation() {
    let hospitalId = document.getElementById("hospital_id").value;
    if (hospitalId) {
        window.open("hospital_map.php?id=" + hospitalId, "_blank");
    } else {
        alert("âŒ Please select a hospital first!");
    }
}

/* FILTER DOCTORS & SWIPE CAROUSEL */
function filterDoctors(hid) {
    let selectEl = document.getElementById("doctor_select");
    let options = selectEl.options;
    selectEl.value = "";

    for (let i = 0; i < options.length; i++) {
        let hospital = options[i].dataset.hospital;
        options[i].style.display = (!hospital || hospital == hid) ? "" : "none";
    }

    const wrap = document.getElementById("doctor_carousel_wrap");
    const cards = document.querySelectorAll(".doc-swipe-card");
    const noDocs = document.getElementById("no_docs_msg");
    let visibleCount = 0;

    cards.forEach(card => {
        card.classList.remove("selected");
        if (card.dataset.hospital == hid) {
            card.style.display = "block";
            visibleCount++;
        } else {
            card.style.display = "none";
        }
    });

    if (wrap) {
        wrap.style.display = hid ? "block" : "none";
    }
    if (noDocs) {
        noDocs.style.display = (hid && visibleCount === 0) ? "block" : "none";
    }
}

function selectDoctorCard(docId) {
    const selectEl = document.getElementById("doctor_select");
    selectEl.value = String(docId);
    document.querySelectorAll(".doc-swipe-card").forEach(card => {
        card.classList.toggle("selected", card.dataset.id == String(docId));
    });
    checkDoctorLeave();
}

function scrollDocCarousel(offset) {
    const el = document.getElementById("doctor_carousel");
    if (el) el.scrollBy({ left: offset, behavior: "smooth" });
}

/* âŒ LEAVE CHECK */
const doctorSelect = document.getElementById("doctor_select");
const dateInput = document.querySelector("input[name='appt_date']");
const msg = document.getElementById("leave_msg");
const btn = document.querySelector(".btn");

function checkDoctorLeave() {
    let opt = doctorSelect.options[doctorSelect.selectedIndex];
    if (!opt || !opt.dataset.leaves) return;

    let leaves = JSON.parse(opt.dataset.leaves);
    let date = dateInput.value;

    if (date && leaves.includes(date)) {
        msg.innerHTML = "âŒ Doctor is on leave. Choose another date.";
        btn.disabled = true;
    } else {
        msg.innerHTML = "";
        btn.disabled = false;
    }
}

doctorSelect.addEventListener("change", function () {
    document.querySelectorAll(".doc-swipe-card").forEach(card => {
        card.classList.toggle("selected", card.dataset.id == String(doctorSelect.value));
    });
    checkDoctorLeave();
});
dateInput.addEventListener("change", checkDoctorLeave);
</script>

</body>
</html>