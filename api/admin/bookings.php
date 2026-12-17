<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/gmail.php';
require_once __DIR__ . '/../../includes/payments/PaymentService.php';

$admin = requireAdminApi();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$paymentService = new PaymentService();
$paymentRepo = new PaymentRepository();

function fetchBookingDetailsForNotification(PDO $pdo, int $bookingId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, booking_code, booking_date, start_time, end_time, total_price,
                deposit_amount, remaining_amount, discount_amount, coupon_code, client_name
         FROM bookings WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $bookingId]);
    $b = $stmt->fetch();
    if (!$b) {
        return [];
    }

    $srvStmt = $pdo->prepare('SELECT service_name AS name FROM booking_services WHERE booking_id = :id ORDER BY id ASC');
    $srvStmt->execute([':id' => $bookingId]);
    $services = $srvStmt->fetchAll();

    return [
        'id' => (int) $b['id'],
        'booking_code' => (string) $b['booking_code'],
        'date' => (string) $b['booking_date'],
        'start_time' => substr((string) $b['start_time'], 0, 5),
        'end_time' => substr((string) $b['end_time'], 0, 5),
        'total_price' => (float) $b['total_price'],
        'deposit_amount' => (float) ($b['deposit_amount'] ?? 0),
        'remaining_amount' => (float) ($b['remaining_amount'] ?? 0),
        'discount_amount' => (float) ($b['discount_amount'] ?? 0),
        'coupon_code' => $b['coupon_code'],
        'client_name' => (string) $b['client_name'],
        'services' => $services,
    ];
}

try {
    $pdo = getDb();

    if ($method === 'GET') {
        $paymentService->expireStaleOnlineBookings($pdo);

        $view = ($_GET['view'] ?? 'day') === 'week' ? 'week' : 'day';
        $dateParam = trim((string) ($_GET['date'] ?? date('Y-m-d')));
        $date = isValidDateString($dateParam) ? $dateParam : date('Y-m-d');

        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($view === 'week') {
            $isoDay = (int) $dt->format('N');
            $startDt = $dt->modify('-' . ($isoDay - 1) . ' days');
            $endDt = $startDt->modify('+6 days');
        } else {
            $startDt = $dt;
            $endDt = $dt;
        }

        $startDate = $startDt->format('Y-m-d');
        $endDate = $endDt->format('Y-m-d');

        $stmt = $pdo->prepare(
            'SELECT id, booking_code, booking_date, start_time, end_time,
                    total_duration_minutes, subtotal_price, discount_amount, total_price,
                    deposit_percent, deposit_amount, remaining_amount,
                    coupon_code, coupon_campaign_name,
                    client_name, client_whatsapp, notes,
                    payment_modality, deposit_status, deposit_paid_at,
                    balance_status, balance_paid_amount, balance_paid_at,
                    payment_status, amount_paid, payment_method, payment_notes, paid_at,
                    completed_at, status, cancelled_at, cancelled_reason, reactivated_at, confirmed_at, expires_at, created_at
             FROM bookings
             WHERE booking_date BETWEEN :start_date AND :end_date
             ORDER BY booking_date ASC, start_time ASC, id ASC'
        );
        $stmt->execute([
            ':start_date' => $startDate,
            ':end_date' => $endDate,
        ]);
        $rows = $stmt->fetchAll();

        $bookingIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $servicesByBooking = [];
        $depositsByBooking = $paymentRepo->findLatestDepositsForBookingIds($pdo, $bookingIds);
        $balancesByBooking = $paymentRepo->findBalancePaymentsForBookingIds($pdo, $bookingIds);

        if (count($bookingIds) > 0) {
            $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
            $srvStmt = $pdo->prepare(
                "SELECT booking_id, service_id, service_name, service_duration_minutes, service_price
                 FROM booking_services
                 WHERE booking_id IN ({$placeholders})
                 ORDER BY id ASC"
            );
            $srvStmt->execute($bookingIds);
            foreach ($srvStmt->fetchAll() as $srv) {
                $bId = (int) $srv['booking_id'];
                $servicesByBooking[$bId][] = [
                    'service_id' => (int) $srv['service_id'],
                    'name' => (string) $srv['service_name'],
                    'duration_minutes' => (int) $srv['service_duration_minutes'],
                    'price' => (float) $srv['service_price'],
                ];
            }
        }

        $confirmedCount = 0;
        $awaitingCount = 0;
        $completedCount = 0;
        $cancelledCount = 0;
        $collectedRevenue = 0.0;
        $projectedRevenue = 0.0;

        $bookings = array_map(static function (array $row) use (
            $servicesByBooking,
            $depositsByBooking,
            $balancesByBooking,
            &$confirmedCount,
            &$awaitingCount,
            &$completedCount,
            &$cancelledCount,
            &$collectedRevenue,
            &$projectedRevenue
        ): array {
            $id = (int) $row['id'];
            $status = (string) $row['status'];
            $depositRow = $depositsByBooking[$id] ?? null;
            $balanceRows = $balancesByBooking[$id] ?? [];

            $totalPrice = (float) $row['total_price'];
            $depositPercent = (float) ($row['deposit_percent'] ?? 20.0);
            $depositAmount = (float) ($row['deposit_amount'] ?? PaymentValidator::calculateDepositBreakdown($totalPrice)['deposit_amount']);
            $remainingAmount = (float) ($row['remaining_amount'] ?? round($totalPrice - $depositAmount, 2));
            $depositStatus = (string) ($depositRow['status'] ?? $row['deposit_status'] ?? 'pending');
            $balanceStatus = (string) ($row['balance_status'] ?? 'pending');
            $balancePaidAmount = (float) ($row['balance_paid_amount'] ?? 0.0);
            $balanceDue = $status === 'cancelled' ? 0.0 : round(max(0.0, $remainingAmount - $balancePaidAmount), 2);
            $totalReceived = round(($depositStatus === 'paid' ? $depositAmount : 0.0) + $balancePaidAmount, 2);

            if ($status === 'confirmed') {
                $confirmedCount++;
                $projectedRevenue += $balanceDue;
            } elseif ($status === 'awaiting_payment') {
                $awaitingCount++;
            } elseif ($status === 'completed') {
                $completedCount++;
                $projectedRevenue += $balanceDue;
            } else {
                $cancelledCount++;
            }

            if ($totalReceived > 0 && $depositStatus !== 'refunded') {
                $collectedRevenue += $totalReceived;
            }

            $balanceList = array_map(static function (array $bp): array {
                return [
                    'id' => (int) $bp['id'],
                    'amount' => (float) ($bp['amount_paid'] ?? $bp['amount']),
                    'payment_method' => (string) $bp['payment_method'],
                    'payment_method_label' => PaymentValidator::getMethodLabel((string) $bp['payment_method'], 'balance'),
                    'transaction_ref' => $bp['transaction_ref'] ?? null,
                    'confirmed_by_username' => $bp['confirmed_by_username'] ?? null,
                    'paid_at' => $bp['paid_at'],
                    'notes' => $bp['notes'],
                ];
            }, $balanceRows);

            return [
                'id' => $id,
                'booking_code' => (string) $row['booking_code'],
                'booking_date' => (string) $row['booking_date'],
                'start_time' => substr((string) $row['start_time'], 0, 5),
                'end_time' => substr((string) $row['end_time'], 0, 5),
                'total_duration_minutes' => (int) $row['total_duration_minutes'],
                'subtotal_price' => (float) ($row['subtotal_price'] ?? $totalPrice),
                'discount_amount' => (float) ($row['discount_amount'] ?? 0),
                'total_price' => $totalPrice,
                'deposit_percent' => $depositPercent,
                'deposit_amount' => $depositAmount,
                'remaining_amount' => $remainingAmount,
                'deposit_status' => $depositStatus,
                'deposit_status_label' => PaymentValidator::getDepositStatusLabel($depositStatus),
                'deposit_method_label' => 'Pix',
                'deposit_paid_at' => $depositRow['paid_at'] ?? $row['deposit_paid_at'],
                'deposit_txid' => $depositRow['txid'] ?? null,
                'deposit_end_to_end_id' => $depositRow['end_to_end_id'] ?? null,
                'balance_status' => $balanceStatus,
                'balance_status_label' => PaymentValidator::getBalanceStatusLabel($balanceStatus),
                'balance_paid_amount' => $balancePaidAmount,
                'balance_due' => $balanceDue,
                'balance_paid_at' => $row['balance_paid_at'],
                'total_received' => $totalReceived,
                'balance_payments' => $balanceList,
                'coupon_code' => $row['coupon_code'],
                'coupon_campaign_name' => $row['coupon_campaign_name'],
                'client_name' => (string) $row['client_name'],
                'client_whatsapp' => (string) $row['client_whatsapp'],
                'client_whatsapp_digits' => normalizeWhatsappDigits((string) $row['client_whatsapp']),
                'notes' => $row['notes'],
                'payment_status' => (string) $row['payment_status'],
                'amount_paid' => $totalReceived,
                'payment_method' => $row['payment_method'],
                'expires_at' => $depositRow['expires_at'] ?? $row['expires_at'],
                'completed_at' => $row['completed_at'],
                'confirmed_at' => $row['confirmed_at'],
                'status' => $status,
                'status_code' => PaymentValidator::getBookingStatusCode($status),
                'status_label' => PaymentValidator::getBookingStatusLabel($status),
                'cancelled_at' => $row['cancelled_at'],
                'cancelled_reason' => $row['cancelled_reason'] ?? null,
                'reactivated_at' => $row['reactivated_at'],
                'created_at' => $row['created_at'],
                'services' => $servicesByBooking[$id] ?? [],
            ];
        }, $rows);

        $blockStmt = $pdo->prepare(
            'SELECT id, block_date, is_full_day, start_time, end_time, reason, created_at
             FROM manual_blocks
             WHERE block_date BETWEEN :start_date AND :end_date
             ORDER BY block_date ASC, is_full_day DESC, start_time ASC'
        );
        $blockStmt->execute([
            ':start_date' => $startDate,
            ':end_date' => $endDate,
        ]);

        $blocks = array_map(static function (array $b): array {
            return [
                'id' => (int) $b['id'],
                'block_date' => (string) $b['block_date'],
                'is_full_day' => (int) $b['is_full_day'] === 1,
                'start_time' => $b['start_time'] ? substr((string) $b['start_time'], 0, 5) : null,
                'end_time' => $b['end_time'] ? substr((string) $b['end_time'], 0, 5) : null,
                'reason' => (string) $b['reason'],
            ];
        }, $blockStmt->fetchAll());

        jsonResponse([
            'view' => $view,
            'date' => $date,
            'range_start' => $startDate,
            'range_end' => $endDate,
            'summary' => [
                'confirmed_count' => $confirmedCount,
                'awaiting_payment_count' => $awaitingCount,
                'completed_count' => $completedCount,
                'cancelled_count' => $cancelledCount,
                'collected_revenue' => round($collectedRevenue, 2),
                'projected_revenue' => round($projectedRevenue, 2),
                'blocks_count' => count($blocks),
            ],
            'bookings' => $bookings,
            'blocks' => $blocks,
        ]);
    }

    if ($method === 'POST' || $method === 'PATCH') {
        $input = getJsonInput();
        $action = (string) ($input['action'] ?? '');
        $bookingId = (int) ($input['booking_id'] ?? 0);

        if (in_array($action, ['update_payment', 'confirm_signal', 'approve_deposit', 'manual_confirm'], true)) {
            jsonResponse([
                'error' => 'Aprovação manual ou alteração do sinal de 20% é proibida. Utilize "register_balance_payment" para registrar os 80% do atendimento após a confirmação do sinal.',
            ], 403);
        }

        if ($bookingId <= 0 || !in_array($action, ['cancel', 'reactivate', 'complete', 'register_balance_payment'], true)) {
            jsonResponse(['error' => 'Ação ou ID do agendamento inválido.'], 422);
        }

        if ($action === 'cancel') {
            $res = $paymentService->cancelBookingByAdmin($pdo, $admin, $bookingId);
            if (empty($res['ok'])) {
                jsonResponse(['error' => $res['error'] ?? 'Falha ao cancelar.'], (int) ($res['status'] ?? 422));
            }

            $notifData = fetchBookingDetailsForNotification($pdo, $bookingId);
            if ($notifData) {
                $idem = 'booking_cancelled:' . $bookingId . ':' . date('YmdHis');
                sendBookingGmailNotification($pdo, 'booking_cancelled', $notifData, $idem);
            }

            jsonResponse($res['data'] ?? [], (int) ($res['status'] ?? 200));
        }

        if ($action === 'reactivate') {
            $pdo->beginTransaction();

            $checkStmt = $pdo->prepare(
                'SELECT id, booking_date, start_time, total_duration_minutes, status, deposit_status
                 FROM bookings WHERE id = :id FOR UPDATE'
            );
            $checkStmt->execute([':id' => $bookingId]);
            $booking = $checkStmt->fetch();

            if (!$booking) {
                $pdo->rollBack();
                jsonResponse(['error' => 'Agendamento não encontrado.'], 404);
            }

            if ($booking['status'] !== 'cancelled') {
                $pdo->rollBack();
                jsonResponse(['error' => 'Apenas agendamentos cancelados podem ser reativados.'], 422);
            }

            if (($booking['deposit_status'] ?? 'pending') !== 'paid') {
                $pdo->rollBack();
                jsonResponse([
                    'error' => 'Não é possível reativar um agendamento sem o sinal obrigatório de 20% PAGO via Pix.',
                ], 403);
            }

            $bDate = (string) $booking['booking_date'];
            $bStart = substr((string) $booking['start_time'], 0, 5);
            $bDuration = (int) $booking['total_duration_minutes'];

            $slotResolution = resolveRequiredBookingSlots($bDate, $bStart, $bDuration);
            if (!$slotResolution['ok']) {
                $pdo->rollBack();
                $isPast = ($bDate < date('Y-m-d')) || ($bDate === date('Y-m-d') && timeToMinutes($bStart) <= (((int) date('H') * 60) + (int) date('i')));
                $msg = $isPast
                    ? 'Não é possível reativar um agendamento com data ou horário já passado.'
                    : ($slotResolution['error'] ?? 'Horário incompatível com o expediente.');
                jsonResponse(['error' => $msg], 422);
            }

            $requiredSlots = $slotResolution['slots'];

            $blockStmt = $pdo->prepare(
                'SELECT is_full_day, start_time, end_time FROM manual_blocks WHERE block_date = :block_date FOR UPDATE'
            );
            $blockStmt->execute([':block_date' => $bDate]);
            foreach ($blockStmt->fetchAll() as $block) {
                if ((int) $block['is_full_day'] === 1) {
                    $pdo->rollBack();
                    jsonResponse(['error' => 'Esta data está bloqueada manualmente na agenda.'], 409);
                }
                if ($block['start_time'] !== null && $block['end_time'] !== null) {
                    $blStart = timeToMinutes((string) $block['start_time']);
                    $blEnd = timeToMinutes((string) $block['end_time']);
                    foreach ($requiredSlots as $slotSql) {
                        $sm = timeToMinutes($slotSql);
                        if ($sm >= $blStart && $sm < $blEnd) {
                            $pdo->rollBack();
                            jsonResponse(['error' => 'Parte deste horário está bloqueada manualmente na agenda.'], 409);
                        }
                    }
                }
            }

            $insertSlot = $pdo->prepare(
                'INSERT INTO booking_slots (booking_id, slot_date, slot_time) VALUES (:booking_id, :slot_date, :slot_time)'
            );
            foreach ($requiredSlots as $slotSql) {
                $insertSlot->execute([
                    ':booking_id' => $bookingId,
                    ':slot_date' => $bDate,
                    ':slot_time' => $slotSql,
                ]);
            }

            $pdo->prepare(
                'UPDATE bookings
                 SET status = "confirmed",
                     cancelled_at = NULL,
                     cancelled_reason = NULL,
                     reactivated_at = NOW(),
                     balance_status = CASE WHEN balance_status = "cancelled" AND balance_paid_amount > 0 THEN "partial"
                                           WHEN balance_status = "cancelled" THEN "pending"
                                           ELSE balance_status END
                 WHERE id = :id'
            )->execute([':id' => $bookingId]);

            writeBookingAuditLog($pdo, $bookingId, 'reactivated', 'Agendamento (com sinal de 20% pago) reativado e horários travados.', $admin['username']);
            $pdo->commit();

            $notifData = fetchBookingDetailsForNotification($pdo, $bookingId);
            if ($notifData) {
                $idem = 'booking_reactivated:' . $bookingId . ':' . date('YmdHis');
                sendBookingGmailNotification($pdo, 'booking_reactivated', $notifData, $idem);
            }

            jsonResponse([
                'message' => 'Agendamento reativado e horários novamente reservados na agenda!',
                'booking_id' => $bookingId,
            ]);
        }

        if ($action === 'complete') {
            $res = $paymentService->markBookingCompleted($pdo, $admin, $bookingId);
            if (empty($res['ok'])) {
                jsonResponse(['error' => $res['error'] ?? 'Não foi possível concluir o atendimento.'], (int) ($res['status'] ?? 422));
            }
            jsonResponse($res['data'] ?? [], (int) ($res['status'] ?? 200));
        }

        if ($action === 'register_balance_payment') {
            $res = $paymentService->registerBalancePayment($pdo, $admin, $bookingId, $input);
            if (empty($res['ok'])) {
                jsonResponse(['error' => $res['error'] ?? 'Não foi possível registrar o pagamento do saldo.'], (int) ($res['status'] ?? 422));
            }
            jsonResponse($res['data'] ?? [], (int) ($res['status'] ?? 200));
        }
    }

    jsonResponse(['error' => 'Método não permitido.'], 405);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') {
        jsonResponse([
            'error' => 'Não foi possível reativar: parte ou todo o horário já foi ocupado por outra reserva.',
            'code' => 'SLOT_CONFLICT',
        ], 409);
    }
    jsonResponse(['error' => 'Erro ao processar operação na agenda.'], 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['error' => 'Erro ao processar operação na agenda.'], 500);
}
