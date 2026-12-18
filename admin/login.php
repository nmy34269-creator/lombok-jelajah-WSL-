<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-auth.php';
startAdminSession();

if (!empty($_SESSION['admin_user_id'])) {
    header('Location: index.php', true, 303);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyAdminCsrfToken($_POST['csrf_token'] ?? null);
        $username = trim(is_string($_POST['username'] ?? null) ? $_POST['username'] : '');
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $statement = db()->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = ? LIMIT 1');
        $statement->execute([$username]);
        $admin = $statement->fetch();

        if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
            $error = 'Username atau password tidak sesuai.';
        } else {
            session_regenerate_id(true);
            $_SESSION['admin_user_id'] = (int) $admin['id'];
            $_SESSION['admin_username'] = (string) $admin['username'];
            header('Location: index.php', true, 303);
            exit;
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}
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
  <main class="login-card">
    <a class="admin-brand" href="../index.php"><span class="brand-mark">N</span><span>NTB <strong>Jelajah</strong></span></a>
    <span class="admin-eyebrow">Area pengelola</span>
    <h1>Masuk ke dashboard</h1>
    <p>Kelola kelengkapan informasi destinasi wisata dan UMKM.</p>
    <?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <form method="post" class="login-form">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(adminCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
      <label>Username<input name="username" autocomplete="username" required autofocus maxlength="64"></label>
      <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
      <button class="button button-primary" type="submit">Masuk</button>
    </form>
    <a class="back-link" href="../index.php">← Kembali ke website</a>
  </main>
</body>
</html>
