<?php

function database(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('PGHOST');
    $port = getenv('PGPORT') ?: '5432';
    $name = getenv('PGDATABASE');
    $user = getenv('PGUSER');
    $password = getenv('PGPASSWORD');
    $local = getenv('APP_LOCAL') === '1' && $host === '127.0.0.1' && !getenv('VERCEL');
    if (!preg_match('/\A[a-zA-Z0-9.-]+\z/', (string) $host) ||
        !preg_match('/\A[0-9]{1,5}\z/', $port) || (int) $port < 1 || (int) $port > 65535 ||
        !preg_match('/\A[a-zA-Z0-9_-]+\z/', (string) $name) || !$user ||
        (!$local && (!is_string($password) || $password === ''))) {
        throw new RuntimeException('Database configuration is incomplete');
    }

    $dsn = "pgsql:host=$host;port=$port;dbname=$name;connect_timeout=5";
    if ($local) {
        $dsn .= ';sslmode=disable';
    } else {
        $ca = getenv('PGSSLROOTCERT');
        if (!$ca) {
            $locations = openssl_get_cert_locations();
            foreach ([$locations['ini_cafile'], $locations['default_cert_file'], '/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt'] as $path) {
                if ($path && is_readable($path)) {
                    $ca = $path;
                    break;
                }
            }
        }
        if (!$ca || !is_readable($ca) || preg_match("/[;'\\r\\n]/", $ca)) {
            throw new RuntimeException('Database CA bundle is unavailable');
        }
        $ca = str_replace('\\', '\\\\', $ca);
        $dsn .= ";sslmode=verify-full;sslrootcert='$ca'";
    }

    $connection = new PDO($dsn, $user, $password === false ? null : $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::PGSQL_ATTR_DISABLE_PREPARES => true,
    ]);
    return $connection;
}
