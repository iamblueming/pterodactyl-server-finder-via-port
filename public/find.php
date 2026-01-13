<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require_login(true);

$mode = (string)($_GET['mode'] ?? 'client');
$port = (int)($_GET['port'] ?? 0);

if (!in_array($mode, ['client', 'admin'], true)) {
    user_error_response(400, 'Invalid mode.');
}

if ($port < 1 || $port > 65535) {
    user_error_response(400, 'Invalid port.');
}

$isAdmin = (bool)($_SESSION['pt_is_admin'] ?? false);
if ($mode === 'admin' && !$isAdmin) {
    user_error_response(403, 'Admin access required.');
}

$key = (string)$_SESSION['pt_api_key'];
$ttl = env_int('SERVER_LIST_TTL', 30); // slightly higher default is safer for panel load

try {
    $now = time();
    $cachedAt = (int)($_SESSION['servers_cache_at'] ?? 0);
    $servers = $_SESSION['servers_cache'] ?? null;

    if (!is_array($servers) || ($now - $cachedAt) > $ttl) {
        $query = ['include' => 'allocations'];

        // NOTE: If your panel does not support type=admin-all on client API, remove this.
        // Keeping it as optional behavior; any errors are caught below and shown generically.
        if ($isAdmin) {
            $query['type'] = 'admin-all';
        }

        $resp = pt_request('GET', '/api/client', $key, $query);
        $servers = $resp['data'] ?? [];

        $_SESSION['servers_cache'] = $servers;
        $_SESSION['servers_cache_at'] = $now;
    }

    $foundIdentifier = null;
    $foundInternalId = null;

    foreach ($servers as $srv) {
        $attrs = $srv['attributes'] ?? [];
        $rels = $attrs['relationships'] ?? [];
        $allocs = $rels['allocations']['data'] ?? [];

        foreach ($allocs as $a) {
            $aport = (int)($a['attributes']['port'] ?? 0);
            if ($aport === $port) {
                $foundIdentifier = (string)($attrs['identifier'] ?? '');
                $foundInternalId = (string)($attrs['internal_id'] ?? '');
                break 2;
            }
        }
    }

    if (!$foundIdentifier || !$foundInternalId) {
        user_error_response(404, "No server found with port {$port} (within your accessible servers).");
    }

    $base = pt_base_url();
    $url = ($mode === 'admin')
        ? ($base . '/admin/servers/view/' . rawurlencode($foundInternalId))
        : ($base . '/server/' . rawurlencode($foundIdentifier));

    header('Location: ' . $url, true, 302);
    exit;

} catch (Throwable $e) {
    user_error_response(500, 'An internal error occurred. Please try again.', $e);
}
