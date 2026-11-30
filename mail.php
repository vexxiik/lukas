<?php

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;

function reservationMailer(string $senderName): PHPMailer
{
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
    $mail->Username = getenv('SMTP_USERNAME') ?: '';
    $mail->Password = getenv('SMTP_PASSWORD') ?: '';
    $mail->Timeout = 8;
    $mail->CharSet = 'UTF-8';
    $mail->isHTML(true);

    if (localRequest() && $mail->Host === '127.0.0.1') {
        $mail->Port = (int) (getenv('SMTP_PORT') ?: 1025);
        $mail->SMTPAutoTLS = false;
    } else {
        if (!$mail->Username || !$mail->Password) {
            throw new RuntimeException('SMTP credentials are unavailable');
        }
        $mail->SMTPAuth = true;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = (int) (getenv('SMTP_PORT') ?: 465);
    }
    $mail->setFrom(getenv('SMTP_FROM') ?: $mail->Username, $senderName);
    return $mail;
}
