<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Jalankan: php scripts/create_admin.php <username>\n");
    exit(1);
}

$username = trim((string) $argv[1]);
if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $username)) {
    fwrite(STDERR, "Username harus 3-64 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.\n");
    exit(1);
}
if (!function_exists('shell_exec') || !function_exists('exec') || !stream_isatty(STDIN)) {
    fwrite(STDERR, "Terminal interaktif diperlukan untuk memasukkan password dengan aman.\n");
    exit(1);
}

$terminalMode = trim((string) shell_exec('stty -g'));
if ($terminalMode === '') {
    fwrite(STDERR, "Tidak dapat mengatur terminal untuk input password.\n");
    exit(1);
}

fwrite(STDOUT, "Password admin (minimal 12 karakter): ");
exec('stty -echo', $output, $status);
if ($status !== 0) {
    fwrite(STDERR, "Tidak dapat menyembunyikan input password.\n");
    exit(1);
}
try {
    $password = rtrim((string) fgets(STDIN), "\r\n");
} finally {
    exec('stty ' . escapeshellarg($terminalMode));
    fwrite(STDOUT, PHP_EOL);
}

if (strlen($password) < 12) {
    fwrite(STDERR, "Password minimal 12 karakter.\n");
    exit(1);
}

require_once __DIR__ . '/../includes/db.php';
$statement = db()->prepare(
    'INSERT INTO admin_users (username, password_hash) VALUES (?, ?)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)'
);
$statement->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
fwrite(STDOUT, "Akun admin berhasil dibuat atau diperbarui: $username\n");
