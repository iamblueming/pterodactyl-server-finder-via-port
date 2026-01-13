<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

/**
 * ENV helpers
 */
function env_bool(string $key, bool $default = false): bool {
    $v = $_ENV[$key] ?? $_SERVER[$key] ?? null;
    if ($v === null) return $default;
    return in_array(strtolower((string)$v), ['1','true','yes','on'], true);
}

function env_int(string $key, int $default): int {
    $v = $_ENV[$key] ?? $_SERVER[$key] ?? null;
    if ($v === null) return $default;
    return max(0, (int)$v);
}

function env_str(string $key, string $default = ''): string {
    $v = $_ENV[$key] ?? $_SERVER[$key] ?? null;
    return ($v === null || $v === '') ? $default : (string)$v;
}

/**
 * Basic app config
 */
function app_env(): string {
    return env_str('APP_ENV', 'production');
}

function app_debug(): bool {
    return env_bool('APP_DEBUG', false);
}

function is_https_request(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    $xfp = (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
    if (strtolower($xfp) === 'https') return true;
    return false;
}

/**
 * Lock this finder website to APP_URL.
 * - Ensures scheme is https and host matches APP_URL host.
 * - If mismatch, returns 400 (prevents host-header tricks / misrouting).
 */
function enforce_app_url_lock(): void {
    $appUrl = env_str('APP_URL', '');
    if ($appUrl === '') {
        http_response_code(500);
        exit('APP_URL is not set');
    }

    $p = parse_url($appUrl);
    $expectedScheme = strtolower((string)($p['scheme'] ?? ''));
    $expectedHost = strtolower((string)($p['host'] ?? ''));

    if ($expectedScheme !== 'https' || $expectedHost === '') {
        http_response_code(500);
        exit('APP_URL must be a valid https URL with a host');
    }

    // Compare against request host (strip port)
    $hostHeader = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $actualHost = explode(':', $hostHeader)[0];

    if ($actualHost !== $expectedHost) {
        http_response_code(400);
        exit('Invalid Host header');
    }

    // Enforce https (redirect to https APP_URL preserving path/query)
    if (!is_https_request()) {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: ' . rtrim($appUrl, '/') . $uri, true, 302);
        exit;
    }
}

/**
 * Lock PT base URL to a single allowed host via env.
 * - PT_BASE_URL must be https URL.
 * - Host must match PT_ALLOWED_HOST (defaults to maincontrol.sh if unset).
 */
function pt_base_url(): string {
    $base = rtrim(env_str('PT_BASE_URL', ''), '/');
    if ($base === '') {
        http_response_code(500);
        exit('PT_BASE_URL is not set');
    }

    $allowedHost = strtolower(env_str('PT_ALLOWED_HOST', 'maincontrol.sh'));

    $p = parse_url($base);
    $scheme = strtolower((string)($p['scheme'] ?? ''));
    $host = strtolower((string)($p['host'] ?? ''));

    if ($scheme !== 'https' || $host === '') {
        http_response_code(500);
        exit('PT_BASE_URL must be a valid https URL');
    }

    if ($host !== $allowedHost) {
        http_response_code(500);
        exit('PT_BASE_URL host is not allowed');
    }

    return $base;
}

function verify_ssl(): bool {
    // Keep true in production; do not disable unless you manage trust correctly.
    return env_bool('VERIFY_SSL', true);
}

/**
 * Logging
 */
function log_error(string $message, array $context = []): void {
    $dir = dirname(__DIR__) . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $file = $dir . '/app.log';

    $line = '[' . date('c') . '] ' . $message;
    if (!empty($context)) {
        $line .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    $line .= PHP_EOL;

    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
}

/**
 * Start session with hardened cookie flags.
 */
enforce_app_url_lock();

$secureCookie = is_https_request();
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $secureCookie,
    'httponly' => true,
    'samesite' => 'Lax',
]);

session_start();

/**
 * Idle timeout
 */
$idleLimit = env_int('SESSION_IDLE_SECONDS', 1800); // default 30 minutes
$now = time();
if (isset($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity']) > $idleLimit) {
    session_destroy();
    header('Location: /login.php', true, 302);
    exit;
}
$_SESSION['last_activity'] = $now;

/**
 * CSRF
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf'];
}

function csrf_verify(): void {
    $t = (string)($_POST['csrf'] ?? '');
    $s = (string)($_SESSION['csrf'] ?? '');
    if ($t === '' || $s === '' || !hash_equals($s, $t)) {
        http_response_code(403);
        exit('CSRF validation failed.');
    }
}

/**
 * Pterodactyl API request (Client API)
 */
function pt_request(string $method, string $path, string $bearer, array $query = []): array {
    $url = pt_base_url() . $path;
    if (!empty($query)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $bearer,
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => verify_ssl(),
        CURLOPT_SSL_VERIFYHOST => verify_ssl() ? 2 : 0,
    ]);

    $body = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('cURL error: ' . $err);
    }

    $json = json_decode($body, true);
    if (!is_array($json)) {
        throw new RuntimeException("Invalid JSON from panel (HTTP $code)");
    }

    if ($code < 200 || $code >= 300) {
        $detail = $json['errors'][0]['detail'] ?? ('HTTP ' . $code);
        throw new RuntimeException('Panel API error: ' . $detail);
    }

    return $json;
}

/**
 * Verify login and optionally re-check admin status from the panel.
 */
function require_login(bool $recheckAdmin = true): void {
    if (empty($_SESSION['pt_api_key'])) {
        header('Location: /login.php', true, 302);
        exit;
    }

    // Enforce admin-only sessions even if someone tampers with session data.
    if (empty($_SESSION['pt_is_admin'])) {
        session_destroy();
        header('Location: /login.php', true, 302);
        exit;
    }

    if ($recheckAdmin) {
        // Re-check admin status every N seconds.
        $ttl = env_int('ACCOUNT_RECHECK_TTL', 300); // 5 minutes default
        $last = (int)($_SESSION['pt_account_checked_at'] ?? 0);

        if (time() - $last > $ttl) {
            try {
                $key = (string)$_SESSION['pt_api_key'];
                $me = pt_request('GET', '/api/client/account', $key);
                $attrs = $me['attributes'] ?? [];
                $isAdmin = (bool)($attrs['admin'] ?? false);

                if (!$isAdmin) {
                    // If admin revoked, immediately kill session.
                    log_error('Admin check failed (revoked)', ['user' => ($_SESSION['pt_user_label'] ?? '')]);
                    session_destroy();
                    header('Location: /login.php', true, 302);
                    exit;
                }

                $_SESSION['pt_is_admin'] = true;
                $_SESSION['pt_user_label'] = ($attrs['username'] ?? 'user') . ' / ' . ($attrs['email'] ?? '');
                $_SESSION['pt_account_checked_at'] = time();
            } catch (Throwable $e) {
                log_error('Account recheck failed', ['error' => $e->getMessage()]);
                session_destroy();
                header('Location: /login.php', true, 302);
                exit;
            }
        }
    }
}

/**
 * Generic error response (prevents leaking internals to users)
 */
function user_error_response(int $status, string $publicMessage, ?Throwable $e = null): void {
    http_response_code($status);
    if ($e) {
        log_error($publicMessage, ['error' => $e->getMessage()]);
    }
    exit($publicMessage);
}

function pt_app_api_key(): string {
    $k = env_str('PT_APP_API_KEY', '');
    if ($k === '') {
        http_response_code(500);
        exit('PT_APP_API_KEY is not set');
    }
    return $k;
}

function pt_app_request(string $method, string $path, array $query = []): array {
    $url = pt_base_url() . $path;
    if (!empty($query)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . pt_app_api_key(),
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => verify_ssl(),
        CURLOPT_SSL_VERIFYHOST => verify_ssl() ? 2 : 0,
    ]);

    $body = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('cURL error: ' . $err);
    }

    $json = json_decode($body, true);
    if (!is_array($json)) {
        throw new RuntimeException("Invalid JSON from panel (HTTP $code)");
    }

    if ($code < 200 || $code >= 300) {
        $detail = $json['errors'][0]['detail'] ?? ('HTTP ' . $code);
        throw new RuntimeException('Panel API error: ' . $detail);
    }

    return $json;
}
