<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/helpers.php';

function getGmailConfigStatus(): array
{
    $required = [
        'GMAIL_CLIENT_ID' => GMAIL_CLIENT_ID !== '',
        'GMAIL_CLIENT_SECRET' => GMAIL_CLIENT_SECRET !== '',
        'GMAIL_REFRESH_TOKEN' => GMAIL_REFRESH_TOKEN !== '',
        'GMAIL_SENDER_EMAIL' => GMAIL_SENDER_EMAIL !== '',
        'HELENA_NOTIFICATION_EMAIL' => HELENA_NOTIFICATION_EMAIL !== '',
    ];

    $missing = array_keys(array_filter($required, static fn (bool $ok): bool => !$ok));

    return [
        'configured' => count($missing) === 0,
        'oauth_ready' => GMAIL_CLIENT_ID !== '' && GMAIL_CLIENT_SECRET !== '',
        'missing_keys' => $missing,
        'sender_email' => GMAIL_SENDER_EMAIL,
        'recipient_email' => HELENA_NOTIFICATION_EMAIL,
    ];
}

function isGmailConfigured(): bool
{
    return getGmailConfigStatus()['configured'];
}

function getGmailOAuthAuthorizeUrl(string $redirectUri, string $state): string
{
    $params = http_build_query([
        'client_id' => GMAIL_CLIENT_ID,
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => 'https://www.googleapis.com/auth/gmail.send',
        'access_type' => 'offline',
        'prompt' => 'consent',
        'state' => $state,
    ]);

    return 'https://accounts.google.com/o/oauth2/v2/auth?' . $params;
}

function sanitizeGmailErrorMessage(string $raw): string
{
    $clean = preg_replace('/(ya29\.[A-Za-z0-9\-_]+|1\/\/[A-Za-z0-9\-_]+)/', '[redacted]', $raw) ?? $raw;
    return mb_substr(trim($clean), 0, 240);
}

function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function httpPostFormJson(string $url, array $fields): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 0, 'error' => 'Extensão PHP cURL não habilitada no servidor.'];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
    ]);

    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        return ['ok' => false, 'status' => $status, 'error' => 'Falha de conexão com OAuth Google: ' . $curlErr];
    }

    $decoded = json_decode((string) $body, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'status' => $status, 'error' => 'Resposta inválida do servidor OAuth Google.'];
    }

    if ($status < 200 || $status >= 300) {
        $msg = (string) ($decoded['error_description'] ?? $decoded['error'] ?? "Erro HTTP {$status}");
        return ['ok' => false, 'status' => $status, 'error' => sanitizeGmailErrorMessage($msg)];
    }

    return ['ok' => true, 'status' => $status, 'data' => $decoded];
}

function exchangeGmailOAuthCode(string $code, string $redirectUri): array
{
    if (GMAIL_CLIENT_ID === '' || GMAIL_CLIENT_SECRET === '') {
        return ['ok' => false, 'error' => 'Defina GMAIL_CLIENT_ID e GMAIL_CLIENT_SECRET no .env antes de autorizar.'];
    }

    return httpPostFormJson('https://oauth2.googleapis.com/token', [
        'code' => $code,
        'client_id' => GMAIL_CLIENT_ID,
        'client_secret' => GMAIL_CLIENT_SECRET,
        'redirect_uri' => $redirectUri,
        'grant_type' => 'authorization_code',
    ]);
}

function fetchGmailAccessToken(): array
{
    return httpPostFormJson('https://oauth2.googleapis.com/token', [
        'client_id' => GMAIL_CLIENT_ID,
        'client_secret' => GMAIL_CLIENT_SECRET,
        'refresh_token' => GMAIL_REFRESH_TOKEN,
        'grant_type' => 'refresh_token',
    ]);
}

function buildBookingEmailContent(string $eventType, array $booking): array
{
    $code = (string) ($booking['booking_code'] ?? '');
    $dateBr = isset($booking['date']) ? date('d/m/Y', strtotime((string) $booking['date'])) : '';
    $timeWindow = trim(($booking['start_time'] ?? '') . ' às ' . ($booking['end_time'] ?? ''));

    $serviceNames = '';
    if (!empty($booking['services']) && is_array($booking['services'])) {
        $names = array_map(static fn (array $s): string => (string) ($s['name'] ?? ''), $booking['services']);
        $serviceNames = implode(' + ', array_filter($names));
    }

    $fullName = trim((string) ($booking['client_name'] ?? 'Cliente'));
    $parts = preg_split('/\s+/', $fullName) ?: [$fullName];
    $shortClient = count($parts) > 1 ? ($parts[0] . ' ' . mb_substr($parts[count($parts) - 1], 0, 1) . '.') : $parts[0];

    $totalStr = formatPriceBrl((float) ($booking['total_price'] ?? 0));
    $depositStr = isset($booking['deposit_amount']) ? formatPriceBrl((float) $booking['deposit_amount']) : '';
    $remainingStr = isset($booking['remaining_amount']) ? formatPriceBrl((float) $booking['remaining_amount']) : '';
    $couponLine = !empty($booking['coupon_code'])
        ? "Cupom aplicado: {$booking['coupon_code']} (-" . formatPriceBrl((float) ($booking['discount_amount'] ?? 0)) . ")\n"
        : '';

    $paymentLine = '';
    if ($eventType === 'booking_awaiting_payment') {
        $paymentLine = "Sinal obrigatório (20% Pix): {$depositStr} — AGUARDANDO PAGAMENTO\n"
            . ($remainingStr !== '' ? "Saldo restante no atendimento (80%): {$remainingStr}\n" : '');
    } elseif ($eventType === 'booking_pix_paid') {
        $paymentLine = "Sinal (20% Pix Efí): PAGO ({$depositStr})\n"
            . ($remainingStr !== '' ? "Saldo restante no atendimento (80%): {$remainingStr} (Pendente)\n" : '');
    } elseif ($eventType === 'booking_created') {
        $paymentLine = $depositStr !== ''
            ? "Sinal (20%): {$depositStr} | Saldo restante (80%): {$remainingStr}\n"
            : '';
    }

    $eventLabels = [
        'booking_created' => ['subject' => "Novo agendamento ({$code}) — {$dateBr} " . ($booking['start_time'] ?? ''), 'heading' => 'Novo agendamento confirmado no site'],
        'booking_awaiting_payment' => ['subject' => "Sinal Pix gerado / aguardando pagamento ({$code}) — {$dateBr} " . ($booking['start_time'] ?? ''), 'heading' => 'Novo agendamento aguardando pagamento do sinal (20% Pix)'],
        'booking_pix_paid' => ['subject' => "Sinal Pix confirmado ({$code}) — {$dateBr} " . ($booking['start_time'] ?? ''), 'heading' => 'Sinal de 20% confirmado! Agendamento efetivado'],
        'booking_cancelled' => ['subject' => "Agendamento cancelado ({$code}) — {$dateBr} " . ($booking['start_time'] ?? ''), 'heading' => 'Agendamento cancelado'],
        'booking_reactivated' => ['subject' => "Agendamento reativado ({$code}) — {$dateBr} " . ($booking['start_time'] ?? ''), 'heading' => 'Agendamento reativado na agenda'],
        'test_email' => ['subject' => 'Teste de notificação — Helena Morelin Agenda', 'heading' => 'Teste controlado da integração Gmail API'],
    ];

    $meta = $eventLabels[$eventType] ?? ['subject' => "Atualização de agenda ({$code})", 'heading' => 'Atualização de agendamento'];

    $body = "{$meta['heading']}\n\n"
        . ($code !== '' ? "Código: {$code}\n" : '')
        . ($dateBr !== '' ? "Data: {$dateBr}\n" : '')
        . ($timeWindow !== 'às' ? "Horário: {$timeWindow}\n" : '')
        . ($serviceNames !== '' ? "Procedimento(s): {$serviceNames}\n" : '')
        . ($shortClient !== '' && $eventType !== 'test_email' ? "Cliente: {$shortClient}\n" : '')
        . ($eventType !== 'test_email' ? "Valor total: {$totalStr}\n{$paymentLine}{$couponLine}" : '')
        . "\nGerencie detalhes completos com segurança no painel /admin.";

    return [
        'subject' => $meta['subject'],
        'body' => $body,
    ];
}

function recordNotificationLog(
    PDO $pdo,
    ?int $bookingId,
    string $eventType,
    string $idempotencyKey,
    string $recipientEmail,
    string $status,
    ?string $errorMessage = null
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO notification_logs (booking_id, event_type, idempotency_key, recipient_email, status, error_message)
             VALUES (:booking_id, :event_type, :idem, :recipient, :status, :err)
             ON DUPLICATE KEY UPDATE
               status = VALUES(status),
               error_message = VALUES(error_message)'
        );
        $stmt->execute([
            ':booking_id' => $bookingId,
            ':event_type' => mb_substr($eventType, 0, 40),
            ':idem' => mb_substr($idempotencyKey, 0, 120),
            ':recipient' => mb_substr($recipientEmail, 0, 190),
            ':status' => $status,
            ':err' => $errorMessage !== null ? sanitizeGmailErrorMessage($errorMessage) : null,
        ]);
    } catch (Throwable $e) {
        // Falha de log jamais deve interromper a operação principal
    }
}

function sendBookingGmailNotification(PDO $pdo, string $eventType, array $bookingData, string $idempotencyKey): array
{
    $bookingId = isset($bookingData['id']) ? (int) $bookingData['id'] : null;
    $recipient = HELENA_NOTIFICATION_EMAIL !== '' ? HELENA_NOTIFICATION_EMAIL : GMAIL_SENDER_EMAIL;

    try {
        $checkStmt = $pdo->prepare('SELECT status FROM notification_logs WHERE idempotency_key = :idem LIMIT 1');
        $checkStmt->execute([':idem' => $idempotencyKey]);
        $existingStatus = $checkStmt->fetchColumn();
        if ($existingStatus === 'sent') {
            return ['status' => 'already_sent'];
        }
    } catch (Throwable $e) {
        // Continua
    }

    if (!isGmailConfigured()) {
        recordNotificationLog(
            $pdo,
            $bookingId,
            $eventType,
            $idempotencyKey,
            $recipient !== '' ? $recipient : 'nao-configurado',
            'skipped',
            'Integração Gmail API não configurada no arquivo .env.'
        );
        return ['status' => 'skipped', 'reason' => 'Integração Gmail API não configurada.'];
    }

    try {
        $tokenRes = fetchGmailAccessToken();
        if (empty($tokenRes['ok']) || empty($tokenRes['data']['access_token'])) {
            $err = (string) ($tokenRes['error'] ?? 'Não foi possível renovar o token OAuth2 do Gmail.');
            recordNotificationLog($pdo, $bookingId, $eventType, $idempotencyKey, $recipient, 'failed', $err);
            return ['status' => 'failed', 'error' => $err];
        }

        $accessToken = (string) $tokenRes['data']['access_token'];
        $content = buildBookingEmailContent($eventType, $bookingData);
        $encodedSubject = '=?UTF-8?B?' . base64_encode($content['subject']) . '?=';

        $rawMime = "From: Helena Morelin Agenda <" . GMAIL_SENDER_EMAIL . ">\r\n"
            . "To: <{$recipient}>\r\n"
            . "Subject: {$encodedSubject}\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($content['body']));

        $ch = curl_init('https://gmail.googleapis.com/gmail/v1/users/me/messages/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['raw' => base64UrlEncode($rawMime)], JSON_UNESCAPED_SLASHES),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
            ],
        ]);

        $respBody = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($respBody === false || $httpCode < 200 || $httpCode >= 300) {
            $errMsg = $respBody === false
                ? ('Erro de rede Gmail API: ' . $curlErr)
                : ('Gmail API HTTP ' . $httpCode);
            recordNotificationLog($pdo, $bookingId, $eventType, $idempotencyKey, $recipient, 'failed', $errMsg);
            return ['status' => 'failed', 'error' => sanitizeGmailErrorMessage($errMsg)];
        }

        recordNotificationLog($pdo, $bookingId, $eventType, $idempotencyKey, $recipient, 'sent', null);
        return ['status' => 'sent'];
    } catch (Throwable $e) {
        $errMsg = sanitizeGmailErrorMessage($e->getMessage());
        recordNotificationLog($pdo, $bookingId, $eventType, $idempotencyKey, $recipient, 'failed', $errMsg);
        return ['status' => 'failed', 'error' => $errMsg];
    }
}

