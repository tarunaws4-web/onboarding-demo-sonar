<?php

// ini_set('display_errors', 1);
// error_reporting(E_ALL);

session_start();

/* ✅ Any logged-in STAFF account (role = admin OR user) may view GST returns.
   Merchant sessions & anonymous visitors are blocked. */
$role    = strtolower(trim((string)($_SESSION['user']['role'] ?? '')));
$isStaff = isset($_SESSION['user']) && in_array($role, ['admin', 'user'], true);
if (!$isStaff) {
    header("Location: ../admin_login.php");
    exit();
}

include __DIR__ . '/../db.php';
include __DIR__ . '/../auth/kms/kms_config.php';
include __DIR__ . '/../auth/kms/kms_helper.php';

/* =========================
   🔓 DECRYPT FUNCTION
========================= */
function decryptData($val)
{
    if (empty($val))
        return '';

    if (!is_string($val))
        return $val;

    global $kmsClient;

    $decoded = json_decode(base64_decode($val), true);

    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $val;
    }

    try {
        $result = $kmsClient->decrypt([
            'CiphertextBlob' => base64_decode($decoded['key'])
        ]);

        $plainKey = $result['Plaintext'];

        return openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        ) ?: '';

    } catch (Exception $e) {
        return '';
    }
}

/* =========================
   🔥 INPUT
========================= */
$application_id = $_GET['application_id'] ?? '';
if (empty($application_id))
    die("Application ID required");

/* =========================
   🔥 FETCH JSON
========================= */
$stmt = $mysqli->prepare("SELECT gst_json FROM gst_return_json WHERE application_id = ?");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();

if (!$result)
    die("No GST Data Found");

/* =========================
   🔓 PARSE JSON
========================= */
$data = json_decode(decryptData($result['gst_json']), true);
$filingData = $data['filing_status'] ?? [];
krsort($filingData);

/* =========================
   🔥 COMPANY INFO
========================= */
$company = $data['name'] ?? 'N/A';
$status = $data['details']['sts'] ?? 'N/A';
$category = implode(', ', $data['details']['nba'] ?? []);
$address = $data['details']['pradr']['addr']['loc'] ?? '';

?>

<!DOCTYPE html>
<html>

<head>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta charset="utf-8">
	<!--favicon-->
	<link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png"/>
    <title>iMoneyPG - Merchant Onboarding</title>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">

    <style>
        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background: #0f172a;
            color: #fff;
        }

        /* ===== LAYOUT ===== */
        .wrapper {
            display: flex;
            height: 100vh;
        }

        /* ===== LEFT PANEL ===== */
       .left {
    width: 40%;
    position: relative;
    overflow: hidden;
}

/* 🎬 VIDEO FULL COVER */
.bg-video {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transform: translate(-50%, -50%);
    z-index: 0;
}

/* overlay above video */
.overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, rgba(0, 0, 0, 0.13), rgba(0, 0, 0, 0.15));
    z-index: 1;
}

/* content above overlay */
.logo-card,
.glass-card {
    position: relative;
    z-index: 2;
}

        .logo-card {
            position: absolute;
            top: 40px;
            left: 40px;
            right: 40px;



        }

        .glass-card {
            position: absolute;
            bottom: 40px;
            left: 40px;
            right: 40px;

            backdrop-filter: blur(20px);
            background: rgba(255, 255, 255, 0.13);
            border-radius: 20px;
            padding: 25px;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }

        .glass-card h2 {
            font-size: 22px;
            font-weight: 600;
        }

        .meta {
            font-size: 13px;
            opacity: 0.8;
            margin-top: 8px;
        }

        /* ===== RIGHT PANEL ===== */
        .right {
            width: 60%;
            padding: 30px;
            background: #f8fafc;
            color: #111;
        }

        /* ===== HEADER ===== */
        .top-bar {
            display: flex;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .select {
            padding: 8px 12px;
            border-radius: 10px;
            border: 1px solid #ddd;
            font-size: 12px;
        }

        /* ===== TABLE ===== */
        .table-box {
            height: 80vh;
            overflow: auto;
            border-radius: 16px;
            background: white;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
        }

        /* thin scrollbar */
        .table-box::-webkit-scrollbar {
            width: 5px;
        }

        .table-box::-webkit-scrollbar-thumb {
            background: #ccc;
            border-radius: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }

        th {
            position: sticky;
            top: 0;
            background: #fff;
            text-align: left;
            padding: 12px;
            font-weight: 500;
            border-bottom: 1px solid #eee;
        }

        td {
            padding: 10px;
            border-bottom: 1px solid #f1f1f1;
        }

        /* hover */
        tr:hover {
            background: #f9fafb;
        }

        /* year header */
        .year {
            background: #f1f5f9;
            font-weight: 600;
        }

        .badge {
            padding: 3px 8px;
            border-radius: 8px;
            font-size: 10px;
        }

        .filed {
            background: #dcfce7;
            color: #166534;
        }

        .notfiled {
            background: #fee2e2;
            color: #991b1b;
        }
    </style>
</head>

<body>

    <div class="wrapper">

        <!-- LEFT -->
        <div class="left">
            <!-- VIDEO BACKGROUND -->
    <video autoplay muted loop playsinline class="bg-video">
        <source src="https://v1.pinimg.com/videos/iht/expMp4/dc/81/32/dc81327b082fa77b66315ee0a20affc6_720w.mp4" type="video/mp4">
    </video>

            <div class="overlay"></div>

            <div class="logo-card">
                <img src="../assets/images/imoneypaylogo.png"
                    style="height:28px; margin-right:10px; filter: brightness(0) invert(1);">
            </div>

            <div class="glass-card">
                <h2><?= $company ?></h2>
                <div class="meta">Status: <?= $status ?></div>
                <div class="meta">Category: <?= $category ?></div>
                <div class="meta">Location: <?= $address ?></div>
            </div>
        </div>

        <!-- RIGHT -->
        <div class="right">

            <div class="top-bar">
                <h4>GST Returns</h4>

                <div>
                    <select class="select" id="yearFilter">
                        <option value="">All Years</option>
                        <?php foreach (array_keys($filingData) as $y) { ?>
                            <option value="<?= $y ?>"><?= $y ?></option>
                        <?php } ?>
                    </select>

                    <select class="select" id="typeFilter">
                        <option value="">All Types</option>
                        <option>GSTR1</option>
                        <option>GSTR3B</option>
                        <option>GSTR9</option>
                        <option>GSTR9C</option>
                    </select>
                </div>
            </div>

            <div class="table-box">
                <table>
                    <thead>
                        <tr>
                            <th>Year</th>
                            <th>Period</th>
                            <th>Type</th>
                            <th>Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody id="tableBody">

                        <?php foreach ($filingData as $year => $records): ?>

                            <tr class="year">
                                <td colspan="5">📅 <?= $year ?></td>
                            </tr>

                            <?php foreach ($records as $r):
                                $statusClass = ($r['status'] == 'Filed') ? 'filed' : 'notfiled';
                                ?>

                                <tr data-year="<?= $year ?>" data-type="<?= $r['rtntype'] ?>">
                                    <td><?= $year ?></td>
                                    <td><?= $r['taxp'] ?></td>
                                    <td><?= $r['rtntype'] ?></td>
                                    <?php
                                    $formattedDate = '';

                                    if (!empty($r['dof'])) {
                                        $dateObj = DateTime::createFromFormat('d/m/Y', $r['dof']);

                                        if ($dateObj) {
                                            $formattedDate = $dateObj->format('d M Y'); // 👉 10 Mar 2026
                                        }
                                    }
                                    ?>

                                    <td style="font-weight:500; color:#374151;">
                                        <?= $formattedDate ?>
                                    </td>
                                    <td><span class="badge <?= $statusClass ?>"><?= $r['status'] ?></span></td>
                                </tr>

                            <?php endforeach; ?>

                        <?php endforeach; ?>

                    </tbody>
                </table>
            </div>

        </div>

    </div>

    <script>

        // FILTER LOGIC
        document.querySelectorAll('#yearFilter, #typeFilter').forEach(el => {
            el.addEventListener('change', () => {

                let year = document.getElementById('yearFilter').value;
                let type = document.getElementById('typeFilter').value;

                document.querySelectorAll('#tableBody tr').forEach(row => {

                    let rYear = row.getAttribute('data-year');
                    let rType = row.getAttribute('data-type');

                    if (!rYear) return;

                    let show = true;

                    if (year && rYear !== year) show = false;
                    if (type && rType !== type) show = false;

                    row.style.display = show ? '' : 'none';
                });

            });
        });

    </script>

</body>

</html>