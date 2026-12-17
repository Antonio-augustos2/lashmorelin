<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/payments/PaymentValidator.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['error' => 'Método não permitido.'], 405);
}

$input = getJsonInput();
$code = trim((string) ($input['code'] ?? ''));
$serviceIdsRaw = $input['service_ids'] ?? [];

if ($code === '') {
    jsonResponse(['error' => 'Digite o código do cupom para aplicar.'], 422);
}

if (!is_array($serviceIdsRaw) || count($serviceIdsRaw) === 0) {
    jsonResponse(['error' => 'Selecione ao menos um serviço antes de aplicar um cupom.'], 422);
}

$serviceIds = array_values(array_unique(array_filter(array_map('intval', $serviceIdsRaw), static fn (int $id): bool => $id > 0)));
if (count($serviceIds) === 0) {
    jsonResponse(['error' => 'Serviços selecionados inválidos.'], 422);
}

try {
    $pdo = getDb();
    $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, name, duration_minutes, price
         FROM services
         WHERE is_active = 1 AND id IN ({$placeholders})"
    );
    $stmt->execute($serviceIds);
    $services = $stmt->fetchAll();

    if (count($services) !== count($serviceIds)) {
        jsonResponse(['error' => 'Um ou mais serviços selecionados não estão disponíveis.'], 422);
    }

    $result = validateAndCalculateCoupon($pdo, $code, $services);
    if (empty($result['ok'])) {
        jsonResponse(['error' => $result['error'] ?? 'Cupom inválido.'], 422);
    }

    $breakdown = PaymentValidator::calculateDepositBreakdown((float) $result['total_price']);
    if ($breakdown['deposit_amount'] < 0.01) {
        jsonResponse(['error' => 'O valor final com desconto não pode zerar o sinal obrigatório de 20% via Pix.'], 422);
    }

    jsonResponse([
        'valid' => true,
        'coupon' => [
            'campaign_id' => $result['campaign_id'],
            'campaign_name' => $result['campaign_name'],
            'code' => $result['coupon_code'],
            'discount_type' => $result['discount_type'],
            'discount_value' => $result['discount_value'],
            'rules_text' => $result['rules_text'],
            'subtotal' => $result['subtotal'],
            'discount_amount' => $result['discount_amount'],
            'total_price' => $breakdown['total_price'],
            'deposit_percent' => $breakdown['deposit_percent'],
            'deposit_amount' => $breakdown['deposit_amount'],
            'remaining_amount' => $breakdown['remaining_amount'],
        ],
    ]);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Não foi possível validar o cupom no momento.'], 500);
}

