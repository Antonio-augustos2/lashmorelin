<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/payments/PaymentService.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['error' => 'Método não permitido.'], 405);
}

try {
    $pdo = getDb();
    $input = getJsonInput();
    $service = new PaymentService();
    $result = $service->createBookingWithPayment($pdo, $input);

    if (empty($result['ok'])) {
        $payload = ['error' => $result['error'] ?? 'Não foi possível concluir o agendamento.'];
        if (!empty($result['code'])) {
            $payload['code'] = $result['code'];
        }
        jsonResponse($payload, (int) ($result['status'] ?? 422));
    }

    jsonResponse($result['data'] ?? [], (int) ($result['status'] ?? 201));
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro interno ao processar o agendamento.'], 500);
}
