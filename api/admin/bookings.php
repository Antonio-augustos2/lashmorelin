<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/gmail.php';

$admin = requireAdminApi();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function fetchBookingDetailsForNotification(PDO $pdo, int $bookingId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, booking_code, booking_date, start_time, end_time, total_price,
                discount_amount, coupon_code, client_name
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
        'discount_amount' => (float) ($b['discount_amount'] ?? 0),
        'coupon_code' => $b['coupon_code'],
        'client_name' => (string) $b['client_name'],
        'services' => $services,
    ];
}

try {
    $pdo = getDb();

    if ($method === 'GET') {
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
                    coupon_code, coupon_campaign_name,
                    client_name, client_whatsapp, notes,
                    payment_status, amount_paid, payment_method, payment_notes, paid_at,
                    completed_at, status, cancelled_at, reactivated_at, created_at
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
        $completedCount = 0;
        $cancelledCount = 0;
        $collectedRevenue = 0.0;
        $projectedRevenue = 0.0;

        $bookings = array_map(static function (array $row) use (
            $servicesByBooking,
            &$confirmedCount,
            &$completedCount,
            &$cancelledCount,
            &$collectedRevenue,
            &$projectedRevenue
        ): array {
            $id = (int) $row['id'];
            $status = (string) $row['status'];
            $paymentStatus = (string) ($row['payment_status'] ?? 'pending');
            $price = (float) $row['total_price'];
            $amountPaid = $row['amount_paid'] !== null ? (float) $row['amount_paid'] : null;

            if ($status === 'confirmed') {
                $confirmedCount++;
                $projectedRevenue += $price;
            } elseif ($status === 'completed') {
                $completedCount++;
            } else {
                $cancelledCount++;
            }

            if ($status !== 'cancelled' && $paymentStatus === 'paid' && $amountPaid !== null) {
                $collectedRevenue += $amountPaid;
            }

            return [
                'id' => $id,
                'booking_code' => (string) $row['booking_code'],
                'booking_date' => (string) $row['booking_date'],
                'start_time' => substr((string) $row['start_time'], 0, 5),
                'end_time' => substr((string) $row['end_time'], 0, 5),
                'total_duration_minutes' => (int) $row['total_duration_minutes'],
                'subtotal_price' => (float) ($row['subtotal_price'] ?? $price),
                'discount_amount' => (float) ($row['discount_amount'] ?? 0),
                'total_price' => $price,
                'coupon_code' => $row['coupon_code'],
                'coupon_campaign_name' => $row['coupon_campaign_name'],
                'client_name' => (string) $row['client_name'],
                'client_whatsapp' => (string) $row['client_whatsapp'],
                'client_whatsapp_digits' => normalizeWhatsappDigits((string) $row['client_whatsapp']),
                'notes' => $row['notes'],
                'payment_status' => $paymentStatus,
                'amount_paid' => $amountPaid,
                'payment_method' => $row['payment_method'],
                'payment_notes' => $row['payment_notes'],
                'paid_at' => $row['paid_at'],
                'completed_at' => $row['completed_at'],
                'status' => $status,
                'cancelled_at' => $row['cancelled_at'],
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

        if ($bookingId <= 0 || !in_array($action, ['cancel', 'reactivate', 'complete', 'update_payment'], true)) {
            jsonResponse(['error' => 'Ação ou ID do agendamento inválido.'], 422);
        }

        if ($action === 'cancel') {
            $pdo->beginTransaction();

            $checkStmt = $pdo->prepare('SELECT id, status FROM bookings WHERE id = :id FOR UPDATE');
            $checkStmt->execute([':id' => $bookingId]);
            $booking = $checkStmt->fetch();

            if (!$booking) {
                $pdo->rollBack();
                jsonResponse(['error' => 'Agendamento não encontrado.'], 404);
            }

            if ($booking['status'] === 'cancelled') {
                $pdo->rollBack();
                jsonResponse(['message' => 'Este agendamento já estava cancelado.']);
            }

            if ($booking['status'] === 'completed') {
                $pdo->rollBack();
                jsonResponse(['error' => 'Não é possível cancelar um atendimento já concluído.'], 422);
            }

            $updateStmt = $pdo->prepare(
                'UPDATE bookings SET status = "cancelled", cancelled_at = NOW() WHERE id = :id'
            );
            $updateStmt->execute([':id' => $bookingId]);

            $deleteSlotsStmt = $pdo->prepare('DELETE FROM booking_slots WHERE booking_id = :booking_id');
            $deleteSlotsStmt->execute([':booking_id' => $bookingId]);

            writeBookingAuditLog($pdo, $bookingId, 'cancelled', 'Horários liberados na agenda pública.', $admin['username']);
            $pdo->commit();

            $notifData = fetchBookingDetailsForNotification($pdo, $bookingId);
            if ($notifData) {
                $idem = 'booking_cancelled:' . $bookingId . ':' . date('YmdHis');
                sendBookingGmailNotification($pdo, 'booking_cancelled', $notifData, $idem);
            }

            jsonResponse([
                'message' => 'Agendamento cancelado e horários liberados na agenda pública.',
                'booking_id' => $bookingId,
            ]);
        }

        if ($action === 'reactivate') {
            $pdo->beginTransaction();

            $checkStmt = $pdo->prepare(
                'SELECT id, booking_date, start_time, total_duration_minutes, status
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

            $bDate = (string) $booking['booking_date'];
            $bStart = substr((string) $booking['start_time'], 0, 5);
            $bDuration = (int) $booking['total_duration_minutes'];

            $slotResolution = resolveRequiredBookingSlots($bDate, $bStart, $bDuration);
            if (!$slotResolution['ok']) {
                $pdo->rollBack();
                $isPast = ($bDate < date('Y-m-d')) || ($bDate === date('Y-m-d') && timeToMinutes($bStart) <= (((int) date('H') * 60) + (int) date('i')));
                $msg = $isPast
                    ? 'Não é possível reativar um agendamento com data ou horário já passado. Crie um novo horário se a cliente for atendida novamente.'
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
                    jsonResponse(['error' => 'Esta data está bloqueada manualmente na agenda. Remova o bloqueio antes de reativar.'], 409);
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

            $updateStmt = $pdo->prepare(
                'UPDATE bookings SET status = "confirmed", cancelled_at = NULL, reactivated_at = NOW() WHERE id = :id'
            );
            $updateStmt->execute([':id' => $bookingId]);

            writeBookingAuditLog($pdo, $bookingId, 'reactivated', 'Agendamento reativado e slots travados atomicamente.', $admin['username']);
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

        if ($action === 'complete' || $action === 'update_payment') {
            $paymentStatus = ($input['payment_status'] ?? 'paid') === 'paid' ? 'paid' : 'pending';
            $amountPaidRaw = $input['amount_paid'] ?? null;
            $paymentMethod = trim((string) ($input['payment_method'] ?? ''));
            $paymentNotes = trim((string) ($input['payment_notes'] ?? ''));

            $amountPaid = null;
            if ($paymentStatus === 'paid') {
                if ($amountPaidRaw === null || $amountPaidRaw === '' || !is_numeric($amountPaidRaw) || (float) $amountPaidRaw < 0) {
                    jsonResponse(['error' => 'Informe um valor recebido válido (maior ou igual a R$ 0,00) para registrar pagamento.'], 422);
                }
                $amountPaid = round((float) $amountPaidRaw, 2);
            }

            $pdo->beginTransaction();

            $checkStmt = $pdo->prepare('SELECT id, status FROM bookings WHERE id = :id FOR UPDATE');
            $checkStmt->execute([':id' => $bookingId]);
            $booking = $checkStmt->fetch();

            if (!$booking) {
                $pdo->rollBack();
                jsonResponse(['error' => 'Agendamento não encontrado.'], 404);
            }

            if ($booking['status'] === 'cancelled') {
                $pdo->rollBack();
                jsonResponse(['error' => 'Reative o agendamento antes de concluir ou registrar pagamento.'], 422);
            }

            $nextStatus = $action === 'complete' ? 'completed' : (string) $booking['status'];
            $updateStmt = $pdo->prepare(
                'UPDATE bookings
                 SET status = :status,
                     completed_at = CASE WHEN :is_complete = 1 THEN COALESCE(completed_at, NOW()) ELSE completed_at END,
                     payment_status = :payment_status,
                     amount_paid = :amount_paid,
                     payment_method = :payment_method,
                     payment_notes = :payment_notes,
                     paid_at = CASE WHEN :payment_status2 = "paid" THEN COALESCE(paid_at, NOW()) ELSE NULL END
                 WHERE id = :id'
            );
            $updateStmt->execute([
                ':status' => $nextStatus,
                ':is_complete' => $action === 'complete' ? 1 : 0,
                ':payment_status' => $paymentStatus,
                ':amount_paid' => $amountPaid !== null ? number_format($amountPaid, 2, '.', '') : null,
                ':payment_method' => $paymentMethod !== '' ? mb_substr($paymentMethod, 0, 60) : null,
                ':payment_notes' => $paymentNotes !== '' ? mb_substr($paymentNotes, 0, 255) : null,
                ':payment_status2' => $paymentStatus,
                ':id' => $bookingId,
            ]);

            $detail = $action === 'complete' ? 'Atendimento marcado como concluído.' : 'Pagamento atualizado.';
            if ($paymentStatus === 'paid' && $amountPaid !== null) {
                $detail .= ' Valor recebido: ' . formatPriceBrl($amountPaid);
            }
            writeBookingAuditLog($pdo, $bookingId, $action === 'complete' ? 'completed' : 'payment_updated', $detail, $admin['username']);
            $pdo->commit();

            jsonResponse([
                'message' => $action === 'complete'
                    ? 'Atendimento concluído e dados financeiros atualizados.'
                    : 'Registro de pagamento atualizado.',
                'booking_id' => $bookingId,
            ]);
        }
    }

    jsonResponse(['error' => 'Método não permitido.'], 405);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') {
        jsonResponse([
            'error' => 'Não foi possível reativar: parte ou todo o horário já foi ocupado por outra reserva. A reserva concorrente foi preservada.',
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
