<?php
include '../db.php';
session_start();
include '../auth/kms/kms_config.php';

function decryptData($data)
{
    if (empty($data))
        return '';

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $data;
    }

    try {
        $result = $kmsClient->decrypt([
            'CiphertextBlob' => base64_decode($decoded['key'])
        ]);

        $plainKey = $result['Plaintext'];

        $decrypted = openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );

        return $decrypted !== false ? $decrypted : '';

    } catch (Exception $e) {
        return '';
    }
}


if (!isset($_SESSION['user']['role'])) {
    // Redirect to registration page
    $rolevalue = $_SESSION['user']['role'];
    if ($rolevalue == "admin") {
        $adminname = $_SESSION['user']['username'];

    } else {
        header("Location: ../merchants/merchant_login.php");
        exit();
    }
}

$selected_id = trim($_GET['id'] ?? '');
$search = trim($_GET['search'] ?? '');

$merchantQuery = "
    SELECT id, businessname, gstin, pan 
    FROM business_applications
";

if ($search != '') {
    $searchEsc = $mysqli->real_escape_string($search);
    $merchantQuery .= " WHERE 
        businessname LIKE '%$searchEsc%' 
        OR gstin LIKE '%$searchEsc%' 
        OR pan LIKE '%$searchEsc%'
    ";
}

$merchantQuery .= " ORDER BY id DESC";
$merchants = $mysqli->query($merchantQuery);

$adminname = $_SESSION['user']['username'];
echo $username;

$auditResult = null;

if ($selected_id) {
    $stmt = $mysqli->prepare("
        SELECT * FROM audit_logs 
        WHERE application_id = ?
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("s", $selected_id);
    $stmt->execute();
    $auditResult = $stmt->get_result();
}
?>



<!DOCTYPE html>
<html>

<head>
    <title>Audit Dashboard</title>
    <!-- <link href="dark_theme.css" rel="stylesheet"> -->
    <link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
    <link href="../assets/plugins/bs-stepper/css/bs-stepper.css" rel="stylesheet" />

    <!-- loader-->
    <link href="../assets/css/pace.min.css" rel="stylesheet" />
    <script src="../assets/js/pace.min.js"></script>

    <link href="../assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/bootstrap-extended.css" rel="stylesheet">
    <link href="../assets/css/app.css" rel="stylesheet">
    <link href="../assets/css/icons.css" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/dark-theme.css" />
    <!-- <link rel="stylesheet" href="../assets/css/semi-dark.css" /> -->
    <link rel="stylesheet" href="../assets/css/header-colors.css" />
    <link href="style.css?v=5" rel="stylesheet">

</head>

<body>

    <div class=" topbaar">
        <div class="logo"><img src="../assets/images/imoneypaylogo.jpg" alt="Logo" id="itlg"
                style="max-height: 25px; margin-top:5px"></div>
        <!-- <div class="top-right">Audit Dashboard</div> -->

        <div class="profile-dropdown d-flex align-items-center gap-2">
            <div class="nav-item dark-mode d-none d-sm-flex">
                <a class="nav-link dark-mode-icon" href="javascript:;"><i class='bx bx-moon'></i>
                </a>
            </div>
            <div class="dropdown">
                <button class="profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown"
                    aria-expanded="false">


                    <div class="avatar-circle">
                        <?php echo strtoupper(substr($adminname, 0, 1)); ?>
                    </div>



                    <div class="profile-text">
                        <span class="welcome-text">Welcome</span>
                        <span class="username-text"><?php
                        echo $adminname; ?></span>
                    </div>




                    <i class="bx bx-chevron-down arrow-icon"></i>
                </button>

                <ul class="dropdown-menu dropdown-menu-end profile-menu">
                    <li>
                        <a class="dropdown-item" href=".././merchants-list.php">
                            <i class='bx bx-user'></i> View Profile
                        </a>
                    </li>

                    <li>
                        <hr class="dropdown-divider">
                    </li>

                    <li>
                        <a class="dropdown-item logout-item" href="logout.php">
                            <i class='bx bx-log-out'></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <div class="container-box">

        <!-- SIDEBAR -->
        <div class="sidebar">
            <div class="sidebar-title">Merchants</div>

            <div class="search-box">
                <form method="GET" id="searchForm">
                    <input type="text" id="searchInput" placeholder="Search by Name, GST or PAN..." autocomplete="off">
                </form>
            </div>

            <?php while ($m = $merchants->fetch_assoc()): ?>

                <?php
                $m['businessname'] = decryptData($m['businessname']);
                $m['gstin'] = decryptData($m['gstin']);
                $m['pan'] = decryptData($m['pan']);
                ?>

                <div class="merchant-item <?= ($selected_id == $m['id']) ? 'active' : '' ?>" data-id="<?= $m['id'] ?>"
                    data-search="<?= strtolower($m['businessname'] . ' ' . $m['gstin'] . ' ' . $m['pan']) ?>">

                    <div class="merchant-name"><?= htmlspecialchars($m['businessname']) ?></div>

                    <div class="merchant-meta">
                        ID: <?= htmlspecialchars($m['id']) ?> •
                        GST: <?= htmlspecialchars($m['gstin']) ?>
                    </div>

                </div>

            <?php endwhile; ?>
        </div>

        <!-- CONTENT -->
        <div class="content">

            <div class="content-card">

                <?php if (!$selected_id): ?>
                    <div class="no-data">
                        Select a merchant to view audit logs.
                    </div>
                <?php else: ?>

                    <div class="content-title">
                        Audit Trail – <?= htmlspecialchars($selected_id) ?>
                    </div>

                    <?php if ($auditResult && $auditResult->num_rows > 0): ?>

                        <div class="table-wrapper">
                            <table>
                                <tr>
                                    <th>Date</th>
                                    <th>Admin</th>
                                    <th>Action</th>
                                    <th>Table</th>
                                    <th>Field</th>
                                    <th>Old Value</th>
                                    <th>New Value</th>
                                </tr>

                                <?php while ($row = $auditResult->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date("d M Y h:i A", strtotime($row['created_at'])) ?></td>
                                        <td><?= htmlspecialchars($row['admin_email']) ?></td>
                                        <td><?= htmlspecialchars($row['action_type']) ?></td>
                                        <td><?= htmlspecialchars($row['table_name']) ?></td>
                                        <td><?= htmlspecialchars($row['field_name']) ?></td>
                                        <td><?= htmlspecialchars($row['old_value']) ?></td>
                                        <td><?= htmlspecialchars($row['new_value']) ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </table>
                        </div>

                    <?php else: ?>
                        <div class="no-data">
                            No audit records found for this merchant.
                        </div>
                    <?php endif; ?>

                <?php endif; ?>

            </div>

        </div>

    </div>

    <?php include 'footer.php'; ?>


    <script>document.body.classList.toggle("dark-theme")</script>
    <script>$(".dark-mode").on("click", function () {

            if ($(".dark-mode-icon i").attr("class") == 'bx bx-sun') {
                $(".dark-mode-icon i").attr("class", "bx bx-moon");
                $("html").attr("class", "light-theme")
            } else {
                $(".dark-mode-icon i").attr("class", "bx bx-sun");
                $("html").attr("class", "dark-theme")
            }

        })</script>


    <script>
        const searchInput = document.getElementById("searchInput");
        const merchants = document.querySelectorAll(".merchant-item");

        searchInput.addEventListener("input", function () {

            const value = this.value.toLowerCase().trim();

            merchants.forEach(item => {
                const data = item.getAttribute("data-search");

                if (data.includes(value)) {
                    item.style.display = "block";
                } else {
                    item.style.display = "none";
                }
            });

        });

    </script>

    <!-- ///////////////// -->

    <script>
        document.querySelectorAll(".merchant-item").forEach(item => {

            item.addEventListener("click", function () {

                /* sabka active remove */
                document.querySelectorAll(".merchant-item").forEach(i => {
                    i.classList.remove("active");
                });

                /* current ko active */
                this.classList.add("active");

                let id = this.getAttribute("data-id");

                /* URL update */
                history.pushState(null, null, "?id=" + id);

                /* AJAX */
                fetch("get_audit_logs.php?id=" + id)
                    .then(res => res.text())
                    .then(data => {

                        document.querySelector(".content-card").innerHTML = data;

                    });

            });

        });
    </script>


</body>

</html>