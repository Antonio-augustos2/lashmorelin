<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/payments/PaymentService.php';

requireAdminApi();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['error' => 'Método não permitido.'], 405);
}

$monthParam = trim((string) ($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
    jsonResponse(['error' => 'Parâmetro month inválido. Use YYYY-MM.'], 422);
}

$firstDay = $monthParam . '-01';
$dt = DateTimeImmutable::createFromFormat('!Y-m-d', $firstDay);
if ($dt === false) {
    jsonResponse(['error' => 'Mês inválido.'], 422);
}
$lastDay = $dt->format('Y-m-t');

try {
    $pdo = getDb();
    $paymentService = new PaymentService();
    $paymentRepo = new PaymentRepository();
    $paymentService->expireStaleOnlineBookings($pdo);

    $stmt = $pdo->prepare(
        'SELECT id, booking_code, booking_date, start_time, end_time,
                total_duration_minutes, subtotal_price, discount_amount, total_price,
                deposit_percent, deposit_amount, remaining_amount,
                deposit_status, balance_status, balance_paid_amount,
                coupon_code, client_name, client_whatsapp, status,
                payment_status, amount_paid, payment_method, paid_at, completed_at
         FROM bookings
         WHERE booking_date BETWEEN :start_date AND :end_date
         ORDER BY booking_date ASC, start_time ASC, id ASC'
    );
    $stmt->execute([
        ':start_date' => $firstDay,
        ':end_date' => $lastDay,
    ]);
    $rows = $stmt->fetchAll();

    $bookingIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
    $depositsByBooking = $paymentRepo->findLatestDepositsForBookingIds($pdo, $bookingIds);

    $totalBookings = count($rows);
    $confirmedCount = 0;
    $awaitingCount = 0;
    $completedCount = 0;
    $cancelledCount = 0;
    $collectedRevenue = 0.0;
    $projectedRevenue = 0.0;

    $bookings = array_map(static function (array $r) use (
        $depositsByBooking,
        &$confirmedCount,
        &$awaitingCount,
        &$completedCount,
        &$cancelledCount,
        &$collectedRevenue,
        &$projectedRevenue
    ): array {
        $id = (int) $r['id'];
        $status = (string) $r['status'];
        $depRow = $depositsByBooking[$id] ?? null;

        $totalPrice = (float) $r['total_price'];
        $depositAmount = (float) ($r['deposit_amount'] ?? PaymentValidator::calculateDepositBreakdown($totalPrice)['deposit_amount']);
        $remainingAmount = (float) ($r['remaining_amount'] ?? round($totalPrice - $depositAmount, 2));
        $depositStatus = (string) ($depRow['status'] ?? $r['deposit_status'] ?? 'pending');
        $balanceStatus = (string) ($r['balance_status'] ?? 'pending');
        $balancePaidAmount = (float) ($r['balance_paid_amount'] ?? 0.0);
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
        } elseif ($status === 'cancelled') {
            $cancelledCount++;
        }

        if ($totalReceived > 0 && $depositStatus !== 'refunded') {
            $collectedRevenue += $totalReceived;
        }

        return [
            'id' => $id,
            'booking_code' => (string) $r['booking_code'],
            'booking_date' => (string) $r['booking_date'],
            'start_time' => substr((string) $r['start_time'], 0, 5),
            'end_time' => substr((string) $r['end_time'], 0, 5),
            'total_price' => $totalPrice,
            'deposit_amount' => $depositAmount,
            'remaining_amount' => $remainingAmount,
            'deposit_status' => $depositStatus,
            'deposit_status_label' => PaymentValidator::getDepositStatusLabel($depositStatus),
            'balance_status' => $balanceStatus,
            'balance_status_label' => PaymentValidator::getBalanceStatusLabel($balanceStatus),
            'balance_paid_amount' => $balancePaidAmount,
            'balance_due' => $balanceDue,
            'total_received' => $totalReceived,
            'discount_amount' => (float) ($r['discount_amount'] ?? 0),
            'coupon_code' => $r['coupon_code'],
            'client_name' => (string) $r['client_name'],
            'status' => $status,
            'status_code' => PaymentValidator::getBookingStatusCode($status),
            'status_label' => PaymentValidator::getBookingStatusLabel($status),
            'txid' => $depRow['txid'] ?? null,
        ];
    }, $rows);

    jsonResponse([
        'month' => $monthParam,
        'range_start' => $firstDay,
        'range_end' => $lastDay,
        'basis_note' => 'Totais apurados pela data agendada (booking_date): Arrecadado = sinais pagos + saldos recebidos; Previsão = saldo restante devido de agendamentos confirmados.',
        'metrics' => [
            'total_bookings' => $totalBookings,
            'confirmed_count' => $confirmedCount,
            'awaiting_payment_count' => $awaitingCount,
            'completed_count' => $completedCount,
            'cancelled_count' => $cancelledCount,
            'collected_revenue' => round($collectedRevenue, 2),
            'projected_revenue' => round($projectedRevenue, 2),
        ],
        'bookings' => $bookings,
    ]);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro ao carregar o dashboard mensal.'], 500);
}
