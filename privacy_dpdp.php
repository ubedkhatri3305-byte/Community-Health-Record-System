<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_dpdp_helper.php';
ensure_dpdp_schema($mysqli);

$isLoggedIn = !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
$user = $isLoggedIn ? current_user($mysqli) : null;
if ($isLoggedIn && !$user) {
    $user = [
        'id' => (int)$_SESSION['user_id'],
        'name' => $_SESSION['name'] ?? 'User',
        'role' => $_SESSION['role'],
    ];
}

$role = $_SESSION['role'] ?? ($user['role'] ?? '');
$dashboardUrl = ($role === 'doctor') ? 'dashboard_doctor.php'
    : (($role === 'hospital') ? 'hospital_dashboard.php'
    : (($role === 'laboratory') ? 'laboratory_dashboard.php'
    : (($role === 'admin') ? 'dashboard_admin.php'
    : ($isLoggedIn ? 'dashboard_patient.php' : 'index.php'))));

$lang = $_GET['lang'] ?? 'en';
if (!in_array($lang, ['en', 'hi', 'gu'], true)) {
    $lang = 'en';
}

$msg = '';
$err = '';

/* ================= HANDLE DPDP DATA PRINCIPAL ACTIONS ================= */
if ($isLoggedIn && $_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();
    $action = $_POST['dpdp_action'] ?? '';
    $uid = (int)$user['id'];
    $tbl = ($role === 'hospital' || $role === 'laboratory') ? 'hospitals' : 'users';

    if ($action === 'withdraw_consent') {
        $stmt = $mysqli->prepare("UPDATE `$tbl` SET dpdp_consent = 0 WHERE id = ?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $msg = "Your consent has been withdrawn under Section 6(4) of the DPDP Act, 2023. Non-essential processing will cease.";
    } elseif ($action === 'grant_consent') {
        $stmt = $mysqli->prepare("UPDATE `$tbl` SET dpdp_consent = 1, dpdp_consent_at = NOW(), dpdp_consent_version = 'DPDP-2023-v1' WHERE id = ?");
        if ($tbl === 'hospitals') {
            $stmt = $mysqli->prepare("UPDATE `hospitals` SET dpdp_consent = 1, dpdp_consent_at = NOW() WHERE id = ?");
        }
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $msg = "Your explicit consent has been recorded under Section 6 of the DPDP Act, 2023.";
    } elseif ($action === 'save_nominee' && $tbl === 'users') {
        $nName = trim($_POST['nominee_name'] ?? '');
        $nRel  = trim($_POST['nominee_relation'] ?? '');
        $nCont = trim($_POST['nominee_contact'] ?? '');
        if ($nName === '' || $nCont === '') {
            $err = "Please provide both nominee name and contact details.";
        } else {
            $stmt = $mysqli->prepare("UPDATE users SET nominee_name = ?, nominee_relation = ?, nominee_contact = ? WHERE id = ?");
            $stmt->bind_param("sssi", $nName, $nRel, $nCont, $uid);
            $stmt->execute();
            $msg = "Nominee updated under Section 14 (Right to Nominate) of the DPDP Act, 2023.";
        }
    } elseif ($action === 'submit_grievance') {
        $cat  = trim($_POST['category'] ?? 'General Privacy');
        $desc = trim($_POST['description'] ?? '');
        if ($desc === '') {
            $err = "Please describe your grievance.";
        } else {
            $stmt = $mysqli->prepare("INSERT INTO dpdp_grievances (user_id, user_role, category, description) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isss", $uid, $role, $cat, $desc);
            $stmt->execute();
            $msg = "Grievance submitted under Section 13 of the DPDP Act, 2023. Our Grievance Officer will respond promptly.";
        }
    } elseif ($action === 'erase_data' && $role === 'patient') {
        $confirmWord = trim($_POST['confirm_erase'] ?? '');
        if (strtoupper($confirmWord) !== 'ERASE') {
            $err = "Type ERASE in the confirmation box to permanently erase your personal data.";
        } else {
            // Erase patient personal data under Section 12(3)
            $tablesToClean = [
                "DELETE FROM records WHERE user_id = ?",
                "DELETE FROM appointments WHERE patient_id = ?",
                "DELETE FROM lab_appointments WHERE patient_id = ?",
                "DELETE FROM lab_reports WHERE patient_id = ?",
                "DELETE FROM prescriptions WHERE patient_id = ?",
                "DELETE FROM notifications WHERE user_id = ?",
                "DELETE FROM dpdp_grievances WHERE user_id = ?",
            ];
            foreach ($tablesToClean as $sql) {
                $s = @$mysqli->prepare($sql);
                if ($s) {
                    $s->bind_param("i", $uid);
                    $s->execute();
                }
            }
            $delUser = $mysqli->prepare("DELETE FROM users WHERE id = ? AND role = 'patient'");
            $delUser->bind_param("i", $uid);
            $delUser->execute();

            bump_session_version($mysqli, $uid, $role);
            $_SESSION = [];
            @session_destroy();
            header("Location: index.php?msg=" . urlencode("Your personal data has been erased under Section 12(3) of the DPDP Act, 2023."));
            exit;
        }
    }
}

/* ================= FETCH USER DPDP DETAILS & SUMMARY ================= */
$dpdpInfo = [
    'dpdp_consent' => 0,
    'dpdp_consent_at' => null,
    'nominee_name' => '',
    'nominee_relation' => '',
    'nominee_contact' => '',
    'is_minor' => 0,
    'guardian_name' => '',
];
$summary = ['records' => 0, 'appointments' => 0, 'lab_reports' => 0, 'prescriptions' => 0, 'shared_with' => []];
$grievances = [];

if ($isLoggedIn) {
    $uid = (int)$user['id'];
    if ($role === 'hospital' || $role === 'laboratory') {
        $s = $mysqli->prepare("SELECT dpdp_consent, dpdp_consent_at FROM hospitals WHERE id = ?");
        $s->bind_param("i", $uid);
        $s->execute();
        if ($r = $s->get_result()->fetch_assoc()) {
            $dpdpInfo = array_merge($dpdpInfo, $r);
        }
    } else {
        $s = $mysqli->prepare("SELECT dpdp_consent, dpdp_consent_at, nominee_name, nominee_relation, nominee_contact, is_minor, guardian_name FROM users WHERE id = ?");
        $s->bind_param("i", $uid);
        $s->execute();
        if ($r = $s->get_result()->fetch_assoc()) {
            $dpdpInfo = array_merge($dpdpInfo, $r);
        }
    }

    if ($role === 'patient') {
        foreach ([
            'records' => "SELECT COUNT(*) c FROM records WHERE user_id = ?",
            'appointments' => "SELECT COUNT(*) c FROM appointments WHERE patient_id = ?",
            'lab_reports' => "SELECT COUNT(*) c FROM lab_reports WHERE patient_id = ?",
            'prescriptions' => "SELECT COUNT(*) c FROM prescriptions WHERE patient_id = ?",
        ] as $k => $q) {
            $st = @$mysqli->prepare($q);
            if ($st) {
                $st->bind_param("i", $uid);
                $st->execute();
                $summary[$k] = (int)($st->get_result()->fetch_assoc()['c'] ?? 0);
            }
        }
        $sh = @$mysqli->prepare("
            SELECT DISTINCT u.name AS entity_name, 'Doctor' AS entity_type
            FROM appointments a JOIN users u ON u.id = a.doctor_id WHERE a.patient_id = ?
            UNION
            SELECT DISTINCT h.name AS entity_name, 'Laboratory' AS entity_type
            FROM lab_appointments la JOIN hospitals h ON h.id = la.lab_id WHERE la.patient_id = ?
        ");
        if ($sh) {
            $sh->bind_param("ii", $uid, $uid);
            $sh->execute();
            $res = $sh->get_result();
            while ($row = $res->fetch_assoc()) {
                $summary['shared_with'][] = $row;
            }
        }
    }

    $gs = @$mysqli->prepare("SELECT * FROM dpdp_grievances WHERE user_id = ? ORDER BY id DESC LIMIT 10");
    if ($gs) {
        $gs->bind_param("i", $uid);
        $gs->execute();
        $grRes = $gs->get_result();
        while ($gr = $grRes->fetch_assoc()) {
            $grievances[] = $gr;
        }
    }
}

$notices = [
    'en' => [
        'title' => 'Privacy Notice & Data Rights (DPDP Act, 2023 — Act No. 22 of 2023)',
        'intro' => 'In accordance with Sections 5 and 6 of the Digital Personal Data Protection Act, 2023, Community Health Record System (CHR) acts as a Data Fiduciary and processes your digital personal data only for lawful healthcare purposes with your free, specific, informed, unconditional, and unambiguous consent.',
        'data_label' => 'Personal Data Collected (Sec 5(1)(i)):',
        'data_text'  => 'Name, email address, mobile number, physical address, medical records, diagnostic lab reports, appointment tokens, and digital prescriptions.',
        'purpose_label' => 'Specified Purpose:',
        'purpose_text'  => 'Providing digital health record storage, token-wise doctor & laboratory appointment scheduling, medication reminders, and medical emergency/health service delivery (Sec 7(f)–(g)).',
        'rights_label' => 'Your Rights (Sections 6(4), 11, 12, 13, 14):',
        'rights_text'  => 'Right to access a summary of your data & sharing (Sec 11), right to correction & erasure (Sec 12), right to withdraw consent at any time (Sec 6(4)), right to grievance redressal (Sec 13), and right to nominate an individual (Sec 14). If a grievance is unresolved, you may approach the Data Protection Board of India.',
    ],
    'hi' => [
        'title' => 'गोपनीयता सूचना और डेटा अधिकार (DPDP अधिनियम, 2023)',
        'intro' => 'डिजिटल व्यक्तिगत डेटा संरक्षण अधिनियम, 2023 की धारा 5 और 6 के अनुसार, Community Health Record System (CHR) केवल वैध स्वास्थ्य सेवाओं के लिए आपकी स्वतंत्र, स्पष्ट और सूचित सहमति से आपका व्यक्तिगत डेटा संसाधित करता है।',
        'data_label' => 'एकत्र किया गया व्यक्तिगत डेटा (धारा 5(1)(i)):',
        'data_text'  => 'नाम, ईमेल, मोबाइल नंबर, पता, स्वास्थ्य रिकॉर्ड, लैब रिपोर्ट, अपॉइंटमेंट टोकन और डिजिटल प्रिस्क्रिप्शन।',
        'purpose_label' => 'निर्दिष्ट उद्देश्य:',
        'purpose_text'  => 'डिजिटल स्वास्थ्य रिकॉर्ड प्रबंधन, डॉक्टर/लैब अपॉइंटमेंट और दवा रिमाइंडर सेवाएं प्रदान करना।',
        'rights_label' => 'आपके अधिकार (धारा 6(4), 11, 12, 13, 14):',
        'rights_text'  => 'डेटा सारांश देखने का अधिकार (धारा 11), सुधार और विलोपन का अधिकार (धारा 12), सहमति वापस लेने का अधिकार (धारा 6(4)), शिकायत निवारण (धारा 13), और नामांकन का अधिकार (धारा 14)।',
    ],
    'gu' => [
        'title' => 'ગોપનીયતા સૂચના અને ડેટા અધિકારો (DPDP અધિનિયમ, 2023)',
        'intro' => 'ડિજિટલ પર્સનલ ડેટા પ્રોટેક્શન એક્ટ, 2023 ની કલમ 5 અને 6 મુજબ, Community Health Record System (CHR) માત્ર કાયદેસર આરોગ્ય સેવાઓ માટે તમારી સ્પષ્ટ અને જાણકાર સંમતિથી જ તમારો વ્યક્તિગત ડેટા પ્રોસેસ કરે છે.',
        'data_label' => 'એકત્રિત વ્યક્તિગત ડેટા (કલમ 5(1)(i)):',
        'data_text'  => 'નામ, ઇમેઇલ, મોબાઇલ નંબર, સરનામું, આરોગ્ય રેકોર્ડ્સ, લેબ રિપોર્ટ્સ, એપોઇન્ટમેન્ટ ટોકન અને ડિજિટલ પ્રિસ્ક્રિપ્શન.',
        'purpose_label' => 'નિર્દિષ્ટ હેતુ:',
        'purpose_text'  => 'ડિજિટલ હેલ્થ રેકોર્ડ સંગ્રહ, ડોક્ટર/લેબ એપોઇન્ટમેન્ટ અને દવા રિમાઇન્ડર સેવાઓ પૂરી પાડવી.',
        'rights_label' => 'તમારા અધિકારો (કલમ 6(4), 11, 12, 13, 14):',
        'rights_text'  => 'ડેટા સારાંશ જોવાનો અધિકાર (કલમ 11), સુધારણા અને ભૂંસી નાખવાનો અધિકાર (કલમ 12), સંમતિ પાછી ખેંચવાનો અધિકાર (કલમ 6(4)), ફરિયાદ નિવારણ (કલમ 13), અને નોમિની નિયુક્ત કરવાનો અધિકાર (કલમ 14).',
    ],
];
$t = $notices[$lang];
?>
<!doctype html>
<html lang="<?= htmlspecialchars($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>DPDP Act 2023 Privacy &amp; Data Rights - CHR</title>
<link rel="icon" type="image/png" href="assets/images/logo.png">
<link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
<div class="container">

<div class="topbar">
    <div class="brand">DPDP Act 2023 Compliance</div>
    <div>
        <a href="?lang=en" onclick="try{localStorage.setItem('chr_lang','en');}catch(e){}" style="<?= $lang === 'en' ? 'font-weight:800;' : '' ?>">English</a>
        <a href="?lang=hi" onclick="try{localStorage.setItem('chr_lang','hi');}catch(e){}" style="<?= $lang === 'hi' ? 'font-weight:800;' : '' ?>">हिन्दी</a>
        <a href="?lang=gu" onclick="try{localStorage.setItem('chr_lang','gu');}catch(e){}" style="<?= $lang === 'gu' ? 'font-weight:800;' : '' ?>">ગુજરાતી</a>
        <a href="<?= htmlspecialchars($dashboardUrl) ?>">⬅ Back</a>
    </div>
</div>

<?php if ($msg): ?>
    <div class="msg success">✅ <?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="msg error">❌ <?= htmlspecialchars($err) ?></div>
<?php endif; ?>

<!-- SECTION 5 & 6 PRIVACY NOTICE -->
<div class="card" style="margin-bottom:18px;border-left:5px solid var(--primary);">
    <h2 style="text-align:left;margin-bottom:10px;"><?= htmlspecialchars($t['title']) ?></h2>
    <p style="font-size:14px;color:var(--text-secondary);margin-bottom:12px;"><?= htmlspecialchars($t['intro']) ?></p>
    <p style="font-size:13.5px;margin-bottom:8px;"><strong><?= htmlspecialchars($t['data_label']) ?></strong> <?= htmlspecialchars($t['data_text']) ?></p>
    <p style="font-size:13.5px;margin-bottom:8px;"><strong><?= htmlspecialchars($t['purpose_label']) ?></strong> <?= htmlspecialchars($t['purpose_text']) ?></p>
    <p style="font-size:13.5px;margin-bottom:8px;"><strong><?= htmlspecialchars($t['rights_label']) ?></strong> <?= htmlspecialchars($t['rights_text']) ?></p>
    <div style="background:var(--primary-light);padding:12px 14px;border-radius:var(--radius);font-size:13px;margin-top:12px;">
        <strong>🛡️ Grievance / Data Protection Officer Contact (Section 8(9)):</strong><br>
        Email: <code>dpo@communityhealthrecords.local</code> &bull; Response Mechanism: Online Grievance Form below (Section 13) &bull; Escalation: <em>Data Protection Board of India</em> (after exhausting internal grievance redressal under Sec 13(3)).
    </div>
</div>

<?php if ($isLoggedIn): ?>
<div class="flex-wrap">
    <!-- CONSENT MANAGEMENT (SEC 6(4)) -->
    <div style="flex:1;min-width:290px;">
        <div class="card" style="margin-bottom:16px;">
            <h3 class="header-title">📋 Consent Status (Section 6)</h3>
            <p style="font-size:13px;margin-bottom:10px;">
                Status:
                <?php if (!empty($dpdpInfo['dpdp_consent'])): ?>
                    <span class="badge badge-accepted">Consent Active</span>
                <?php else: ?>
                    <span class="badge badge-rejected">Consent Withdrawn / Pending</span>
                <?php endif; ?>
                <?php if (!empty($dpdpInfo['dpdp_consent_at'])): ?>
                    <br><small style="color:var(--text-muted);">Recorded: <?= htmlspecialchars($dpdpInfo['dpdp_consent_at']) ?></small>
                <?php endif; ?>
            </p>
            <form method="post">
                <?= chr_csrf_field() ?>
                <?php if (!empty($dpdpInfo['dpdp_consent'])): ?>
                    <input type="hidden" name="dpdp_action" value="withdraw_consent">
                    <button type="submit" class="btn btn-danger" onclick="return confirm('Withdraw consent for personal data processing?')">Withdraw Consent (Sec 6(4))</button>
                <?php else: ?>
                    <input type="hidden" name="dpdp_action" value="grant_consent">
                    <button type="submit" class="btn btn-success">Grant Explicit Consent (Sec 6)</button>
                <?php endif; ?>
            </form>
        </div>

        <?php if ($role === 'patient'): ?>
        <!-- RIGHT TO ACCESS SUMMARY (SEC 11) -->
        <div class="card" style="margin-bottom:16px;">
            <h3 class="header-title">🔍 Personal Data Summary (Section 11)</h3>
            <p style="font-size:13px;"><strong>Name:</strong> <?= htmlspecialchars($user['name']) ?> &bull; <strong>Email:</strong> <?= htmlspecialchars($user['email']) ?></p>
            <?php if (!empty($dpdpInfo['is_minor'])): ?>
                <p style="font-size:13px;"><strong>Minor Status (Sec 9):</strong> Yes &bull; <strong>Guardian:</strong> <?= htmlspecialchars($dpdpInfo['guardian_name'] ?? 'N/A') ?></p>
            <?php endif; ?>
            <p style="font-size:13px;margin-top:6px;">
                <strong>Stored Records:</strong> <?= $summary['records'] ?> &bull;
                <strong>Appointments:</strong> <?= $summary['appointments'] ?> &bull;
                <strong>Lab Reports:</strong> <?= $summary['lab_reports'] ?> &bull;
                <strong>Prescriptions:</strong> <?= $summary['prescriptions'] ?>
            </p>
            <div style="font-size:13px;margin-top:8px;">
                <strong>Shared With (Sec 11(1)(b)):</strong>
                <?php if (empty($summary['shared_with'])): ?>
                    <span style="color:var(--text-muted);">Not shared with any external doctor or lab yet.</span>
                <?php else: ?>
                    <ul style="margin:6px 0 0 18px;">
                        <?php foreach ($summary['shared_with'] as $sw): ?>
                            <li><?= htmlspecialchars($sw['entity_type']) ?>: <?= htmlspecialchars($sw['entity_name']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <div style="margin-top:12px;">
                <a href="edit_patient_profile.php" class="btn btn-gray">✏️ Correct / Update Data (Sec 12)</a>
            </div>
        </div>

        <!-- RIGHT TO NOMINATE (SEC 14) -->
        <div class="card" style="margin-bottom:16px;">
            <h3 class="header-title">👤 Right to Nominate (Section 14)</h3>
            <p style="font-size:12.5px;color:var(--text-muted);margin-bottom:10px;">Nominate an individual to exercise your DPDP rights in case of death or incapacity.</p>
            <form method="post">
                <?= chr_csrf_field() ?>
                <input type="hidden" name="dpdp_action" value="save_nominee">
                <input class="input" type="text" name="nominee_name" placeholder="Nominee Full Name" value="<?= htmlspecialchars($dpdpInfo['nominee_name'] ?? '') ?>" required>
                <input class="input" type="text" name="nominee_relation" placeholder="Relationship (e.g. Spouse, Parent)" value="<?= htmlspecialchars($dpdpInfo['nominee_relation'] ?? '') ?>">
                <input class="input" type="text" name="nominee_contact" placeholder="Nominee Phone or Email" value="<?= htmlspecialchars($dpdpInfo['nominee_contact'] ?? '') ?>" required>
                <button type="submit" class="btn">Save Nominee</button>
            </form>
        </div>
        <?php endif; ?>
    </div>

    <!-- GRIEVANCE REDRESSAL (SEC 13) & ERASURE (SEC 12(3)) & DUTIES (SEC 15) -->
    <div style="flex:1;min-width:290px;">
        <div class="card" style="margin-bottom:16px;">
            <h3 class="header-title">📩 Grievance Redressal (Section 13)</h3>
            <form method="post">
                <?= chr_csrf_field() ?>
                <input type="hidden" name="dpdp_action" value="submit_grievance">
                <select name="category" class="input">
                    <option value="Personal Data Correction / Erasure">Personal Data Correction / Erasure</option>
                    <option value="Consent & Processing Inquiry">Consent &amp; Processing Inquiry</option>
                    <option value="Personal Data Breach Report">Personal Data Breach Report (Sec 8(6))</option>
                    <option value="Other DPDP Grievance">Other DPDP Grievance</option>
                </select>
                <textarea name="description" class="input" rows="3" placeholder="Describe your grievance clearly..." required></textarea>
                <button type="submit" class="btn">Submit Grievance</button>
            </form>

            <?php if (!empty($grievances)): ?>
                <div style="margin-top:14px;">
                    <strong style="font-size:13px;">Your Submitted Grievances:</strong>
                    <?php foreach ($grievances as $g): ?>
                        <div class="row" style="padding:8px 0;font-size:12.5px;">
                            <div>
                                <strong><?= htmlspecialchars($g['category']) ?></strong><br>
                                <span style="color:var(--text-muted);"><?= htmlspecialchars($g['description']) ?></span>
                                <?php if (!empty($g['admin_note'])): ?>
                                    <div style="margin-top:4px;color:var(--primary-dark);font-size:12px;">
                                        <strong>Admin Response:</strong> <?= htmlspecialchars($g['admin_note']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <span class="badge <?= $g['status'] === 'resolved' ? 'badge-accepted' : 'badge-pending' ?>">
                                <?= $g['status'] === 'in_review' ? 'Accepted (In Review)' : htmlspecialchars(ucfirst($g['status'])) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card" style="margin-bottom:16px;">
            <h3 class="header-title">⚖️ Duties of Data Principal (Section 15)</h3>
            <ul style="font-size:13px;color:var(--text-secondary);padding-left:18px;line-height:1.6;">
                <li>Comply with all applicable laws while exercising rights under this Act.</li>
                <li>Do not impersonate another person while providing personal data.</li>
                <li>Do not suppress material information for identity/official documents.</li>
                <li>Do not register false or frivolous grievances or complaints.</li>
                <li>Furnish only verifiably authentic information when requesting correction or erasure.</li>
            </ul>
        </div>

        <div class="card" style="border-left:4px solid #dc3838;">
            <h3 class="header-title" style="color:#991b1b;">🗑️ Right to Erasure / Delete Account (Section 12(3))</h3>
            <p style="font-size:12.5px;color:var(--text-secondary);margin-bottom:10px;">
                Permanently delete your account and erase all associated data from the database.
            </p>
            <a href="delete_account.php" class="btn btn-danger" style="display:inline-block;text-decoration:none;">🗑️ Delete My Account</a>
        </div>
    </div>
</div>
<?php endif; ?>

</div>
</body>
</html>
