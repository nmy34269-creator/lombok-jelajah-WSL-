<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const ADMIN_LOGIN_FAILURE_LIMIT = 5;
const ADMIN_LOGIN_WINDOW_SECONDS = 900;
const ADMIN_IDLE_TIMEOUT_SECONDS = 900;
const ADMIN_ABSOLUTE_SESSION_SECONDS = 28800;
const ADMIN_MFA_PENDING_TIMEOUT_SECONDS = 300;

function adminSessionCookiePath(): string
{
    $scriptDirectory = dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'));
    return $scriptDirectory === '.' || $scriptDirectory === DIRECTORY_SEPARATOR
        ? '/admin'
        : rtrim($scriptDirectory, '/');
}

function startAdminSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) ADMIN_ABSOLUTE_SESSION_SECONDS);
    session_name('lombok_admin_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => adminSessionCookiePath(),
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
}

function clearAdminPendingLogin(): void
{
    unset(
        $_SESSION['admin_pending_user_id'],
        $_SESSION['admin_pending_username'],
        $_SESSION['admin_pending_ip_hash'],
        $_SESSION['admin_pending_started_at'],
        $_SESSION['admin_pending_mfa_secret']
    );
}

function adminSessionExpired(): bool
{
    $now = time();
    $authenticatedAt = (int) ($_SESSION['admin_authenticated_at'] ?? 0);
    $lastActivityAt = (int) ($_SESSION['admin_last_activity_at'] ?? 0);

    return $authenticatedAt < 1
        || $lastActivityAt < 1
        || $now - $lastActivityAt >= ADMIN_IDLE_TIMEOUT_SECONDS
        || $now - $authenticatedAt >= ADMIN_ABSOLUTE_SESSION_SECONDS;
}

function expireAdminSession(): void
{
    unset(
        $_SESSION['admin_user_id'],
        $_SESSION['admin_username'],
        $_SESSION['admin_authenticated_at'],
        $_SESSION['admin_last_activity_at']
    );
    clearAdminPendingLogin();
    session_regenerate_id(true);
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['admin_auth_notice'] = 'Sesi admin berakhir. Silakan masuk kembali.';
}

function destroyAdminSession(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

function requireAdmin(): void
{
    startAdminSession();
    if (empty($_SESSION['admin_user_id'])) {
        header('Location: login', true, 303);
        exit;
    }
    if (adminSessionExpired()) {
        expireAdminSession();
        header('Location: login', true, 303);
        exit;
    }

    $_SESSION['admin_last_activity_at'] = time();
}

function adminCsrfToken(): string
{
    startAdminSession();
    $_SESSION['admin_csrf_token'] ??= bin2hex(random_bytes(32));
    return $_SESSION['admin_csrf_token'];
}

function verifyAdminCsrfToken(mixed $token): void
{
    if (!is_string($token) || !isset($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $token)) {
        http_response_code(400);
        throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

function adminLoginIdentity(string $username): array
{
    $ipAddress = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);
    return [
        hash('sha256', strtolower(trim($username))),
        hash('sha256', is_string($ipAddress) ? $ipAddress : 'unknown'),
    ];
}

function adminLoginLockRemaining(PDO $db, string $usernameHash, string $ipHash): int
{
    $statement = $db->prepare(
        'SELECT locked_until FROM admin_login_attempts WHERE username_hash = ? AND ip_hash = ?'
    );
    $statement->execute([$usernameHash, $ipHash]);
    $lockedUntil = $statement->fetchColumn();

    return $lockedUntil === false || $lockedUntil === null
        ? 0
        : max(0, (int) $lockedUntil - time());
}

function recordAdminLoginFailure(PDO $db, string $usernameHash, string $ipHash): bool
{
    $now = time();
    $db->beginTransaction();
    try {
        $insert = $db->prepare(
            'INSERT INTO admin_login_attempts
                (username_hash, ip_hash, failed_attempts, window_started_at, locked_until)
             VALUES (?, ?, 0, ?, NULL)
             ON DUPLICATE KEY UPDATE username_hash = admin_login_attempts.username_hash'
        );
        $insert->execute([$usernameHash, $ipHash, $now]);

        $select = $db->prepare(
            'SELECT failed_attempts, window_started_at, locked_until
             FROM admin_login_attempts
             WHERE username_hash = ? AND ip_hash = ?
             FOR UPDATE'
        );
        $select->execute([$usernameHash, $ipHash]);
        $attempt = $select->fetch();
        if (!$attempt) {
            throw new RuntimeException('Status pembatasan login tidak dapat dibaca.');
        }

        $attempts = (int) $attempt['failed_attempts'];
        $windowStartedAt = (int) $attempt['window_started_at'];
        $lockedUntil = $attempt['locked_until'] === null ? null : (int) $attempt['locked_until'];
        if ($now - $windowStartedAt >= ADMIN_LOGIN_WINDOW_SECONDS
            || ($lockedUntil !== null && $lockedUntil <= $now)) {
            $attempts = 0;
            $windowStartedAt = $now;
        }

        $attempts = min(ADMIN_LOGIN_FAILURE_LIMIT, $attempts + 1);
        $newLockedUntil = $attempts >= ADMIN_LOGIN_FAILURE_LIMIT
            ? $now + ADMIN_LOGIN_WINDOW_SECONDS
            : null;
        $update = $db->prepare(
            'UPDATE admin_login_attempts
             SET failed_attempts = ?, window_started_at = ?, locked_until = ?
             WHERE username_hash = ? AND ip_hash = ?'
        );
        $update->execute([$attempts, $windowStartedAt, $newLockedUntil, $usernameHash, $ipHash]);
        $db->commit();

        $cleanup = $db->prepare('DELETE FROM admin_login_attempts WHERE window_started_at < ?');
        $cleanup->execute([$now - 86400]);
        return $newLockedUntil !== null;
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }
}

function clearAdminLoginFailures(PDO $db, string $usernameHash, string $ipHash): void
{
    $statement = $db->prepare(
        'DELETE FROM admin_login_attempts WHERE username_hash = ? AND ip_hash = ?'
    );
    $statement->execute([$usernameHash, $ipHash]);
}

function adminBase32Encode(string $value): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $encoded = '';
    $buffer = 0;
    $bits = 0;

    for ($index = 0, $length = strlen($value); $index < $length; $index++) {
        $buffer = ($buffer << 8) | ord($value[$index]);
        $bits += 8;
        while ($bits >= 5) {
            $bits -= 5;
            $encoded .= $alphabet[($buffer >> $bits) & 31];
        }
        $buffer &= (1 << $bits) - 1;
    }
    if ($bits > 0) {
        $encoded .= $alphabet[($buffer << (5 - $bits)) & 31];
    }
    return $encoded;
}

function adminBase32Decode(string $value): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $value = strtoupper(rtrim($value, '='));
    $decoded = '';
    $buffer = 0;
    $bits = 0;

    for ($index = 0, $length = strlen($value); $index < $length; $index++) {
        $digit = strpos($alphabet, $value[$index]);
        if ($digit === false) {
            throw new RuntimeException('Secret MFA tidak valid.');
        }
        $buffer = ($buffer << 5) | $digit;
        $bits += 5;
        if ($bits >= 8) {
            $bits -= 8;
            $decoded .= chr(($buffer >> $bits) & 255);
        }
        $buffer &= (1 << $bits) - 1;
    }
    return $decoded;
}

function adminTotpCode(string $secret, int $counter): string
{
    if ($counter < 0) {
        throw new RuntimeException('Penghitung MFA tidak valid.');
    }
    $key = adminBase32Decode($secret);
    $message = pack('N2', intdiv($counter, 4294967296), $counter % 4294967296);
    $hash = hash_hmac('sha1', $message, $key, true);
    $offset = ord($hash[strlen($hash) - 1]) & 0x0f;
    $binary = ((ord($hash[$offset]) & 0x7f) << 24)
        | (ord($hash[$offset + 1]) << 16)
        | (ord($hash[$offset + 2]) << 8)
        | ord($hash[$offset + 3]);

    return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
}

function verifyAdminTotpCode(string $secret, string $code, ?int $lastCounter = null): ?int
{
    if (!preg_match('/^\d{6}$/D', $code)) {
        return null;
    }

    $currentCounter = intdiv(time(), 30);
    for ($counter = max(0, $currentCounter - 1); $counter <= $currentCounter + 1; $counter++) {
        if (($lastCounter === null || $counter > $lastCounter)
            && hash_equals(adminTotpCode($secret, $counter), $code)) {
            return $counter;
        }
    }
    return null;
}

function adminMfaEncryptionKey(): string
{
    $configuredKey = getenv('ADMIN_MFA_ENCRYPTION_KEY');
    if (!is_string($configuredKey) || $configuredKey === '') {
        $configuredKey = $_SERVER['ADMIN_MFA_ENCRYPTION_KEY'] ?? null;
    }
    if (!is_string($configuredKey) || $configuredKey === '') {
        $secretFiles = [dirname(__DIR__) . '/admin-secrets.php'];
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
        if (is_string($documentRoot) && $documentRoot !== '') {
            $secretFiles[] = dirname($documentRoot) . '/admin-secrets.php';
        }

        foreach (array_unique($secretFiles) as $secretFile) {
            if (is_file($secretFile)) {
                $secretConfig = require $secretFile;
                if (!is_array($secretConfig)) {
                    throw new RuntimeException('File konfigurasi secret admin tidak valid.');
                }
                $configuredKey = $secretConfig['ADMIN_MFA_ENCRYPTION_KEY'] ?? null;
                break;
            }
        }
    }
    $key = is_string($configuredKey) ? base64_decode($configuredKey, true) : false;
    if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')
        || !is_string($key) || strlen($key) !== 32) {
        throw new RuntimeException(
            'MFA belum dikonfigurasi. Admin server perlu mengatur ADMIN_MFA_ENCRYPTION_KEY.'
        );
    }
    return $key;
}

function encryptAdminMfaSecret(string $secret): string
{
    $nonce = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $secret,
        'aes-256-gcm',
        adminMfaEncryptionKey(),
        OPENSSL_RAW_DATA,
        $nonce,
        $tag
    );
    if (!is_string($ciphertext) || strlen($tag) !== 16) {
        throw new RuntimeException('Secret MFA tidak dapat diamankan.');
    }
    return 'v1:' . base64_encode($nonce . $tag . $ciphertext);
}

function decryptAdminMfaSecret(string $encryptedSecret): string
{
    if (!str_starts_with($encryptedSecret, 'v1:')) {
        throw new RuntimeException('Format secret MFA tidak dikenal.');
    }
    $payload = base64_decode(substr($encryptedSecret, 3), true);
    if (!is_string($payload) || strlen($payload) <= 28) {
        throw new RuntimeException('Secret MFA tersimpan tidak valid.');
    }

    $secret = openssl_decrypt(
        substr($payload, 28),
        'aes-256-gcm',
        adminMfaEncryptionKey(),
        OPENSSL_RAW_DATA,
        substr($payload, 0, 12),
        substr($payload, 12, 16)
    );
    if (!is_string($secret)) {
        throw new RuntimeException('Secret MFA tidak dapat dibuka. Periksa konfigurasi kunci MFA.');
    }
    return $secret;
}

function completeAdminLogin(int $userId, string $username): void
{
    session_regenerate_id(true);
    clearAdminPendingLogin();
    unset($_SESSION['admin_auth_notice']);
    $_SESSION['admin_user_id'] = $userId;
    $_SESSION['admin_username'] = $username;
    $_SESSION['admin_authenticated_at'] = time();
    $_SESSION['admin_last_activity_at'] = time();
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

function adminEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
