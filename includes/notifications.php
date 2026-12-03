<?php

function notification_message(array $order): string
{
    $reference = $order['order_reference'] ?? '';
    $amount = number_format((float) ($order['total_amount'] ?? 0), 2);
    $payment_status = $order['payment_status'] ?? 'pending';
    $order_status = $order['status'] ?? 'Pending';

    return "Cr. Blaze Bakery order {$reference} (GHS {$amount}): order status {$order_status}, payment status {$payment_status}.";
}

function notification_already_sent(mysqli $conn, int $order_id, string $channel): bool
{
    try {
        $stmt = mysqli_prepare($conn, 'SELECT status FROM notification_logs WHERE order_id = ? AND channel = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, 'is', $order_id, $channel);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        return $row !== null && ($row['status'] ?? '') === 'sent';
    } catch (Throwable $exception) {
        error_log('Cr. Blaze Bakery notification check error: ' . $exception->getMessage());
        return false;
    }
}

function record_notification(mysqli $conn, int $order_id, string $channel, string $recipient, string $status, string $message, ?string $provider_reference = null): void
{
    try {
        $stmt = mysqli_prepare(
            $conn,
            'INSERT INTO notification_logs (order_id, channel, recipient, status, provider_reference, message, sent_at, attempt_count, last_attempt_at)
             VALUES (?, ?, ?, ?, ?, ?, CASE WHEN ? = "sent" THEN CURRENT_TIMESTAMP ELSE NULL END, 1, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE
                recipient = VALUES(recipient),
                status = VALUES(status),
                provider_reference = VALUES(provider_reference),
                message = VALUES(message),
                sent_at = VALUES(sent_at),
                attempt_count = attempt_count + 1,
                last_attempt_at = CURRENT_TIMESTAMP'
        );
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'issssss', $order_id, $channel, $recipient, $status, $provider_reference, $message, $status);
            if (!mysqli_stmt_execute($stmt)) {
                error_log('Cr. Blaze Bakery notification log insert failed.');
            }
        }
    } catch (Throwable $exception) {
        error_log('Cr. Blaze Bakery notification log error: ' . $exception->getMessage());
    }
}

function send_order_notifications(mysqli $conn, array $order, string $email, string $phone, bool $replace_existing = false): void
{
    $order_id = (int) ($order['id'] ?? 0);
    if ($order_id < 1) {
        return;
    }

    $message = notification_message($order);

    if (filter_var($email, FILTER_VALIDATE_EMAIL) && ($replace_existing || !notification_already_sent($conn, $order_id, 'email'))) {
        $email_enabled = filter_var(getenv('BLAZE_EMAIL_ENABLED'), FILTER_VALIDATE_BOOLEAN);
        if ($email_enabled && function_exists('mail')) {
            $from = getenv('BLAZE_NOTIFICATION_FROM') ?: 'no-reply@localhost';
            $safe_from = str_replace(["\r", "\n"], '', $from);
            $headers = 'From: Cr. Blaze Bakery <' . $safe_from . ">\r\n" . 'Content-Type: text/plain; charset=UTF-8';
            $sent = @mail($email, 'Cr. Blaze Bakery order ' . ($order['order_reference'] ?? ''), $message, $headers);
            record_notification(
                $conn,
                $order_id,
                'email',
                $email,
                $sent ? 'sent' : 'failed',
                $message,
                $sent ? 'php-mail' : 'mail-failed'
            );
        } else {
            record_notification($conn, $order_id, 'email', $email, 'pending', $message, 'email-not-configured');
        }
    }

    if ($phone !== '' && ($replace_existing || !notification_already_sent($conn, $order_id, 'sms'))) {
        $sms_url = getenv('BLAZE_SMS_WEBHOOK_URL') ?: '';
        $sms_token = getenv('BLAZE_SMS_TOKEN') ?: '';
        if ($sms_url !== '' && function_exists('curl_init')) {
            $payload = json_encode(['to' => $phone, 'message' => $message, 'token' => $sms_token], JSON_UNESCAPED_SLASHES);
            $curl = curl_init($sms_url);
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
            ]);
            $response = curl_exec($curl);
            $http_status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);

            $sent = $response !== false && $http_status >= 200 && $http_status < 300;
            $provider_reference = $sent ? ('http-' . $http_status) : ('failed-http-' . $http_status);
            if ($sent && is_string($response)) {
                $decoded = json_decode($response, true);
                if (is_array($decoded) && !empty($decoded['reference'])) {
                    $provider_reference = substr((string) $decoded['reference'], 0, 100);
                }
            }
            record_notification($conn, $order_id, 'sms', $phone, $sent ? 'sent' : 'failed', $message, $provider_reference);
        } else {
            record_notification($conn, $order_id, 'sms', $phone, 'pending', $message, 'sms-not-configured');
        }
    }
}
