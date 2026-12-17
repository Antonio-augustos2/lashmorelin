<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/payments/PaymentService.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['error' => 'Método não permitido.'], 405);
}

$rawBody = file_get_contents('php://input');
$payload = [];
if ($rawBody !== false && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (!is_array($decoded)) {
        jsonResponse(['error' => 'JSON inválido no webhook.'], 400);
    }
    $payload = $decoded;
}

try {
    $pdo = getDb();
    $service = new PaymentService();
    $result = $service->processEfiWebhookNotification($pdo, $payload, [
        'hmac' => (string) ($_GET['hmac'] ?? ''),
        'ssl_client_verify' => (string) ($_SERVER['SSL_CLIENT_VERIFY'] ?? ''),
        'remote_addr' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    ]);

    if (empty($result['ok'])) {
        jsonResponse(['error' => $result['error'] ?? 'Webhook rejeitado.'], (int) ($result['status'] ?? 400));
    }

    jsonResponse([
        'ok' => true,
        'summary' => $result['summary'] ?? [],
    ], (int) ($result['status'] ?? 200));
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro interno no processamento do webhook.'], 500);
}
