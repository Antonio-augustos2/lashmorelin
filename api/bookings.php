<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/gmail.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['error' => 'Método não permitido.'], 405);
}

$input = getJsonInput();
$date = trim((string) ($input['date'] ?? ''));
$startTime = trim((string) ($input['start_time'] ?? ''));
$clientName = trim((string) ($input['client_name'] ?? ''));
$clientWhatsappRaw = trim((string) ($input['client_whatsapp'] ?? ''));
$notes = trim((string) ($input['notes'] ?? ''));
$couponCodeInput = trim((string) ($input['coupon_code'] ?? ''));
$requestIdempotency = trim((string) ($input['idempotency_key'] ?? ''));
$serviceIdsRaw = $input['service_ids'] ?? [];

if (!is_array($serviceIdsRaw) || count($serviceIdsRaw) === 0) {
    jsonResponse(['error' => 'Selecione ao menos um serviço para continuar.'], 422);
}

$serviceIds = array_values(array_unique(array_filter(array_map('intval', $serviceIdsRaw), static fn (int $id): bool => $id > 0)));
if (count($serviceIds) === 0) {
    jsonResponse(['error' => 'Serviços selecionados inválidos.'], 422);
}

if (mb_strlen($clientName) < 3 || mb_strlen($clientName) > 150) {
    jsonResponse(['error' => 'Informe seu nome completo (mínimo de 3 caracteres).'], 422);
}

$whatsappDigits = normalizeWhatsappDigits($clientWhatsappRaw);
if (strlen($whatsappDigits) < 10 || strlen($whatsappDigits) > 15) {
    jsonResponse(['error' => 'Informe um número de WhatsApp válido com DDD.'], 422);
}

if (mb_strlen($notes) > 500) {
    $notes = mb_substr($notes, 0, 500);
}

try {
    $pdo = getDb();

    $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
    $srvStmt = $pdo->prepare(
        "SELECT id, name, duration_minutes, price
         FROM services
         WHERE is_active = 1 AND id IN ({$placeholders})
         ORDER BY sort_order ASC, id ASC"
    );
    $srvStmt->execute($serviceIds);
    $services = $srvStmt->fetchAll();

    if (count($services) !== count($serviceIds)) {
        jsonResponse(['error' => 'Um ou mais serviços selecionados não estão mais disponíveis.'], 422);
    }

    $totalDuration = 0;
    $subtotalPrice = 0.0;
    foreach ($services as $srv) {
        $totalDuration += (int) $srv['duration_minutes'];
        $subtotalPrice += (float) $srv['price'];
    }
    $subtotalPrice = round($subtotalPrice, 2);

    $discountAmount = 0.0;
    $totalPrice = $subtotalPrice;
    $couponSnapshot = [
        'campaign_id' => null,
        'coupon_code' => null,
        'campaign_name' => null,
        'discount_type' => null,
        'discount_value' => null,
    ];

    if ($couponCodeInput !== '') {
        $couponEval = validateAndCalculateCoupon($pdo, $couponCodeInput, $services);
        if (empty($couponEval['ok'])) {
            jsonResponse(['error' => $couponEval['error'] ?? 'Cupom inválido ou expirado.'], 422);
        }
        $discountAmount = (float) $couponEval['discount_amount'];
        $totalPrice = (float) $couponEval['total_price'];
        $couponSnapshot = [
            'campaign_id' => (int) $couponEval['campaign_id'],
            'coupon_code' => (string) $couponEval['coupon_code'],
            'campaign_name' => (string) $couponEval['campaign_name'],
            'discount_type' => (string) $couponEval['discount_type'],
            'discount_value' => (float) $couponEval['discount_value'],
        ];
    }

    $slotResolution = resolveRequiredBookingSlots($date, $startTime, $totalDuration);
    if (!$slotResolution['ok']) {
        jsonResponse(['error' => $slotResolution['error']], 422);
    }

    $requiredSlots = $slotResolution['slots'];
    $startSql = $slotResolution['start_sql'];
    $endSql = $slotResolution['end_sql'];

    $pdo->beginTransaction();

    $blockStmt = $pdo->prepare(
        'SELECT is_full_day, start_time, end_time
         FROM manual_blocks
         WHERE block_date = :block_date
         FOR UPDATE'
    );
    $blockStmt->execute([':block_date' => $date]);
    $blocks = $blockStmt->fetchAll();

    foreach ($blocks as $block) {
        if ((int) $block['is_full_day'] === 1) {
            $pdo->rollBack();
            jsonResponse([
                'error' => 'Esta data foi fechada na agenda. Por favor, escolha outro dia.',
                'code' => 'SLOT_CONFLICT',
            ], 409);
        }

        if ($block['start_time'] !== null && $block['end_time'] !== null) {
            $bStart = timeToMinutes((string) $block['start_time']);
            $bEnd = timeToMinutes((string) $block['end_time']);
            foreach ($requiredSlots as $slotSql) {
                $slotMin = timeToMinutes($slotSql);
                if ($slotMin >= $bStart && $slotMin < $bEnd) {
                    $pdo->rollBack();
                    jsonResponse([
                        'error' => 'Este horário acabou de ficar indisponível. Atualizamos a grade para você escolher outro horário.',
                        'code' => 'SLOT_CONFLICT',
                    ], 409);
                }
            }
        }
    }

    $bookingCode = generateBookingCode();
    $insertBooking = $pdo->prepare(
        'INSERT INTO bookings (
            booking_code, booking_date, start_time, end_time,
            total_duration_minutes, subtotal_price, discount_amount, total_price,
            coupon_id, coupon_code, coupon_campaign_name, coupon_discount_type, coupon_discount_value,
            client_name, client_whatsapp, notes, status
         ) VALUES (
            :booking_code, :booking_date, :start_time, :end_time,
            :total_duration_minutes, :subtotal_price, :discount_amount, :total_price,
            :coupon_id, :coupon_code, :coupon_campaign_name, :coupon_discount_type, :coupon_discount_value,
            :client_name, :client_whatsapp, :notes, "confirmed"
         )'
    );
    $insertBooking->execute([
        ':booking_code' => $bookingCode,
        ':booking_date' => $date,
        ':start_time' => $startSql,
        ':end_time' => $endSql,
        ':total_duration_minutes' => $totalDuration,
        ':subtotal_price' => number_format($subtotalPrice, 2, '.', ''),
        ':discount_amount' => number_format($discountAmount, 2, '.', ''),
        ':total_price' => number_format($totalPrice, 2, '.', ''),
        ':coupon_id' => $couponSnapshot['campaign_id'],
        ':coupon_code' => $couponSnapshot['coupon_code'],
        ':coupon_campaign_name' => $couponSnapshot['campaign_name'],
        ':coupon_discount_type' => $couponSnapshot['discount_type'],
        ':coupon_discount_value' => $couponSnapshot['discount_value'] !== null
            ? number_format((float) $couponSnapshot['discount_value'], 2, '.', '')
            : null,
        ':client_name' => $clientName,
        ':client_whatsapp' => $clientWhatsappRaw,
        ':notes' => $notes !== '' ? $notes : null,
    ]);

    $bookingId = (int) $pdo->lastInsertId();

    $insertItem = $pdo->prepare(
        'INSERT INTO booking_services (booking_id, service_id, service_name, service_duration_minutes, service_price)
         VALUES (:booking_id, :service_id, :service_name, :service_duration_minutes, :service_price)'
    );
    foreach ($services as $srv) {
        $insertItem->execute([
            ':booking_id' => $bookingId,
            ':service_id' => (int) $srv['id'],
            ':service_name' => (string) $srv['name'],
            ':service_duration_minutes' => (int) $srv['duration_minutes'],
            ':service_price' => $srv['price'],
        ]);
    }

    $insertSlot = $pdo->prepare(
        'INSERT INTO booking_slots (booking_id, slot_date, slot_time)
         VALUES (:booking_id, :slot_date, :slot_time)'
    );
    foreach ($requiredSlots as $slotSql) {
        $insertSlot->execute([
            ':booking_id' => $bookingId,
            ':slot_date' => $date,
            ':slot_time' => $slotSql,
        ]);
    }

    $pdo->commit();

    $bookingPayload = [
        'id' => $bookingId,
        'booking_code' => $bookingCode,
        'date' => $date,
        'start_time' => substr($startSql, 0, 5),
        'end_time' => substr($endSql, 0, 5),
        'total_duration_minutes' => $totalDuration,
        'subtotal_price' => $subtotalPrice,
        'discount_amount' => $discountAmount,
        'total_price' => $totalPrice,
        'coupon_code' => $couponSnapshot['coupon_code'],
        'coupon_campaign_name' => $couponSnapshot['campaign_name'],
        'client_name' => $clientName,
        'client_whatsapp' => $clientWhatsappRaw,
        'services' => array_map(static fn (array $s): array => [
            'id' => (int) $s['id'],
            'name' => (string) $s['name'],
            'duration_minutes' => (int) $s['duration_minutes'],
            'price' => (float) $s['price'],
        ], $services),
        'studio_address' => STUDIO_ADDRESS,
        'helena_whatsapp' => HELENA_WHATSAPP,
    ];

    $idemKey = $requestIdempotency !== ''
        ? ('booking_created:' . preg_replace('/[^a-zA-Z0-9_\-:]/', '', $requestIdempotency))
        : ('booking_created:' . $bookingId);
    sendBookingGmailNotification($pdo, 'booking_created', $bookingPayload, $idemKey);

    jsonResponse([
        'message' => 'Agendamento confirmado com sucesso!',
        'booking' => $bookingPayload,
    ], 201);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e->getCode() === '23000') {
        jsonResponse([
            'error' => 'Este horário acabou de ser reservado por outra cliente. Atualizamos a grade para você escolher outro horário.',
            'code' => 'SLOT_CONFLICT',
        ], 409);
    }

    jsonResponse(['error' => 'Não foi possível concluir o agendamento. Tente novamente.'], 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['error' => 'Erro interno ao processar o agendamento.'], 500);
}
