<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/payments/PaymentService.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['error' => 'Método não permitido.'], 405);
}

try {
    $pdo = getDb();
    $paymentService = new PaymentService();
    $paymentService->expireStaleOnlineBookings($pdo);

    // Modo 1: Consultar dias bloqueados/indisponíveis em um mês (YYYY-MM)
    if (isset($_GET['month'])) {
        $month = trim((string) $_GET['month']);
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            jsonResponse(['error' => 'Parâmetro month inválido. Use YYYY-MM.'], 422);
        }

        $firstDay = $month . '-01';
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $firstDay);
        if ($dt === false) {
            jsonResponse(['error' => 'Mês inválido.'], 422);
        }
        $lastDay = $dt->format('Y-m-t');

        $stmt = $pdo->prepare(
            'SELECT block_date, reason
             FROM manual_blocks
             WHERE is_full_day = 1 AND block_date BETWEEN :start_date AND :end_date'
        );
        $stmt->execute([
            ':start_date' => $firstDay,
            ':end_date' => $lastDay,
        ]);

        $blockedDates = [];
        foreach ($stmt->fetchAll() as $row) {
            $blockedDates[$row['block_date']] = $row['reason'] ?: 'Dia indisponível';
        }

        jsonResponse([
            'month' => $month,
            'today' => date('Y-m-d'),
            'blocked_dates' => $blockedDates,
        ]);
    }

    // Modo 2: Consultar grade detalhada de horários de uma data específica
    $date = trim((string) ($_GET['date'] ?? ''));
    $duration = (int) ($_GET['duration'] ?? SLOT_STEP_MINUTES);

    if ($date === '') {
        jsonResponse(['error' => 'Informe o parâmetro date (YYYY-MM-DD) ou month (YYYY-MM).'], 422);
    }

    $availability = computeDayAvailability($pdo, $date, $duration);
    jsonResponse($availability);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro ao consultar disponibilidade.'], 500);
}
