<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/payments/PaymentService.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['error' => 'Método não permitido.'], 405);
}

$bookingCode = trim((string) ($_GET['booking_code'] ?? ''));
$token = trim((string) ($_SERVER['HTTP_X_PAYMENT_TOKEN'] ?? ($_GET['token'] ?? '')));

try {
    $pdo = getDb();
    $service = new PaymentService();
    $result = $service->getClientPaymentStatus($pdo, $bookingCode, $token);

    if (empty($result['ok'])) {
        jsonResponse(['error' => $result['error'] ?? 'Não foi possível consultar o pagamento.'], (int) ($result['status'] ?? 400));
    }

    jsonResponse($result['data'] ?? [], 200);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro ao consultar status do pagamento.'], 500);
}
