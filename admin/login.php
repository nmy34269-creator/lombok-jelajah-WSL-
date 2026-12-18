<?php
declare(strict_types=1);

use chillerlan\QRCode\QRCode;

require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../vendor/autoload.php';

startAdminSession();

$error = (string) ($_SESSION['admin_auth_notice'] ?? '');
unset($_SESSION['admin_auth_notice']);

if (!empty($_SESSION['admin_user_id'])) {
    if (adminSessionExpired()) {
        expireAdminSession();
        $error = 'Sesi admin berakhir. Silakan masuk kembali.';
        unset($_SESSION['admin_auth_notice']);
    } else {
        header('Location: ./', true, 303);
        exit;
    }
}

$pendingUserId = (int) ($_SESSION['admin_pending_user_id'] ?? 0);
$pendingUsername = (string) ($_SESSION['admin_pending_username'] ?? '');
$pendingSetupSecret = is_string($_SESSION['admin_pending_mfa_secret'] ?? null)
    ? $_SESSION['admin_pending_mfa_secret']
    : '';
$hasPendingLogin = $pendingUserId > 0;
if ($hasPendingLogin) {
    [$pendingUsernameHash, $currentIpHash] = adminLoginIdentity($pendingUsername);
    if (time() - (int) ($_SESSION['admin_pending_started_at'] ?? 0) >= ADMIN_MFA_PENDING_TIMEOUT_SECONDS
        || !hash_equals((string) ($_SESSION['admin_pending_ip_hash'] ?? ''), $currentIpHash)) {
        clearAdminPendingLogin();
        $pendingUserId = 0;
        $pendingUsername = '';
        $pendingSetupSecret = '';
        $hasPendingLogin = false;
        $error = 'Proses login kedaluwarsa. Silakan mulai kembali.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyAdminCsrfToken($_POST['csrf_token'] ?? null);
        $stage = is_string($_POST['stage'] ?? null) ? $_POST['stage'] : 'password';

        if ($stage === 'mfa') {
            if (!$hasPendingLogin) {
                $error = 'Proses login kedaluwarsa. Silakan mulai kembali.';
            } else {
                [$usernameHash, $ipHash] = adminLoginIdentity($pendingUsername);
                $db = db();
                if (adminLoginLockRemaining($db, $usernameHash, $ipHash) > 0) {
                    clearAdminPendingLogin();
                    $error = 'Terlalu banyak percobaan gagal. Coba lagi setelah 15 menit.';
                } else {
                    $statement = $db->prepare(
                        'SELECT id, username, mfa_secret, mfa_last_counter
                         FROM admin_users WHERE id = ? LIMIT 1'
                    );
                    $statement->execute([$pendingUserId]);
                    $admin = $statement->fetch();
                    if (!$admin) {
                        clearAdminPendingLogin();
                        $error = 'Proses login tidak valid. Silakan mulai kembali.';
                    } else {
                        $isSetup = $pendingSetupSecret !== '';
                        $secret = $isSetup
                            ? $pendingSetupSecret
                            : decryptAdminMfaSecret((string) $admin['mfa_secret']);
                        $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
                        $lastCounter = $isSetup || $admin['mfa_last_counter'] === null
                            ? null
                            : (int) $admin['mfa_last_counter'];
                        $counter = verifyAdminTotpCode($secret, $code, $lastCounter);

                        if ($counter === null) {
                            $isLocked = recordAdminLoginFailure($db, $usernameHash, $ipHash);
                            if ($isLocked) {
                                clearAdminPendingLogin();
                            }
                            $error = $isLocked
                                ? 'Terlalu banyak percobaan gagal. Coba lagi setelah 15 menit.'
                                : 'Kode MFA tidak valid. Periksa aplikasi authenticator lalu coba lagi.';
                        } else {
                            if ($isSetup) {
                                $update = $db->prepare(
                                    'UPDATE admin_users SET mfa_secret = ?, mfa_last_counter = ?
                                     WHERE id = ? AND mfa_secret IS NULL'
                                );
                                $update->execute([
                                    encryptAdminMfaSecret($secret),
                                    $counter,
                                    $pendingUserId,
                                ]);
                            } else {
                                $update = $db->prepare(
                                    'UPDATE admin_users SET mfa_last_counter = ?
                                     WHERE id = ? AND (mfa_last_counter IS NULL OR mfa_last_counter < ?)'
                                );
                                $update->execute([$counter, $pendingUserId, $counter]);
                            }

                            if ($update->rowCount() !== 1) {
                                $isLocked = recordAdminLoginFailure($db, $usernameHash, $ipHash);
                                $error = $isLocked
                                    ? 'Terlalu banyak percobaan gagal. Coba lagi setelah 15 menit.'
                                    : 'Kode MFA sudah digunakan atau proses setup berubah. Coba lagi.';
                                if ($isLocked || $isSetup) {
                                    clearAdminPendingLogin();
                                }
                            } else {
                                clearAdminLoginFailures($db, $usernameHash, $ipHash);
                                completeAdminLogin((int) $admin['id'], (string) $admin['username']);
                                header('Location: ./', true, 303);
                                exit;
                            }
                        }
                    }
                }
            }
        } elseif ($stage === 'password' && !$hasPendingLogin) {
            $username = trim(is_string($_POST['username'] ?? null) ? $_POST['username'] : '');
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            [$usernameHash, $ipHash] = adminLoginIdentity($username);
            $db = db();

            if (adminLoginLockRemaining($db, $usernameHash, $ipHash) > 0) {
                $error = 'Terlalu banyak percobaan gagal. Coba lagi setelah 15 menit.';
            } else {
                $statement = $db->prepare(
                    'SELECT id, username, password_hash, mfa_secret
                     FROM admin_users WHERE username = ? LIMIT 1'
                );
                $statement->execute([$username]);
                $admin = $statement->fetch();

                if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
                    $isLocked = recordAdminLoginFailure($db, $usernameHash, $ipHash);
                    $error = $isLocked
                        ? 'Terlalu banyak percobaan gagal. Coba lagi setelah 15 menit.'
                        : 'Username atau password tidak sesuai.';
                } else {
                    adminMfaEncryptionKey();
                    $mfaSecret = $admin['mfa_secret'] === null
                        ? adminBase32Encode(random_bytes(20))
                        : '';
                    if ($admin['mfa_secret'] !== null) {
                        decryptAdminMfaSecret((string) $admin['mfa_secret']);
                    }

                    session_regenerate_id(true);
                    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
                    $_SESSION['admin_pending_user_id'] = (int) $admin['id'];
                    $_SESSION['admin_pending_username'] = (string) $admin['username'];
                    $_SESSION['admin_pending_ip_hash'] = $ipHash;
                    $_SESSION['admin_pending_started_at'] = time();
                    if ($mfaSecret !== '') {
                        $_SESSION['admin_pending_mfa_secret'] = $mfaSecret;
                    } else {
                        unset($_SESSION['admin_pending_mfa_secret']);
                    }

                    header('Location: ./login', true, 303);
                    exit;
                }
            }
        } else {
            $error = 'Proses login tidak valid. Silakan mulai kembali.';
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$pendingUserId = (int) ($_SESSION['admin_pending_user_id'] ?? 0);
$pendingUsername = (string) ($_SESSION['admin_pending_username'] ?? '');
$pendingSetupSecret = is_string($_SESSION['admin_pending_mfa_secret'] ?? null)
    ? $_SESSION['admin_pending_mfa_secret']
    : '';
$hasPendingLogin = $pendingUserId > 0;
$otpAuthUri = '';
if ($hasPendingLogin && $pendingSetupSecret !== '') {
    $accountLabel = rawurlencode('NTB Jelajah:' . $pendingUsername);
    $issuer = rawurlencode('NTB Jelajah');
    $otpAuthUri = "otpauth://totp/$accountLabel?secret=$pendingSetupSecret&issuer=$issuer&algorithm=SHA1&digits=6&period=30";
}
$qrCodeDataUri = $otpAuthUri !== '' ? (new QRCode())->render($otpAuthUri) : '';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Masuk Admin - NTB Jelajah</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
</head>
<body class="login-page">
  <main class="login-card<?= $pendingSetupSecret !== '' ? ' login-card-mfa-setup' : '' ?>">
    <a class="admin-brand" href="../"><span class="brand-mark">N</span><span>NTB <strong>Jelajah</strong></span></a>
    <span class="admin-eyebrow">Area pengelola</span>
    <h1><?= $hasPendingLogin ? 'Verifikasi MFA' : 'Masuk ke dashboard' ?></h1>
    <p>Kelola kelengkapan informasi destinasi wisata dan UMKM.</p>
    <?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><?= adminEscape($error) ?></div><?php endif; ?>
    <?php if ($hasPendingLogin): ?>
      <?php if ($pendingSetupSecret !== ''): ?>
        <div class="mfa-setup-layout">
          <div class="mfa-setup-details">
            <p>Pindai QR ini dengan aplikasi authenticator. Jika tidak bisa memindai, masukkan kunci secara manual. Kunci hanya ditampilkan selama proses setup ini.</p>
            <p><strong>Akun:</strong> <?= adminEscape($pendingUsername) ?></p>
            <p><strong>Kunci setup:</strong> <code><?= adminEscape($pendingSetupSecret) ?></code></p>
            <details><summary>Tampilkan URI setup</summary><p><code class="mfa-setup-uri"><?= adminEscape($otpAuthUri) ?></code></p></details>
          </div>
          <div class="mfa-setup-qr"><img src="<?= htmlspecialchars($qrCodeDataUri, ENT_QUOTES, 'UTF-8') ?>" alt="QR code setup authenticator"></div>
        </div>
      <?php else: ?>
        <p>Masukkan kode 6 digit dari aplikasi authenticator untuk <?= adminEscape($pendingUsername) ?>.</p>
      <?php endif; ?>
      <form method="post" class="login-form">
        <input type="hidden" name="csrf_token" value="<?= adminEscape(adminCsrfToken()) ?>">
        <input type="hidden" name="stage" value="mfa">
        <label>Kode authenticator
          <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
        </label>
        <button class="button button-primary" type="submit"><?= $pendingSetupSecret !== '' ? 'Aktifkan MFA & masuk' : 'Verifikasi & masuk' ?></button>
      </form>
    <?php else: ?>
      <form method="post" class="login-form">
        <input type="hidden" name="csrf_token" value="<?= adminEscape(adminCsrfToken()) ?>">
        <input type="hidden" name="stage" value="password">
        <label>Username<input name="username" autocomplete="username" required autofocus maxlength="64"></label>
        <label>Password<input type="password" name="password" autocomplete="current-password" required maxlength="1024"></label>
        <button class="button button-primary" type="submit">Masuk</button>
      </form>
    <?php endif; ?>
    <a class="back-link" href="../">← Kembali ke website</a>
  </main>
</body>
</html>
