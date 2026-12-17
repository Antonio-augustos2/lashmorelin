<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execução permitida apenas via CLI.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/payments/PaymentService.php';

$pdo = getDb();
$service = new PaymentService();
$expiredCount = $service->expireStaleOnlineBookings($pdo);

echo sprintf("[%s] Cobranças Pix expiradas liberadas: %d\n", date('Y-m-d H:i:s'), $expiredCount);
