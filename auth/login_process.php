<?php
error_reporting(0); // ❗ important (JSON break na ho)

session_start();
require_once '../db.php';
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
include 'kms/kms_config.php';

header('Content-Type: application/json');

/* =========================
   🔐 KMS DECRYPT FUNCTION
========================= */
function decryptData($data)
{
    if (empty($data)) return '';

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    // not encrypted → return same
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

/* ⚙️ Settings — security flags */
require_once __DIR__ . '/../lib/settings_helper.php';

/* =========================
   🔐 INPUT VALIDATION
========================= */
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if (!$email || !$password) {
    echo json_encode([
        "status" => "error",
        "message" => "Email & Password required"
    ]);
    exit;
}

/* F-23: reject obviously-malformed email up-front (also blocks the
   ''-matches-blank-decrypt-rows bypass). */
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        "status"  => "error",
        "message" => "Invalid credentials"
    ]);
    exit;
}

/* =========================
   🔍 FETCH USERS
========================= */
/* must_change_password column (auto-add for old DBs) */
$r = @mysqli_query($mysqli, "SHOW COLUMNS FROM users LIKE 'must_change_password'");
if ($r) {
    if (mysqli_num_rows($r) === 0) {
        @mysqli_query($mysqli, "ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0");
    }
    mysqli_free_result($r);
}

$query = "SELECT id, username, email, password, role, failed_attempts, lockout_until, must_change_password FROM users";
$result = mysqli_query($mysqli, $query);

if (!$result) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error"
    ]);
    exit;
}

/* =========================
   🔍 MATCH USER
========================= */
while ($row = mysqli_fetch_assoc($result)) {

    $decEmail = decryptData($row['email']);

    /* F-23: skip rows whose decrypt failed (blank) to prevent
       blank-input → blank-decrypt accidental match. */
    if ($decEmail === '' || $decEmail === null) continue;
    if ($decEmail === $email) {

        /* 🔒 LOCKOUT CHECK */
        $lockUntil = $row['lockout_until'] ?? null;
        if ($lockUntil && strtotime($lockUntil) > time()) {
            $mins = ceil((strtotime($lockUntil) - time()) / 60);
            echo json_encode([
                "status"  => "error",
                "message" => "Account locked due to too many failed attempts. Try again in {$mins} min."
            ]);
            exit;
        }

        /* 🔐 PASSWORD VERIFY */
        if (!password_verify($password, $row['password'])) {

            /* Increment fail counter; lock if exceeded threshold */
            $maxAttempts  = max(3, (int) setting('failed_login_lockout', '5'));
            $lockDuration = max(5, (int) setting('failed_login_lockout_mins', '30'));
            $attempts     = (int)($row['failed_attempts'] ?? 0) + 1;

            if ($attempts >= $maxAttempts) {
                $lockTill = date('Y-m-d H:i:s', time() + $lockDuration * 60);
                $u = $mysqli->prepare("UPDATE users SET failed_attempts = ?, lockout_until = ? WHERE id = ?");
                $u->bind_param("isi", $attempts, $lockTill, $row['id']);
                $u->execute();
                $u->close();
                echo json_encode([
                    "status"  => "error",
                    "message" => "Too many failed attempts. Account locked for {$lockDuration} min."
                ]);
                exit;
            }

            $u = $mysqli->prepare("UPDATE users SET failed_attempts = ? WHERE id = ?");
            $u->bind_param("ii", $attempts, $row['id']);
            $u->execute();
            $u->close();

            $left = $maxAttempts - $attempts;
            echo json_encode([
                "status"  => "error",
                "message" => "Incorrect password. {$left} attempt" . ($left === 1 ? '' : 's') . " left."
            ]);
            exit;
        }

        /* ✅ success — reset lockout counters */
        $u = $mysqli->prepare("UPDATE users SET failed_attempts = 0, lockout_until = NULL, last_activity_at = NOW() WHERE id = ?");
        $u->bind_param("i", $row['id']);
        $u->execute();
        $u->close();

        /* ═══════════════════════════════════════════════════════════
           🔑 FIRST-LOGIN FORCE PASSWORD RESET
           Credentials sahi hain, par must_change_password = 1 →
           NO user session is created. Sirf ek limited reset-token
           session var set hota hai jise force_password_change.php
           use karega. User koi admin page access nahi kar sakta.
           ═══════════════════════════════════════════════════════════ */
        if ((int)($row['must_change_password'] ?? 0) === 1) {
            session_regenerate_id(true);
            unset($_SESSION['user']);                 /* ensure NO session */
            $_SESSION['force_pwd_uid']   = (int) $row['id'];
            $_SESSION['force_pwd_email'] = $email;
            $_SESSION['force_pwd_at']    = time();    /* 10-min validity */
            echo json_encode([
                "status"  => "password_change_required",
                "message" => "First login — please set a new password to continue."
            ]);
            exit;
        }

        /* 🚫 BLOCKED-USER GATE — admin ne block kiya ho to login hi nahi */
        require_once __DIR__ . '/../lib/staff_sessions_helper.php';
        ss_ensure_schema($mysqli);
        $bk = $mysqli->prepare("SELECT user_blocked, block_reason FROM users WHERE id = ? LIMIT 1");
        if ($bk) {
            $bk->bind_param("i", $row['id']);
            $bk->execute();
            $bk->bind_result($ubFlag, $ubReason);
            $bk->fetch();
            $bk->close();
            if (strtolower((string)$ubFlag) === 'yes') {
                echo json_encode([
                    "status"  => "error",
                    "message" => "Your account has been blocked by the admin. Contact support."
                ]);
                exit;
            }
        }

        /* 🔥 SECURITY — prevent session fixation */
        session_regenerate_id(true);

        /* 🔥 clean residue from previous merchant session in same browser */
        unset($_SESSION['merchant_info']);
        unset($_SESSION['session_token']);
        unset($_SESSION['email_verified']);
        unset($_SESSION['phone_verified']);
        unset($_SESSION['otp_data']);

        /* 🔐 SET SESSION (DECRYPTED) */
        $decRole = decryptData($row['role']);
        $_SESSION['user'] = [
            'id'       => $row['id'],
            'username' => decryptData($row['username']),
            'email'    => $email,
            'role'     => $decRole,
            'login_at' => time(),
            'last_at'  => time()
        ];

        /* Load granular permissions into session (admins ignore this, but
           it's cheap and harmless to populate). */
        perm_load_for_user((int) $row['id']);

        /* 📡 record this login in staff_sessions (ip / device / browser) */
        try { ss_record_login($mysqli, (int) $row['id']); } catch (\Throwable $e) {
            error_log('[login ss_record] ' . $e->getMessage());
        }

        /* Default landing depends on role + permissions:
             - admin              → admin dashboard
             - has view_dashboard → admin dashboard
             - has view_merchants → merchants list (most common user case)
             - else               → merchants list anyway as a safe default
           Pages they can't open will gate themselves. */
        if ($decRole === 'admin') {
            $redirectTo = 'admin_dashboard.php';
        } elseif (has_perm('view_dashboard')) {
            $redirectTo = 'admin_dashboard.php';
        } else {
            $redirectTo = 'merchants-list.php';
        }

        echo json_encode([
            "status"   => "success",
            "redirect" => $redirectTo
        ]);
        exit;
    }
}

/* =========================
   ❌ USER NOT FOUND
========================= */
echo json_encode([
    "status" => "error",
    "message" => "Email not found"
]);