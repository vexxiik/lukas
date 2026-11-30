<?php

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

function logFailure(string $operation, Throwable $error): void
{
    $code = $error instanceof PDOException && preg_match('/\A[A-Z0-9]{5}\z/', (string) $error->getCode())
        ? ' SQLSTATE=' . $error->getCode() : '';
    error_log('[terra] ' . $operation . ' ' . get_class($error) . $code);
}

set_exception_handler(static function (Throwable $error): void {
    logFailure('request failed', $error);
    http_response_code($error instanceof PDOException ? 503 : 500);
    header('Cache-Control: no-store');
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="cs"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Služba je dočasně nedostupná</title><main style="max-width:38rem;margin:12vh auto;padding:1.5rem;font:1.1rem system-ui;color:#0f172a"><h1>Služba je dočasně nedostupná</h1><p>Zkuste to prosím znovu za chvíli.</p><p><a href="/">Zpět na hlavní stránku</a></p></main></html>';
});

function localRequest(): bool
{
    return getenv('APP_LOCAL') === '1' && !getenv('VERCEL') && PHP_SAPI === 'cli-server';
}

function appUrl(): string
{
    if (localRequest()) {
        return getenv('APP_URL') ?: 'http://127.0.0.1:8080';
    }
    $preview = getenv('VERCEL_ENV') === 'preview' ? getenv('VERCEL_URL') : false;
    return rtrim(getenv('APP_URL') ?: ($preview ? 'https://' . $preview : 'https://terracomplexapartment.com'), '/');
}

function cookieOptions(string $path, int $expires): array
{
    return ['expires' => $expires, 'path' => $path, 'secure' => !localRequest(),
        'httponly' => true, 'samesite' => 'Strict'];
}

function sameOriginPost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        exit;
    }
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== appUrl()) {
        http_response_code(403);
        exit;
    }
}

function reservationWritesEnabled(): bool
{
    return getenv('RESERVATIONS_WRITES_ENABLED') === '1';
}

function requireReservationWrites(): void
{
    if (!reservationWritesEnabled()) {
        header('Cache-Control: no-store');
        http_response_code(503);
        exit('Rezervace jsou dočasně pozastavené.');
    }
}
