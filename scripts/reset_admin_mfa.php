<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !isset($argv[1]) || !stream_isatty(STDIN)) {
    fwrite(STDERR, "Jalankan secara interaktif: php scripts/reset_admin_mfa.php <username>\n");
    exit(1);
}

$username = trim((string) $argv[1]);
if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $username)) {
    fwrite(STDERR, "Username harus 3-64 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.\n");
    exit(1);
}

fwrite(STDOUT, "Untuk mereset MFA akun \"$username\", ketik username tersebut: ");
$confirmation = trim((string) fgets(STDIN));
if (!hash_equals($username, $confirmation)) {
    fwrite(STDERR, "Konfirmasi tidak cocok. MFA tidak diubah.\n");
    exit(1);
}

require_once __DIR__ . '/../includes/db.php';
$db = db();
$lookup = $db->prepare('SELECT id FROM admin_users WHERE username = ? LIMIT 1');
$lookup->execute([$username]);
$userId = $lookup->fetchColumn();
if ($userId === false) {
    fwrite(STDERR, "Akun admin tidak ditemukan.\n");
    exit(1);
}

$update = $db->prepare(
    'UPDATE admin_users SET mfa_secret = NULL, mfa_last_counter = NULL WHERE id = ?'
);
$update->execute([(int) $userId]);
fwrite(STDOUT, "MFA direset untuk $username. Akun harus setup authenticator kembali saat login berikutnya.\n");
