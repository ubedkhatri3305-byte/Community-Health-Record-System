<?php
require_once __DIR__ . '/private/config.php';
require_once 'validation_helper.php';

$msg = "";
$countryRules = get_country_phone_rules();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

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

    $pwdErr = validate_strong_password($password);
    $phoneRes = validate_country_phone($country_code, $raw_phone);

    if (!$type || !$name || !$country || !$state || !$city || !$raw_phone || !$email || !$password) {
        $msg = "âŒ Please fill all fields!";
    } elseif ($pwdErr !== null) {
        $msg = "âŒ " . $pwdErr;
    } elseif (!$phoneRes['ok']) {
        $msg = "âŒ " . $phoneRes['error'];
    } else {
        $phone = $phoneRes['formatted'];

        $stmt = $mysqli->prepare("SELECT id FROM hospitals WHERE email=?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $msg = "âŒ This email address is already registered!";
        } else {

            $address = "$city, $state, $country";
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $mysqli->prepare("
                INSERT INTO hospitals
                (type, name, address, phone, open_time, close_time, email, password, latitude, longitude)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param("ssssssssdd",
                $type, $name, $address, $phone, $open, $close, $email, $password_hash, $latitude, $longitude
            );

            try {
                if ($stmt->execute()) {
                    $msg = "âœ… Registered Successfully! You can now log in.";
                } else {
                    $msg = "âŒ Registration failed. Please try again.";
                }
            } catch (Throwable $e) {
                if ($e->getCode() == 1062) {
                    $msg = "âŒ This email address is already registered!";
                } else {
                    $msg = "âŒ Registration error: " . $e->getMessage();
                }
            }
        }
    }
}
?>

<!doctype html>
<html>
<head>
<title>Register Hospital / Laboratory</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/styles.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="assets/js/form-validation.js" defer></script>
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

<h2>Register Hospital / Laboratory</h2>

<?php if($msg): ?>
<div style="background:#d1fae5;color:#065f46;padding:10px;border-radius:8px;text-align:center;">
<?=htmlspecialchars($msg)?>
</div>
<?php endif; ?>

<form method="post" data-validate-auth="1">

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
<button type="button" class="btn" onclick="getLocation()">ðŸ“ Use My Location</button>

<label>Country</label>
<select name="country" id="country" class="input" required onchange="setCountry()">
    <option value="">Select Country</option>
</select>

<label>State</label>
<select name="state" id="state" class="input" required onchange="setCity()">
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

<!-- ðŸ•’ OPERATING HOURS (WORKING TIME) -->
<div style="margin-top:14px;background:#f8fafc;padding:14px;border-radius:14px;border:1px solid #d5e8ef;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
        <label style="margin:0;font-weight:700;font-size:13px;color:var(--primary-dark);">ðŸ• Operating Hours (Working Time)</label>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <span class="quick-badge" onclick="setQuickHours('08:00', '20:00')">8 AM - 8 PM</span>
            <span class="quick-badge" onclick="setQuickHours('09:00', '18:00')">9 AM - 6 PM</span>
            <span class="quick-badge" onclick="setQuickHours('00:00', '00:00')">24/7 Open</span>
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
        ðŸ’¡ <em>Tip: For 24-hour round-the-clock emergency service, select "24/7 Open" (00:00 - 00:00).</em>
    </small>
</div>

<!-- ðŸ“ GPS MAP COORDINATES & LIVE LOCATION -->
<div class="coord-box">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px;">
        <div>
            <strong style="color:var(--primary-dark);font-size:14px;">ðŸ“ GPS Map Coordinates</strong>
            <div style="font-size:12px;color:var(--text-muted);">Enables patients to find you on the interactive map &amp; get accurate driving distance</div>
        </div>
        <button type="button" class="gps-btn" id="fetchGpsBtn" onclick="getLocation()">
            ðŸŽ¯ Fetch Live GPS Location
        </button>
    </div>

    <div id="gpsStatusMsg" style="display:none;font-size:12px;padding:8px 12px;border-radius:8px;margin-bottom:10px;"></div>

    <div class="coord-grid">
        <div style="flex:1;">
            <label style="font-size:12.5px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Latitude</label>
            <input type="number" step="any" name="latitude" id="latitude" value="" placeholder="e.g. 23.45608700" class="input" style="margin-bottom:0;" oninput="updatePinFromInputs()">
        </div>
        <div style="flex:1;">
            <label style="font-size:12.5px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Longitude</label>
            <input type="number" step="any" name="longitude" id="longitude" value="" placeholder="e.g. 73.29223000" class="input" style="margin-bottom:0;" oninput="updatePinFromInputs()">
        </div>
    </div>

    <div style="font-size:12px;color:var(--text-secondary);margin-top:10px;">
        ðŸ—ºï¸ <em>You can also click anywhere on the map or drag the marker pin to set your exact hospital entrance location:</em>
    </div>

    <div id="miniMap"></div>
</div>

<button class="btn" style="margin-top:10px">Save</button>

<!-- ðŸ”™ BACK BUTTON -->
<button type="button" class="btn" onclick="history.back()" style="margin-top:10px;background:#6b7280;">
â¬… Back
</button>

</form>

</div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>

// COUNTRY DATA
let locationData = {
    "India": {
        code: "+91",
        states: {
            "Gujarat": ["Ahmedabad","Surat","Nadiad","Vadodara"],
            "Maharashtra": ["Mumbai","Pune"]
        }
    }
};

// LOAD COUNTRIES
window.onload = function() {
    let country = document.getElementById("country");
    for (let c in locationData) {
        country.innerHTML += `<option value="${c}">${c}</option>`;
    }
};

// STATE
function setCountry(){
    let country = document.getElementById("country").value;
    let state = document.getElementById("state");
    let city = document.getElementById("city");
    let phone = document.getElementById("phone");

    state.innerHTML = '<option>Select State</option>';
    city.innerHTML = '<option>Select City</option>';

    if(!country) return;

    if (locationData[country] && document.getElementById("country_code")) {
        document.getElementById("country_code").value = locationData[country].code;
    }

    for(let s in locationData[country].states){
        state.innerHTML += `<option value="${s}">${s}</option>`;
    }
}

// CITY
function setCity(){
    let country = document.getElementById("country").value;
    let state = document.getElementById("state").value;
    let city = document.getElementById("city");

    city.innerHTML = '<option>Select City</option>';

    if(!state) return;

    locationData[country].states[state].forEach(c => {
        city.innerHTML += `<option value="${c}">${c}</option>`;
    });
}

// INTERACTIVE LEAFLET MAP
let defaultLat = 23.0225;
let defaultLng = 72.5714;
const miniMap = L.map('miniMap').setView([defaultLat, defaultLng], 12);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap'
}).addTo(miniMap);

const pinIcon = L.divIcon({
    className: 'custom-pin',
    html: '<div style="background:#3b99ae;color:#fff;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:16px;box-shadow:0 3px 8px rgba(0,0,0,0.3);border:2px solid #fff;">ðŸ¥</div>',
    iconSize: [32, 32],
    iconAnchor: [16, 16]
});

let marker = L.marker([defaultLat, defaultLng], {
    icon: pinIcon,
    draggable: true
}).addTo(miniMap);

marker.bindPopup('<b>Hospital Location</b><br>Drag me or click the map!').openPopup();

marker.on('dragend', function() {
    const pos = marker.getLatLng();
    setCoordinates(pos.lat, pos.lng);
});

miniMap.on('click', function(e) {
    marker.setLatLng(e.latlng);
    setCoordinates(e.latlng.lat, e.latlng.lng);
});

function setCoordinates(lat, lng) {
    document.getElementById('latitude').value = lat.toFixed(8);
    document.getElementById('longitude').value = lng.toFixed(8);
    showGpsStatus(`ðŸ“ Coordinates updated: ${lat.toFixed(8)}, ${lng.toFixed(8)}`, 'success');
}

function updatePinFromInputs() {
    const lat = parseFloat(document.getElementById('latitude').value);
    const lng = parseFloat(document.getElementById('longitude').value);
    if (!isNaN(lat) && !isNaN(lng)) {
        marker.setLatLng([lat, lng]);
        miniMap.panTo([lat, lng]);
    }
}

function showGpsStatus(text, type) {
    const box = document.getElementById('gpsStatusMsg');
    if (!box) return;
    box.style.display = 'block';
    box.textContent = text;
    if (type === 'success') {
        box.style.background = '#dcfce7';
        box.style.color = '#166534';
        box.style.border = '1px solid #bbf7d0';
    } else if (type === 'info') {
        box.style.background = '#e0f2fe';
        box.style.color = '#0369a1';
        box.style.border = '1px solid #bae6fd';
    } else {
        box.style.background = '#fee2e2';
        box.style.color = '#991b1b';
        box.style.border = '1px solid #fecaca';
    }
}

function setQuickHours(open, close) {
    document.getElementById('open_time').value = open;
    document.getElementById('close_time').value = close;
}

// LIVE LOCATION
function getLocation() {
    const btn = document.getElementById('fetchGpsBtn');
    const origText = btn ? btn.innerHTML : '';

    if (!navigator.geolocation) {
        showGpsStatus('âŒ Geolocation is not supported by your browser.', 'error');
        return;
    }

    if (btn) {
        btn.innerHTML = 'ðŸ“¡ Fetching live GPS...';
        btn.disabled = true;
    }
    showGpsStatus('ðŸ›°ï¸ Fetching live GPS coordinates...', 'info');

    navigator.geolocation.getCurrentPosition(
        function(pos){
            if (btn) {
                btn.innerHTML = origText;
                btn.disabled = false;
            }

            let lat = pos.coords.latitude;
            let lon = pos.coords.longitude;
            const accuracy = pos.coords.accuracy ? Math.round(pos.coords.accuracy) : null;

            setCoordinates(lat, lon);
            marker.setLatLng([lat, lon]);
            miniMap.setView([lat, lon], 16);
            marker.bindPopup(`<b>ðŸŽ¯ Live Location Detected!</b><br>Accuracy: Â±${accuracy || 10}m`).openPopup();

            fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}`)
            .then(res => res.json())
            .then(data => {

                let addr = data.address || {};

                let country = addr.country || "India";
                let state   = addr.state || "";
                let city    = addr.city || addr.town || addr.village || "";

                if (locationData[country]) {
                    document.getElementById("country").value = country;
                    setCountry();
                }

                setTimeout(()=>{
                    let stateDropdown = document.getElementById("state");
                    if (state && ![...stateDropdown.options].some(opt => opt.value === state)) {
                        stateDropdown.add(new Option(state, state));
                    }
                    if (state) {
                        stateDropdown.value = state;
                        setCity();
                    }

                    setTimeout(()=>{
                        let cityDropdown = document.getElementById("city");

                        let exists = [...cityDropdown.options].some(opt => opt.value === city);

                        if (!exists && city !== "") {
                            let option = new Option(city, city);
                            cityDropdown.add(option);
                        }

                        if (city) cityDropdown.value = city;

                    },300);

                },300);

                if (document.getElementById("country_code")) {
                    document.getElementById("country_code").value = "+91";
                }

                showGpsStatus(`âœ… Live GPS location captured! (${lat.toFixed(8)}, ${lon.toFixed(8)}${accuracy ? ', Â±' + accuracy + 'm' : ''})`, 'success');

            }).catch(() => {
                showGpsStatus(`âœ… Live GPS coordinates captured! (${lat.toFixed(8)}, ${lon.toFixed(8)})`, 'success');
            });

        },
        function(){
            if (btn) {
                btn.innerHTML = origText;
                btn.disabled = false;
            }
            showGpsStatus('âŒ Allow location permission to fetch live GPS!', 'error');
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
    );
}

</script>

</body>
</html>