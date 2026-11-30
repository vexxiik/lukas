<?php

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=UTF-8');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
try {
    $dates = database()->query("SELECT start_date AS \"from\", end_date AS \"to\"
        FROM reservations WHERE status IN ('approved', 'pending')
        AND end_date >= (CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Sofia')::date
        ORDER BY start_date, end_date")->fetchAll();
    header('Cache-Control: public, max-age=0, s-maxage=30');
    echo json_encode($dates, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    logFailure('availability failed', $error);
    http_response_code(503);
    header('Cache-Control: no-store');
    echo '{"error":"availability_unavailable"}';
}
