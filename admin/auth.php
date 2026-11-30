<?php

require_once dirname(__DIR__) . '/app.php';

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');

function adminSignature(string $payload): string
{
    $secret = getenv('APP_SECRET');
    $username = getenv('ADMIN_USERNAME');
    $hash = getenv('ADMIN_PASSWORD_HASH');
    if (strlen((string) $secret) < 32 || !$username || !$hash || !password_get_info($hash)['algo']) {
        throw new RuntimeException('Admin authentication is not configured');
    }
    return hash_hmac('sha256', $username . "\0" . $hash . "\0" . $payload, $secret);
}

function adminIssueCookie(): void
{
    $expires = time() + 8 * 3600;
    $payload = $expires . '.' . bin2hex(random_bytes(16));
    setcookie('terra_admin', $payload . '.' . adminSignature($payload), cookieOptions('/admin', $expires));
}

function adminSession(): ?string
{
    $cookie = $_COOKIE['terra_admin'] ?? '';
    if (!preg_match('/\A([0-9]{1,12}\.[a-f0-9]{32})\.([a-f0-9]{64})\z/', $cookie, $parts) ||
        (int) $parts[1] <= time() || !hash_equals(adminSignature($parts[1]), $parts[2])) {
        return null;
    }
    return $parts[1];
}

function adminRequireSession(): string
{
    $session = adminSession();
    if ($session === null) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            header('Location: /admin/login.php');
        } else {
            http_response_code(403);
        }
        exit;
    }
    return $session;
}

function adminCsrf(string $session): string
{
    return adminSignature('csrf.' . $session);
}

function adminRequireCsrf(string $session): void
{
    sameOriginPost();
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals(adminCsrf($session), $csrf)) {
        http_response_code(403);
        exit;
    }
}
