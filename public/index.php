<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require_login();

$isAdmin = (bool)($_SESSION['pt_is_admin'] ?? false);
$userLabel = (string)($_SESSION['pt_user_label'] ?? '');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>PT Port Finder</title>
  <style>
    body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; margin: 40px; }
    .top { display: flex; justify-content: space-between; align-items: baseline; gap: 16px; flex-wrap: wrap; }
    .card { max-width: 720px; padding: 26px; border: 1px solid #ddd; border-radius: 16px; margin-top: 18px; }
    .big { width: 100%; padding: 18px; font-size: 28px; border-radius: 14px; border: 1px solid #ccc; text-align: center; }
    .row { display: flex; gap: 12px; margin-top: 16px; flex-wrap: wrap; }
    a.btn { display: inline-block; padding: 14px 18px; border-radius: 12px; border: 1px solid #111; text-decoration: none; font-size: 18px; }
    a.primary { background: #111; color: #fff; }
    a.secondary { background: #fff; color: #111; }
    a.disabled { opacity: .45; pointer-events: none; border-color: #999; color: #555; }
    .hint { margin-top: 14px; color: #555; font-size: 14px; line-height: 1.45; }
    .small { color: #666; font-size: 14px; }
  </style>
</head>
<body>
  <div class="top">
    <div>
      <h1>aebb port direct</h1>
      <div class="small">Signed in as: <?= htmlspecialchars($userLabel, ENT_QUOTES) ?><?= $isAdmin ? ' (admin)' : '' ?></div>
    </div>
    <div><a href="/logout.php">Logout</a></div>
  </div>

  <div class="card">
    <input id="port" class="big" inputmode="numeric" placeholder="Enter port (e.g. 25565)" maxlength="5" />

    <div class="row">
      <a id="goClient" class="btn primary" target="_blank" rel="noopener">Go (Client)</a>
      <a id="goAdmin" class="btn secondary <?= $isAdmin ? '' : 'disabled' ?>" target="_blank" rel="noopener">Go (Admin)</a>
    </div>

    <div class="hint">
      Matches against server allocations returned by <code>GET /api/client?include=allocations</code>. :contentReference[oaicite:3]{index=3}
      <br>
      Admin link is only enabled if your account returns <code>admin: true</code> from <code>GET /api/client/account</code>. :contentReference[oaicite:4]{index=4}
    </div>
  </div>

<script>
  const portEl = document.getElementById('port');
  const goClient = document.getElementById('goClient');
  const goAdmin = document.getElementById('goAdmin');

  function updateLinks() {
    const p = (portEl.value || '').replace(/[^\d]/g, '').slice(0, 5);
    portEl.value = p;

    if (!p) {
      goClient.href = '#';
      goAdmin.href = '#';
      return;
    }
    goClient.href = '/find.php?mode=client&port=' + encodeURIComponent(p);
    goAdmin.href  = '/find.php?mode=admin&port=' + encodeURIComponent(p);
  }

  portEl.addEventListener('input', updateLinks);
  updateLinks();
</script>
</body>
</html>
