<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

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

    $stmt = $pdo->prepare(
        'SELECT id, booking_code, booking_date, start_time, end_time,
                total_duration_minutes, subtotal_price, discount_amount, total_price,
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

    $totalBookings = count($rows);
    $confirmedCount = 0;
    $completedCount = 0;
    $cancelledCount = 0;
    $collectedRevenue = 0.0;
    $projectedRevenue = 0.0;

    $bookings = array_map(static function (array $r) use (
        &$confirmedCount,
        &$completedCount,
        &$cancelledCount,
        &$collectedRevenue,
        &$projectedRevenue
    ): array {
        $status = (string) $r['status'];
        $paymentStatus = (string) ($r['payment_status'] ?? 'pending');
        $totalPrice = (float) $r['total_price'];
        $amountPaid = $r['amount_paid'] !== null ? (float) $r['amount_paid'] : null;

        if ($status === 'confirmed') {
            $confirmedCount++;
            $projectedRevenue += $totalPrice;
        } elseif ($status === 'completed') {
            $completedCount++;
        } elseif ($status === 'cancelled') {
            $cancelledCount++;
        }

        if ($status !== 'cancelled' && $paymentStatus === 'paid' && $amountPaid !== null) {
            $collectedRevenue += $amountPaid;
        }

        return [
            'id' => (int) $r['id'],
            'booking_code' => (string) $r['booking_code'],
            'booking_date' => (string) $r['booking_date'],
            'start_time' => substr((string) $r['start_time'], 0, 5),
            'end_time' => substr((string) $r['end_time'], 0, 5),
            'total_price' => $totalPrice,
            'discount_amount' => (float) ($r['discount_amount'] ?? 0),
            'coupon_code' => $r['coupon_code'],
            'client_name' => (string) $r['client_name'],
            'status' => $status,
            'payment_status' => $paymentStatus,
            'amount_paid' => $amountPaid,
            'payment_method' => $r['payment_method'],
        ];
    }, $rows);

    jsonResponse([
        'month' => $monthParam,
        'range_start' => $firstDay,
        'range_end' => $lastDay,
        'basis_note' => 'Totais apurados pela data do atendimento agendado (booking_date).',
        'metrics' => [
            'total_bookings' => $totalBookings,
            'confirmed_count' => $confirmedCount,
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

