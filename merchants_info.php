<?php
include 'middleware.php';
include 'db.php';

/* 🔐 ADMIN CHECK */
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    echo "❌ Access Denied";
    header("Location: merchant_login.php");
    exit;
}

/* 🔥 QUERY (ONLY LATEST SESSION PER MERCHANT) */
$query = "
SELECT 
    m.merchant_id,
    m.username,

    m.application_id,
    m.email,
    m.phone,

    s.device,
    s.browser,
    s.location,
    s.ip_address,
    s.status,
    s.last_activity

FROM merchant_info m

LEFT JOIN user_sessions s 
ON s.id = (
    SELECT id FROM user_sessions 
    WHERE merchant_id = m.merchant_id 
    ORDER BY last_activity DESC 
    LIMIT 1
)

ORDER BY m.merchant_id DESC
";

$result = mysqli_query($mysqli, $query);
?>


<?php include 'template/header.php'; ?>


<style>
/* 🔥 Location column — short width + ellipsis + hover tooltip */
.loc-cell {
    display: inline-block;
    max-width: 220px;
    white-space: nowrap;
    overflow: scroll;
    /* text-overflow: ellipsis; */
    vertical-align: middle;
    cursor: help;
}
th.loc-head { width: 220px; }
</style>

<div class="wrapper">
<?php include 'template/sidebar-header.php'; ?>

<div class="page-wrapper">
<div class="page-content">

<!-- Breadcrumb -->
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Merchants</div>
</div>

<div class="card">
<div class="card-body">

<!-- Search -->
<div class="d-lg-flex align-items-center mb-4 gap-3">
    <div class="position-relative">
        <input type="text" class="form-control ps-5 radius-30" placeholder="Search Merchant" id="searchInput">
        <span class="position-absolute top-50 product-show translate-middle-y">
            <i class="bx bx-search"></i>
        </span>
    </div>
</div>

<!-- TABLE -->
<div class="table-responsive">
<table class="table mb-0">
<thead class="table-light">
<tr>
    <th>ID</th>
    <th>Application ID</th>
    <th>Name</th>
    <th>Email</th>
    <th>Phone</th>
    <th>Device</th>
    <th>Browser</th>
    <th class="loc-head">Location</th>
    <th>IP</th>
    <th>Status</th>
    <th>Last Activity</th>
</tr>
</thead>

<tbody id="userlist">

<?php
if ($result && mysqli_num_rows($result) > 0) {

    while ($row = mysqli_fetch_assoc($result)) {

        // 🔐 decrypt using middleware
        $row = autoDecryptRow($row);

        $status = $row['status'] ?? '';

        /* 🔥 STATUS LOGIC */
        if ($status == 'active') {
            $badge = "<span class='badge bg-success'>Active</span>";
        } elseif ($status == 'logged_out') {
            $badge = "<span class='badge bg-secondary'>Logged Out</span>";
        } else {
            $badge = "<span class='badge bg-danger'>Inactive</span>";
        }

        $last = $row['last_activity']
            ? date('d M Y, h:i A', strtotime($row['last_activity']))
            : '-';

        echo "
        <tr>
            <td>{$row['merchant_id']}</td>
            <td>{$row['application_id']}</td>
            <td>{$row['username']}</td>
            <td>{$row['email']}</td>
            <td>{$row['phone']}</td>
            <td>{$row['device']}</td>
            <td>{$row['browser']}</td>
            <td><span class='loc-cell' title='" . htmlspecialchars($row['location'] ?? '', ENT_QUOTES) . "'>" . htmlspecialchars($row['location'] ?? '-', ENT_QUOTES) . "</span></td>
            <td>{$row['ip_address']}</td>
            <td>{$badge}</td>
            <td>{$last}</td>
        </tr>
        ";
    }

} else {
    echo "<tr><td colspan='9'>No merchants found</td></tr>";
}
?>

</tbody>
</table>
</div>

</div>
</div>

</div>
</div>

<script>
document.getElementById('searchInput').addEventListener('keyup', function () {
    const filter = this.value.toUpperCase();
    const rows = document.querySelectorAll('tbody tr');

    rows.forEach(row => {
        const text = row.textContent || row.innerText;
        row.style.display = text.toUpperCase().includes(filter) ? '' : 'none';
    });
});
</script>

<?php include 'template/footer-copyright.php'; ?>
</div>