<?php
require_once __DIR__ . '/api/_private/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: index.php");
    exit;
}

$patient_id = $_SESSION['user_id'];
$msg = "";

/* ================= LOCATION ================= */
$lat = isset($_GET['lat']) ? (float)$_GET['lat'] : 0.0;
$lng = isset($_GET['lng']) ? (float)$_GET['lng'] : 0.0;

/* ================= FETCH LABS ================= */
if ($lat != 0.0 && $lng != 0.0) {

    $sql = "
    SELECT id, name, city,

    ROUND(
        6371 * acos(
            cos(radians(?)) *
            cos(radians(COALESCE(latitude, 0))) *
            cos(radians(COALESCE(longitude, 0)) - radians(?)) +
            sin(radians(?)) *
            sin(radians(COALESCE(latitude, 0)))
        ), 2
    ) AS distance

    FROM hospitals
    WHERE type='laboratory'
    ORDER BY distance ASC
    ";

    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("ddd", $lat, $lng, $lat);

} else {

    $sql = "
    SELECT id, name, city
    FROM hospitals
    WHERE type='laboratory'
    ORDER BY name ASC
    ";

    $stmt = $mysqli->prepare($sql);
}

$stmt->execute();
$result = $stmt->get_result();

/* convert to array */
$labs = [];
while($row = $result->fetch_assoc()){
    $labs[] = $row;
}

/* ================= BOOK ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();

    $lab_id = (int)($_POST['lab_id'] ?? 0);
    $test = trim($_POST['test_name'] ?? '');
    $date = !empty($_POST['appointment_date']) ? $_POST['appointment_date'] : date('Y-m-d');

    if (!$lab_id || !$test) {
        $msg = "âŒ Please select lab and fill all fields!";
    } else {
        try {
            $stmt = $mysqli->prepare("
                INSERT INTO lab_appointments 
                (patient_id, lab_id, test_name, appointment_date)
                VALUES (?, ?, ?, ?)
            ");

            $stmt->bind_param("iiss", $patient_id, $lab_id, $test, $date);

            if ($stmt->execute()) {
                $ptRow = current_user($mysqli);
                $ptName = $ptRow['name'] ?? 'Patient';
                $labMsg = "ðŸ§ª New lab test booking ($test) from $ptName for $date.";
                $labNotif = $mysqli->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                if ($labNotif) {
                    $labNotif->bind_param("is", $lab_id, $labMsg);
                    $labNotif->execute();
                }
                $msg = "âœ… Lab appointment booked successfully!";
            } else {
                $msg = "âŒ Error booking appointment!";
            }
        } catch (Throwable $e) {
            $msg = "âŒ Booking error: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/styles.css">
<title>Lab Booking</title>

<style>
.dropdown-list{
    border:1px solid #ddd;
    max-height:220px;
    overflow-y:auto;
    background:white;
    position:absolute;
    width:100%;
    z-index:1000;
    border-radius:8px;
}
.dropdown-item{
    padding:10px;
    cursor:pointer;
    border-bottom:1px solid #eee;
}
.dropdown-item:hover{
    background:#f1f5f9;
}
.loc-btn{
    margin-bottom:10px;
    background:#10b981;
}
</style>
<link rel="icon" type="image/png" href="assets/images/logo.png">
</head>
<body>

<div class="center" style="min-height:100vh">
<div class="card form">

<div class="logo">
    <img src="assets/images/logo.png" alt="Community Health Record System Logo">
</div>
<h2>Book Lab Test</h2>

<?php if($msg): ?>
<div style="background:#ecfdf5;color:#065f46;padding:10px;border-radius:8px;text-align:center;margin-bottom:10px;">
<?= htmlspecialchars($msg) ?>
</div>
<?php endif; ?>

<!-- ðŸ“ LOCATION BUTTON -->
<button type="button" class="btn loc-btn" onclick="getLocation()">
ðŸ“ Use My Location
</button>

<form method="post">
<?= chr_csrf_field() ?>

<!-- ðŸ” SEARCH BOX -->
<div style="position:relative;">
<input type="text" id="lab_search" class="input"
placeholder="Search Laboratory or City"
onclick="showAllLabs()">

<div id="dropdown" class="dropdown-list" style="display:none;"></div>
</div>

<input type="hidden" name="lab_id" id="lab_id">

<input class="input" name="test_name" placeholder="Test Name" required>
<input class="input" type="date" name="appointment_date" required>

<button class="btn">Book Appointment</button>

</form>

<hr>
<a class="link" href="dashboard_patient.php">â¬… Back to Dashboard</a>

</div>
</div>

<script>
let labs = <?= json_encode($labs) ?>;

let input = document.getElementById("lab_search");
let dropdown = document.getElementById("dropdown");

/* ðŸ”¥ SHOW ALL LABS WHEN CLICK */
function showAllLabs(){
    renderLabs(labs);
}

/* ðŸ” SEARCH FILTER */
input.addEventListener("keyup", function(){

    let val = this.value.toLowerCase();

    let filtered = labs.filter(l =>
        l.name.toLowerCase().includes(val) ||
        (l.city && l.city.toLowerCase().includes(val))
    );

    renderLabs(filtered);
});

/* ðŸ”„ RENDER DROPDOWN */
function renderLabs(list){

    dropdown.innerHTML = "";

    if(list.length === 0){
        dropdown.style.display = "none";
        return;
    }

    dropdown.style.display = "block";

    list.forEach(lab => {

        let div = document.createElement("div");
        div.classList.add("dropdown-item");

        div.innerHTML = `
            <b>${lab.name}</b><br>
            <small>ðŸ“ ${lab.city ?? 'N/A'}</small>
            ${lab.distance ? `<br><small>ðŸ“ ${lab.distance} km</small>` : ''}
        `;

        div.onclick = function(){
            input.value = lab.name + " (" + (lab.city ?? '') + ")";
            document.getElementById("lab_id").value = lab.id;
            dropdown.style.display = "none";
        };

        dropdown.appendChild(div);
    });
}

/* CLOSE DROPDOWN */
document.addEventListener("click", function(e){
    if(!input.contains(e.target)){
        dropdown.style.display = "none";
    }
});

/* ðŸ“ LOCATION */
function getLocation(){

    if (!navigator.geolocation) {
        alert("Geolocation not supported");
        return;
    }

    navigator.geolocation.getCurrentPosition(
        function(pos){

            let lat = pos.coords.latitude;
            let lng = pos.coords.longitude;

            let url = new URL(window.location.href);
            url.searchParams.set("lat", lat);
            url.searchParams.set("lng", lng);

            window.location.href = url.toString();
        },
        function(){
            alert("âŒ Location permission denied");
        }
    );
}
</script>

</body>
</html>