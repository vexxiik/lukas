<?php
require_once __DIR__ . '/app.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mail.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Location: /index.php');
    exit;
}
sameOriginPost();
requireReservationWrites();

$name = $_POST['name'] ?? null;
$phone = $_POST['phone'] ?? null;
$email = $_POST['email'] ?? null;
$dateRange = $_POST['dateRange'] ?? null;

if (!is_string($name) || trim($name) === '' || strlen($name) > 255 || str_contains($name, "\0") ||
    !is_string($phone) || trim($phone) === '' || strlen($phone) > 50 || str_contains($phone, "\0") ||
    !is_string($email) || strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !is_string($dateRange) || strlen($dateRange) > 60) {
    header('Location: /index.php?error=validation_failed#booking', true, 303);
    exit;
}
if (getenv('VERCEL_ENV') === 'preview' && strcasecmp($email, getenv('PREVIEW_RECIPIENT') ?: '') !== 0) {
    http_response_code(403);
    exit;
}

$dates = explode('|', str_replace([' to ', ' - ', ' do ', ' až ', ' до '], '|', $dateRange));
[$startDate, $endDate] = [$dates[0], $dates[1] ?? $dates[0]];
$timezone = new DateTimeZone('Europe/Sofia');
$today = new DateTimeImmutable('today', $timezone);
$start = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $timezone);
$end = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $timezone);
if (count($dates) > 2 || !$start || !$end || $start->format('Y-m-d') !== $startDate ||
    $end->format('Y-m-d') !== $endDate || $start < $today || $end < $start) {
    header('Location: /index.php?error=validation_failed#booking', true, 303);
    exit;
}

$token = bin2hex(random_bytes(16));
$verificationUrl = appUrl() . '/verify.php?token=' . $token;
try {
    $clientMail = reservationMailer('Terra Complex');
    $clientMail->addReplyTo($clientMail->From, 'Terra Complex');
    $clientMail->addAddress($email, $name);
    $clientMail->Subject = 'Příjetí žádosti o rezervaci | Terra Complex';
            $clientMail->Body = "
            <!DOCTYPE html>
            <html lang='cs'>
            <head>
                <meta charset='UTF-8'>
                <style>
                    body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; background-color: #f8fafc; color: #334155; margin: 0; padding: 0; }
                    .email-container { max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); margin-top: 40px; margin-bottom: 40px; border: 1px solid #e2e8f0; }
                    .header { background-color: #0f766e; color: #ffffff; padding: 30px 40px; text-align: center; }
                    .header h1 { margin: 0; font-size: 22px; font-weight: 700; letter-spacing: 0.5px; }
                    .content { padding: 40px; }
                    .content p { line-height: 1.6; margin-bottom: 20px; }
                    .info-box { background-color: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 20px; }
                    .info-group { margin-bottom: 15px; }
                    .info-group:last-child { margin-bottom: 0; }
                    .info-label { font-size: 13px; text-transform: uppercase; color: #64748b; font-weight: 600; display: block; margin-bottom: 4px; }
                    .info-value { font-size: 16px; color: #1e293b; font-weight: 500; margin: 0; }
                    .footer { background-color: #f1f5f9; color: #64748b; text-align: center; padding: 24px; font-size: 14px; border-top: 1px solid #e2e8f0; }
                    .btn { display: inline-block; padding: 14px 28px; background-color: #0f766e; color: white !important; font-weight: bold; text-decoration: none; border-radius: 6px; text-align: center; margin-top: 10px; }
                </style>
            </head>
            <body>
                <div class='email-container'>
                    <div class='header'>
                        <h1>Potvrzení rezervace</h1>
                    </div>
                    <div class='content'>
                        <p>Vážený/á <strong>" . htmlspecialchars($name) . "</strong>,</p>
                        <p>přijali jsme Vaši předběžnou žádost o rezervaci v apartmánu Terra Complex. <strong>Pro odeslání žádosti ke schválení prosím potvrďte svou e-mailovou adresu kliknutím na odkaz níže:</strong></p>
                        
                        <div style='text-align: center; margin: 30px 0;'>
                            <a href='" . htmlspecialchars($verificationUrl) . "' class='btn'>Potvrdit můj e-mail</a>
                        </div>
                        
                        <div class='info-box'>
                            <div class='info-group'>
                                <span class='info-label'>Požadovaný termín rezervace</span>
                                <p class='info-value'>Od: " . htmlspecialchars($startDate) . " <br> Do: " . htmlspecialchars($endDate) . "</p>
                            </div>
                        </div>

                        <p>Jakmile e-mail potvrdíte, Vaše žádost bude předána ke schválení administrátorovi.</p>
                        <p>S přátelským pozdravem,</p>
                        <p><strong>Tým Terra Complex</strong></p>
                    </div>
                    <div class='footer'>
                        <p style='margin: 0;'>Toto je automatická zpráva, prosím, neodpovídejte na ni.</p>
                    </div>
                </div>
            </body>
            </html>
            ";

            $clientMail->AltBody = "Vážený/á " . $name . ",\n\npřijali jsme Vaši předběžnou žádost o rezervaci v apartmánu Terra Complex. \nPro odeslání žádosti ke schválení prosím potvrďte svou e-mailovou adresu zkopírováním následujícího odkazu do prohlížeče:\n\n" . $verificationUrl . "\n\nPožadovaný termín rezervace: Od " . $startDate . " Do " . $endDate . "\n\nJakmile e-mail potvrdíte, Vaše žádost bude předána ke schválení administrátorovi.\n\nS přátelským pozdravem,\n\nTým Terra Complex\n\nToto je automatická zpráva, prosím, neodpovídejte na ni.";


    $pdo = database();
    $rateKey = getenv('APP_SECRET');
    if (strlen((string) $rateKey) < 32) {
        throw new RuntimeException('Reservation abuse protection is not configured');
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (getenv('VERCEL')) {
        $ip = trim(explode(',', $_SERVER['HTTP_X_VERCEL_FORWARDED_FOR'] ?? $ip, 2)[0]);
    }
    $ip = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : 'unknown';
    $limits = $pdo->prepare("INSERT INTO reservation_request_limits (key, expires_at, attempts)
        VALUES (?, CURRENT_TIMESTAMP + INTERVAL '1 hour', 1)
        ON CONFLICT (key) DO UPDATE SET
            attempts = CASE WHEN reservation_request_limits.expires_at <= CURRENT_TIMESTAMP
                THEN 1 ELSE reservation_request_limits.attempts + 1 END,
            expires_at = CASE WHEN reservation_request_limits.expires_at <= CURRENT_TIMESTAMP
                THEN EXCLUDED.expires_at ELSE reservation_request_limits.expires_at END
        WHERE reservation_request_limits.expires_at <= CURRENT_TIMESTAMP
            OR reservation_request_limits.attempts < ?
        RETURNING attempts");
    foreach ([
        [hash_hmac('sha256', 'ip:' . $ip, $rateKey), 8],
        [hash_hmac('sha256', 'email:' . strtolower($email), $rateKey), 3],
    ] as [$key, $max]) {
        $limits->execute([$key, $max]);
        if ($limits->fetchColumn() === false) {
            header('Retry-After: 3600');
            http_response_code(429);
            exit('Příliš mnoho pokusů. Zkuste to prosím později.');
        }
    }
    if (random_int(1, 32) === 1) {
        $pdo->exec("DELETE FROM reservation_request_limits WHERE expires_at < CURRENT_TIMESTAMP");
    }

    $stmt = $pdo->prepare("INSERT INTO reservations
        (name, email, verification_token, phone, start_date, end_date, status)
        SELECT ?, ?, ?, ?, CAST(? AS date), CAST(? AS date), 'unverified'
        WHERE NOT EXISTS (
            SELECT 1 FROM reservations WHERE status IN ('approved', 'pending')
            AND start_date <= CAST(? AS date) AND end_date >= CAST(? AS date)
        )");
    $stmt->execute([$name, $email, $token, $phone, $startDate, $endDate, $endDate, $startDate]);
    if ($stmt->rowCount() !== 1) {
        header('Location: /index.php?error=unavailable#booking', true, 303);
        exit;
    }
    $clientMail->send();
} catch (Throwable $error) {
    logFailure('reservation submission failed', $error);
    $reason = $error instanceof PDOException ? 'database_error' : 'mail_error';
    header('Location: /index.php?error=' . $reason . '#booking', true, 303);
    exit;
}

header('Location: /index.php?success=verify#success-msg', true, 303);
