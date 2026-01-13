<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $key = trim((string)($_POST['api_key'] ?? ''));

    if ($key === '') {
        $error = 'API key is required.';
    } else {
        try {
            $me = pt_request('GET', '/api/client/account', $key);
            $attrs = $me['attributes'] ?? [];
            $isAdmin = (bool)($attrs['admin'] ?? false);

            // Session fixation defense
            session_regenerate_id(true);

            $_SESSION['pt_api_key'] = $key;
            $_SESSION['pt_is_admin'] = $isAdmin;
            $_SESSION['pt_user_label'] = ($attrs['username'] ?? 'user') . ' / ' . ($attrs['email'] ?? '');
            $_SESSION['pt_account_checked_at'] = time();

            // clear cached server list
            unset($_SESSION['servers_cache'], $_SESSION['servers_cache_at']);

            header('Location: /index.php', true, 302);
            exit;
        } catch (Throwable $e) {
            // Do not leak panel details; log server-side.
            log_error('Login failed', ['error' => $e->getMessage()]);
            $error = 'Login failed. Please verify your API key.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>PT Port Finder - Login</title>
  <style>
    body {
  font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
  margin: 0;
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px;
}

.card {
  width: 100%;
  max-width: 560px;
  padding: 24px;
  border: 1px solid #ddd;
  border-radius: 14px;
}

    input { width: 100%; padding: 12px; font-size: 16px; border-radius: 10px; border: 1px solid #ccc; }
    button { margin-top: 12px; padding: 12px 14px; font-size: 16px; border-radius: 10px; border: 1px solid #111; background: #111; color: #fff; cursor: pointer; }
    .err { margin-top: 12px; color: #b00020; }
    .hint { margin-top: 10px; color: #555; font-size: 14px; line-height: 1.4; }
    code { background: #f4f4f4; padding: 2px 6px; border-radius: 6px; }
  </style>
</head>
<body>
  <div class="card">
    <h1>Login</h1>
    <p>Paste your Pterodactyl <strong>Client (Account) API key</strong>.</p>

    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>">
      <input name="api_key" type="password" placeholder="pt client api key" autocomplete="off" />
      <button type="submit">Sign in</button>
    </form>

    <?php if ($error): ?>
      <div class="err"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
    <?php endif; ?>

    <div class="hint">
      Generate the key in Pterodactyl under <code>/account/api</code>.
      For safety: rotate keys if ever exposed and restrict usage where possible.
    </div>
  </div>
</body>
</html>
