<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/payments/PaymentService.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['error' => 'Método não permitido.'], 405);
}

$input = getJsonInput();
$bookingCode = trim((string) ($input['booking_code'] ?? ''));
$token = trim((string) ($_SERVER['HTTP_X_PAYMENT_TOKEN'] ?? ($input['payment_token'] ?? '')));

try {
    $pdo = getDb();
    $service = new PaymentService();
    $result = $service->retryOnlinePixPayment($pdo, $bookingCode, $token);

    if (empty($result['ok'])) {
        $payload = ['error' => $result['error'] ?? 'Não foi possível gerar nova cobrança Pix.'];
        if (!empty($result['code'])) {
            $payload['code'] = $result['code'];
        }
        jsonResponse($payload, (int) ($result['status'] ?? 422));
    }

    jsonResponse($result['data'] ?? [], (int) ($result['status'] ?? 200));
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro ao gerar nova cobrança Pix.'], 500);
}
