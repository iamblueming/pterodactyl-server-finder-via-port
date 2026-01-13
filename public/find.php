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
    warning_and_close("Invalid port: {$port}", 2);
}

$isAdmin = (bool)($_SESSION['pt_is_admin'] ?? false);
if ($mode === 'admin' && !$isAdmin) {
    warning_and_close('Admin access required.', 2);
}

$key = (string)$_SESSION['pt_api_key'];

try {
    $foundIdentifier = null;
    $foundInternalId = null;

    // Scan all pages for allocations matching the port
    $page = 1;
    $maxPages = env_int('MAX_SCAN_PAGES', 100); // increase if you have a lot of servers

    while ($page <= $maxPages) {
        $query = [
            'include' => 'allocations',
            'page'    => $page,
        ];

        /**
         * NOTE:
         * Some panels do NOT support `type=admin-all` on the client endpoint.
         * If yours does not, remove this block.
         */
        if ($isAdmin) {
            $query['type'] = 'admin-all';
        }

        $resp = pt_request('GET', '/api/client', $key, $query);
        $servers = $resp['data'] ?? [];

        foreach ($servers as $srv) {
            $attrs = $srv['attributes'] ?? [];
            $rels  = $attrs['relationships'] ?? [];
            $allocs = $rels['allocations']['data'] ?? [];

            foreach ($allocs as $a) {
                $aport = (int)($a['attributes']['port'] ?? 0);
                if ($aport === $port) {
                    $foundIdentifier = (string)($attrs['identifier'] ?? '');
                    $foundInternalId = (string)($attrs['internal_id'] ?? '');
                    break 3;
                }
            }
        }

        // Stop if no more pages
        $pagination = $resp['meta']['pagination'] ?? null;
        if (is_array($pagination)) {
            $totalPages = (int)($pagination['total_pages'] ?? 1);
            if ($page >= $totalPages) break;
        } else {
            if (count($servers) === 0) break;
        }

        $page++;
    }

    if (!$foundIdentifier || !$foundInternalId) {
        // Not allocated / not visible to this key / not found
        warning_and_close("No server found under port {$port}.", 2);
    }

    $base = pt_base_url();
    $url = ($mode === 'admin')
        ? ($base . '/admin/servers/view/' . rawurlencode($foundInternalId))
        : ($base . '/server/' . rawurlencode($foundIdentifier));

    header('Location: ' . $url, true, 302);
    exit;

} catch (Throwable $e) {
    // Do not leak internals; log and show a friendly error that also closes.
    log_error('find.php failed', ['error' => $e->getMessage(), 'mode' => $mode, 'port' => $port]);
    warning_and_close('An internal error occurred. Please try again.', 2);
}

/**
 * Shows a simple warning page in the new tab and closes it after N seconds.
 * Note: window.close() generally works when the tab was opened via user action (your "Go" button).
 */
function warning_and_close(string $message, int $seconds): void {
    $seconds = max(1, min($seconds, 10));
    $safe = htmlspecialchars($message, ENT_QUOTES);

    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');

    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>No server found</title>';
    echo '<style>
        body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#fff;}
        .card{max-width:640px;width:100%;border:1px solid #ddd;border-radius:16px;padding:22px;}
        h1{margin:0 0 10px 0;font-size:20px;}
        p{margin:0;color:#333;line-height:1.45;}
        .muted{margin-top:10px;color:#666;font-size:13px;}
    </style></head><body>';
    echo '<div class="card">';
    echo '<h1>Warning</h1>';
    echo "<p>{$safe}</p>";
    echo '<div class="muted">This tab will close automatically in ' . $seconds . ' seconds.</div>';
    echo '</div>';
    echo '<script>
        setTimeout(function(){
            try { window.close(); } catch(e) {}
            // If browser blocks window.close(), redirect to a blank page to reduce clutter
            setTimeout(function(){ location.href = "about:blank"; }, 200);
        }, ' . ($seconds * 1000) . ');
    </script>';
    echo '</body></html>';
    exit;
}
