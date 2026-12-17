<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execução permitida apenas via CLI.');
}

// Isolar ambiente de teste sem disparar e-mails reais nem exigir credenciais Efí externas
$_ENV['EFI_ENV'] = 'homologation';
$_SERVER['EFI_ENV'] = 'homologation';
$_ENV['EFI_CLIENT_ID'] = 'test_client_id';
$_SERVER['EFI_CLIENT_ID'] = 'test_client_id';
$_ENV['EFI_CLIENT_SECRET'] = 'test_client_secret';
$_SERVER['EFI_CLIENT_SECRET'] = 'test_client_secret';
$_ENV['EFI_PIX_KEY'] = 'sandbox-pix-key@helenamorelin.test';
$_SERVER['EFI_PIX_KEY'] = 'sandbox-pix-key@helenamorelin.test';
$_ENV['EFI_WEBHOOK_SKIP_MTLS'] = 'true';
$_SERVER['EFI_WEBHOOK_SKIP_MTLS'] = 'true';
$_ENV['EFI_WEBHOOK_HMAC_SECRET'] = 'test_hmac_secret_hm_2026';
$_SERVER['EFI_WEBHOOK_HMAC_SECRET'] = 'test_hmac_secret_hm_2026';
$_ENV['EFI_WEBHOOK_ALLOWED_IPS'] = '';
$_SERVER['EFI_WEBHOOK_ALLOWED_IPS'] = '';
$_ENV['GMAIL_REFRESH_TOKEN'] = '';
$_SERVER['GMAIL_REFRESH_TOKEN'] = '';

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/payments/PaymentService.php';

$pdo = getDb();
ensureInitialAdminUser($pdo);

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assertSame(mixed $expected, mixed $actual, string $label): void
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label} — esperado: " . var_export($expected, true) . " | atual: " . var_export($actual, true) . "\n";
    }
}

// -------------------------------------------------------------------------
// 1. TESTES DE CÁLCULO DE 20% SINAL / 80% SALDO (EXATIDÃO EM CENTAVOS)
// -------------------------------------------------------------------------
$calcCases = [
    [100.00, 20.00, 80.00],
    [200.00, 40.00, 160.00],
    [350.00, 70.00, 280.00],
    [99.90, 19.98, 79.92],
    [33.33, 6.67, 26.66],
];

foreach ($calcCases as [$tot, $expDep, $expRem]) {
    $res = PaymentValidator::calculateDepositBreakdown($tot);
    assertSame($expDep, $res['deposit_amount'], "Cálculo ({$tot}): sinal 20% = {$expDep}");
    assertSame($expRem, $res['remaining_amount'], "Cálculo ({$tot}): saldo 80% = {$expRem}");
    assertSame($tot, round($res['deposit_amount'] + $res['remaining_amount'], 2), "Cálculo ({$tot}): soma exata preservada");
}

// Simulador controlado da API Efí (Homologação) com opção de falha forçada
$mockCharges = [];
$forceEfiFailure = false;
$lastChargeRequestBody = null;

$mockTransport = static function (string $method, string $path, ?array $body, array $headers) use (&$mockCharges, &$forceEfiFailure, &$lastChargeRequestBody): array {
    if ($forceEfiFailure) {
        return ['ok' => false, 'status' => 500, 'error' => 'Indisponibilidade simulada da API Efí'];
    }

    if ($method === 'POST' && $path === '/oauth/token') {
        return ['ok' => true, 'status' => 200, 'data' => ['access_token' => 'mock_efi_token', 'expires_in' => 3600]];
    }

    if ($method === 'PUT' && preg_match('#^/v2/cob/([^/]+)$#', $path, $m)) {
        $txid = urldecode($m[1]);
        $lastChargeRequestBody = $body;
        $locId = 9500 + count($mockCharges) + 1;
        $mockCharges[$txid] = [
            'txid' => $txid,
            'status' => 'ATIVA',
            'valor' => $body['valor'],
            'loc' => ['id' => $locId],
            'pixCopiaECola' => '00020101021226830014BR.GOV.BCB.PIX2561sandbox.efipay.com.br/qr/' . $txid,
            'pix' => [],
        ];
        return ['ok' => true, 'status' => 201, 'data' => $mockCharges[$txid]];
    }

    if ($method === 'GET' && preg_match('#^/v2/loc/(\d+)/qrcode$#', $path, $m)) {
        $locId = (int) $m[1];
        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'qrcode' => '00020101021226830014BR.GOV.BCB.PIX2561sandbox.efipay.com.br/loc/' . $locId,
                'imagemQrcode' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            ],
        ];
    }

    if ($method === 'GET' && preg_match('#^/v2/cob/([^/]+)$#', $path, $m)) {
        $txid = urldecode($m[1]);
        if (!isset($mockCharges[$txid])) {
            return ['ok' => false, 'status' => 404, 'error' => 'Cobrança não encontrada na Efí'];
        }
        return ['ok' => true, 'status' => 200, 'data' => $mockCharges[$txid]];
    }

    return ['ok' => false, 'status' => 404, 'error' => 'Mock route not found: ' . $method . ' ' . $path];
};

$efi = new EfiPixService($mockTransport);
$repo = new PaymentRepository();
$logger = new PaymentEventLogger();
$service = new PaymentService($repo, $logger, $efi);

$adminRow = $pdo->query('SELECT id, username, display_name FROM admin_users LIMIT 1')->fetch();
$admin = [
    'id' => (int) $adminRow['id'],
    'username' => (string) $adminRow['username'],
    'display_name' => (string) $adminRow['display_name'],
];

// Seleciona 1 serviço ativo real (menor duração para caber vários slots no mesmo dia)
$srv = $pdo->query('SELECT id, name, duration_minutes, price FROM services WHERE is_active = 1 ORDER BY duration_minutes ASC LIMIT 1')->fetch();
assertTrue(is_array($srv), 'Serviço ativo encontrado no catálogo para testes');
$serviceId = (int) $srv['id'];
$servicePrice = (float) $srv['price'];
$expectedBreakdown = PaymentValidator::calculateDepositBreakdown($servicePrice);
$depositAmt = $expectedBreakdown['deposit_amount'];
$remainingAmt = $expectedBreakdown['remaining_amount'];
$depositStr = number_format($depositAmt, 2, '.', '');
$fullPriceStr = number_format($servicePrice, 2, '.', '');

// Data útil futura garantida (segunda a sexta + 35 dias)
$baseDt = new DateTimeImmutable('+35 days');
while ((int) $baseDt->format('N') >= 6) {
    $baseDt = $baseDt->modify('+1 day');
}
$testDate = $baseDt->format('Y-m-d');

$createdBookingIds = [];

try {
    // -------------------------------------------------------------------------
    // 2. RESTRIÇÕES DE NEGÓCIO NO CHECKOUT
    // -------------------------------------------------------------------------
    $noAck = $service->createBookingWithPayment($pdo, [
        'service_ids' => [$serviceId],
        'date' => $testDate,
        'start_time' => '08:00',
        'client_name' => 'Cliente Sem Termo',
        'client_whatsapp' => '14999990001',
        'no_refund_acknowledged' => false,
    ]);
    assertSame(false, $noAck['ok'] ?? true, 'Restrição: exige checkbox de não-estorno do sinal');
    assertSame(422, $noAck['status'] ?? 0, 'Restrição: retorna 422 sem checkbox');

    $tryInPerson = $service->createBookingWithPayment($pdo, [
        'service_ids' => [$serviceId],
        'date' => $testDate,
        'start_time' => '08:00',
        'client_name' => 'Cliente Tentativa Presencial',
        'client_whatsapp' => '14999990002',
        'payment_modality' => 'in_person',
        'payment_method' => 'cash',
        'no_refund_acknowledged' => true,
    ]);
    assertSame(false, $tryInPerson['ok'] ?? true, 'Restrição: bloqueia tentativa de sinal presencial');
    assertSame(422, $tryInPerson['status'] ?? 0, 'Restrição: sinal presencial retorna 422');

    $tryCardSignal = $service->createBookingWithPayment($pdo, [
        'service_ids' => [$serviceId],
        'date' => $testDate,
        'start_time' => '08:00',
        'client_name' => 'Cliente Tentativa Cartao Sinal',
        'client_whatsapp' => '14999990003',
        'payment_modality' => 'online',
        'payment_method' => 'credit_card',
        'no_refund_acknowledged' => true,
    ]);
    assertSame(false, $tryCardSignal['ok'] ?? true, 'Restrição: sinal online aceita apenas Pix');

    // Falha de comunicação com Efí faz rollback e não prende horário
    $forceEfiFailure = true;
    $efiFailRes = $service->createBookingWithPayment($pdo, [
        'service_ids' => [$serviceId],
        'date' => $testDate,
        'start_time' => '08:00',
        'client_name' => 'Cliente Falha Efi',
        'client_whatsapp' => '14999990004',
        'no_refund_acknowledged' => true,
    ]);
    assertSame(502, $efiFailRes['status'] ?? 0, 'Falha Efí: retorna 502 e não cria agendamento');
    $slotAfterFail = $pdo->prepare('SELECT COUNT(*) FROM booking_slots WHERE slot_date = :d AND slot_time = "08:00:00"');
    $slotAfterFail->execute([':d' => $testDate]);
    assertSame(0, (int) $slotAfterFail->fetchColumn(), 'Falha Efí: horário 08:00 permanece livre após rollback');
    $forceEfiFailure = false;

    // Tentativa de adulterar valor/percentual pelo frontend (100% ignorado pelo backend!)
    $resMain = $service->createBookingWithPayment($pdo, [
        'service_ids' => [$serviceId],
        'date' => $testDate,
        'start_time' => '08:00',
        'client_name' => 'Cliente Teste Sinal 20%',
        'client_whatsapp' => '14999991000',
        'total_price' => 1.00,
        'deposit_percent' => 1.00,
        'deposit_amount' => 0.01,
        'no_refund_acknowledged' => true,
    ]);
    assertTrue(!empty($resMain['ok']), 'Sinal (20%): agendamento criado após erro simulado (slot estava livre)');
    $b1 = $resMain['data']['booking'];
    $createdBookingIds[] = (int) $b1['id'];
    $txid1 = (string) $b1['payment']['txid'];
    $tok1 = (string) $b1['payment']['payment_token'];

    assertSame('awaiting_payment', $b1['status'], 'Sinal: agendamento nasce como awaiting_payment (AGUARDANDO_SINAL)');
    assertSame($servicePrice, $b1['total_price'], 'Segurança: valor total vem do banco, ignorando manipulação do frontend');
    assertSame($depositAmt, $b1['deposit_amount'], 'Cálculo Backend: sinal = exatamente 20% do serviço');
    assertSame($remainingAmt, $b1['remaining_amount'], 'Cálculo Backend: saldo = exatamente 80% restantes');
    assertSame($depositStr, $lastChargeRequestBody['valor']['original'] ?? '', 'Efí API: cobrança criada exclusivamente no valor do sinal de 20%');
    assertTrue(str_starts_with((string) ($b1['payment']['qr_code_image'] ?? ''), 'data:image/png;base64,'), 'Frontend Data: QR Code gerado');
    assertTrue(str_contains((string) ($b1['payment']['qr_code_text'] ?? ''), 'BR.GOV.BCB.PIX'), 'Frontend Data: Pix Copia e Cola gerado');

    // Tentativa de aprovar/concluir ou registrar saldo ANTES do sinal pago
    $prematureComplete = $service->markBookingCompleted($pdo, $admin, (int) $b1['id']);
    assertSame(403, $prematureComplete['status'] ?? 0, 'Restrição Admin: proíbe concluir atendimento sem sinal PAGO');
    $prematureBalance = $service->registerBalancePayment($pdo, $admin, (int) $b1['id'], [
        'payment_method' => 'cash',
        'amount' => $remainingAmt,
    ]);
    assertSame(403, $prematureBalance['status'] ?? 0, 'Restrição Admin: proíbe registrar saldo antes do sinal PAGO');

    // Concorrência: 2ª cliente tentando reservar 08:00 simultaneamente
    $concurrentRes = $service->createBookingWithPayment($pdo, [
        'service_ids' => [$serviceId],
        'date' => $testDate,
        'start_time' => '08:00',
        'client_name' => 'Cliente Concorrente',
        'client_whatsapp' => '14999991001',
        'no_refund_acknowledged' => true,
    ]);
    assertSame(409, $concurrentRes['status'] ?? 0, 'Concorrência: bloqueia reserva dupla no mesmo horário (409)');

    // -------------------------------------------------------------------------
    // 3. WEBHOOK E CONFIRMAÇÃO AUTOMÁTICA DO SINAL
    // -------------------------------------------------------------------------
    $badHmac = $service->processEfiWebhookNotification($pdo, [
        'pix' => [['txid' => $txid1, 'endToEndId' => 'E111', 'valor' => $depositStr]],
    ], ['hmac' => 'invalido']);
    assertSame(401, $badHmac['status'] ?? 0, 'Webhook: rejeita HMAC inválido (401)');

    $e2e1 = 'E12345678202612101600s0100000001';
    // Divergência de valor (ex: pagou 1.00 em vez dos 20%)
    $mockCharges[$txid1]['status'] = 'CONCLUIDA';
    $mockCharges[$txid1]['pix'] = [['endToEndId' => $e2e1, 'txid' => $txid1, 'valor' => '1.00']];
    $mismatchWh = $service->processEfiWebhookNotification($pdo, [
        'pix' => [['txid' => $txid1, 'endToEndId' => $e2e1, 'valor' => '1.00']],
    ], ['hmac' => EFI_WEBHOOK_HMAC_SECRET]);
    assertSame(1, $mismatchWh['summary']['rejected'] ?? 0, 'Webhook: rejeita valor divergente do sinal de 20%');

    // Webhook válido com exatos 20%
    $mockCharges[$txid1]['status'] = 'CONCLUIDA';
    $mockCharges[$txid1]['pix'] = [['endToEndId' => $e2e1, 'txid' => $txid1, 'valor' => $depositStr]];
    $validWh = $service->processEfiWebhookNotification($pdo, [
        'pix' => [['txid' => $txid1, 'endToEndId' => $e2e1, 'valor' => $depositStr]],
    ], ['hmac' => EFI_WEBHOOK_HMAC_SECRET]);
    assertSame(200, $validWh['status'] ?? 0, 'Webhook: notificação legítima aceita (200)');
    assertSame(1, $validWh['summary']['confirmed'] ?? 0, 'Webhook: sinal de 20% confirmado automaticamente');

    $b1After = $repo->findBookingById($pdo, (int) $b1['id']);
    assertSame('confirmed', $b1After['status'], 'Webhook: agendamento atualizado para confirmed');
    assertSame('paid', $b1After['deposit_status'], 'Webhook: deposit_status atualizado para paid');
    assertSame('pending', $b1After['balance_status'], 'Webhook: saldo restante (80%) permanece pending');
    assertSame(number_format($depositAmt, 2, '.', ''), (string) $b1After['amount_paid'], 'Webhook: amount_paid = valor do sinal');

    // Duplicidade do webhook
    $dupWh = $service->processEfiWebhookNotification($pdo, [
        'pix' => [['txid' => $txid1, 'endToEndId' => $e2e1, 'valor' => $depositStr]],
    ], ['hmac' => EFI_WEBHOOK_HMAC_SECRET]);
    assertSame(1, $dupWh['summary']['duplicates'] ?? 0, 'Webhook: notificação duplicada é idempotente');

    // -------------------------------------------------------------------------
    // 4. PAGAMENTO DO SALDO RESTANTE (80%) — PARCIAL, INTEGRAL & BLOQUEIO EXCESSO
    // -------------------------------------------------------------------------
    // Tentativa de receber valor acima do saldo devido
    $overPay = $service->registerBalancePayment($pdo, $admin, (int) $b1['id'], [
        'payment_method' => 'pix',
        'amount' => $remainingAmt + 10.00,
    ]);
    assertSame(422, $overPay['status'] ?? 0, 'Saldo (80%): rejeita recebimento superior ao saldo devido');

    // Pagamento parcial (ex.: metade em Dinheiro, restante no Cartão de Crédito)
    $part1 = round($remainingAmt / 2, 2);
    $part2 = round($remainingAmt - $part1, 2);

    $p1Res = $service->registerBalancePayment($pdo, $admin, (int) $b1['id'], [
        'payment_method' => 'cash',
        'amount' => $part1,
        'notes' => 'Entrada presencial em dinheiro',
        'mark_completed' => false,
    ]);
    assertTrue(!empty($p1Res['ok']), 'Saldo (80%): registra primeiro pagamento parcial em dinheiro');
    assertSame('partial', $p1Res['data']['balance_status'] ?? '', 'Saldo (80%): status atualizado para partial');
    assertSame($part2, $p1Res['data']['balance_due'] ?? -1, 'Saldo (80%): valor devido atualizado corretamente');

    $p2Res = $service->registerBalancePayment($pdo, $admin, (int) $b1['id'], [
        'payment_method' => 'credit_card',
        'amount' => $part2,
        'transaction_ref' => 'NSU-998877',
        'mark_completed' => true,
    ]);
    assertTrue(!empty($p2Res['ok']), 'Saldo (80%): quita restante no cartão de crédito');
    assertSame('paid', $p2Res['data']['balance_status'] ?? '', 'Saldo (80%): status atualizado para paid');
    assertSame(0.0, $p2Res['data']['balance_due'] ?? -1, 'Saldo (80%): valor devido zerado');
    assertSame($servicePrice, $p2Res['data']['total_received'] ?? -1, 'Saldo (80%): total recebido = 100% do serviço');

    // Preservação do registro do sinal após pagamento do saldo
    $depAfterBalance = $repo->findLatestPaymentByBookingId($pdo, (int) $b1['id'], false, 'deposit');
    assertSame('paid', $depAfterBalance['status'] ?? '', 'Integridade: registro do sinal permanece intacto');
    assertSame($e2e1, $depAfterBalance['end_to_end_id'] ?? '', 'Integridade: e2eId do sinal preservado');

    // Formas Pix presencial e Débito no saldo integral em nova reserva
    foreach (['pix', 'debit_card'] as $idx => $balMethod) {
        $startT = $idx === 0 ? '09:00' : '10:00';
        $bNew = $service->createBookingWithPayment($pdo, [
            'service_ids' => [$serviceId],
            'date' => $testDate,
            'start_time' => $startT,
            'client_name' => "Cliente Saldo {$balMethod}",
            'client_whatsapp' => '1499999200' . $idx,
            'no_refund_acknowledged' => true,
        ])['data']['booking'];
        $createdBookingIds[] = (int) $bNew['id'];
        $tId = (string) $bNew['payment']['txid'];
        $eId = 'E99900000000000000000000000000' . $idx;
        $mockCharges[$tId]['status'] = 'CONCLUIDA';
        $mockCharges[$tId]['pix'] = [['endToEndId' => $eId, 'txid' => $tId, 'valor' => $depositStr]];
        $service->processEfiWebhookNotification($pdo, ['pix' => [['txid' => $tId, 'endToEndId' => $eId, 'valor' => $depositStr]]], ['hmac' => EFI_WEBHOOK_HMAC_SECRET]);

        $balFull = $service->registerBalancePayment($pdo, $admin, (int) $bNew['id'], [
            'payment_method' => $balMethod,
            'amount' => $remainingAmt,
            'mark_completed' => true,
        ]);
        assertTrue(!empty($balFull['ok']), "Saldo ({$balMethod}): pagamento integral aceito");
        assertSame('paid', $balFull['data']['balance_status'] ?? '', "Saldo ({$balMethod}): saldo quitado");
    }

    // -------------------------------------------------------------------------
    // 5. CANCELAMENTO COM SINAL PAGO -> NÃO DEVOLVE O SINAL & EXPIRAÇÃO/ATRASO
    // -------------------------------------------------------------------------
    $bRetain = $service->createBookingWithPayment($pdo, [
        'service_ids' => [$serviceId],
        'date' => $testDate,
        'start_time' => '13:00',
        'client_name' => 'Cliente Cancelamento Retem Sinal',
        'client_whatsapp' => '14999993000',
        'no_refund_acknowledged' => true,
    ])['data']['booking'];
    $createdBookingIds[] = (int) $bRetain['id'];
    $txRetain = (string) $bRetain['payment']['txid'];
    $e2eRetain = 'E888000000000000000000000000001';
    $mockCharges[$txRetain]['status'] = 'CONCLUIDA';
    $mockCharges[$txRetain]['pix'] = [['endToEndId' => $e2eRetain, 'txid' => $txRetain, 'valor' => $depositStr]];
    $service->processEfiWebhookNotification($pdo, ['pix' => [['txid' => $txRetain, 'endToEndId' => $e2eRetain, 'valor' => $depositStr]]], ['hmac' => EFI_WEBHOOK_HMAC_SECRET]);

    $cancelRetain = $service->cancelBookingByAdmin($pdo, $admin, (int) $bRetain['id']);
    assertTrue(!empty($cancelRetain['ok']), 'Cancelamento com sinal pago: executado');
    $bRetainRow = $repo->findBookingById($pdo, (int) $bRetain['id']);
    assertSame('cancelled', $bRetainRow['status'], 'Cancelamento: agendamento cancelado');
    assertSame('paid', $bRetainRow['deposit_status'], 'Política Não-Estorno: sinal de 20% permanece retido (paid) sem devolução');
    assertSame('cancelled', $bRetainRow['balance_status'], 'Cancelamento: saldo pendente cancelado');

    // Expiração & Notificação Atrasada após outro cliente reservar o horário
    $bExp = $service->createBookingWithPayment($pdo, [
        'service_ids' => [$serviceId],
        'date' => $testDate,
        'start_time' => '14:00',
        'client_name' => 'Cliente Sinal Expirado',
        'client_whatsapp' => '14999994000',
        'no_refund_acknowledged' => true,
    ])['data']['booking'];
    $createdBookingIds[] = (int) $bExp['id'];
    $txExp = (string) $bExp['payment']['txid'];
    $tokExp = (string) $bExp['payment']['payment_token'];

    $pdo->prepare('UPDATE bookings SET expires_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE id = :id')->execute([':id' => (int) $bExp['id']]);
    $pdo->prepare('UPDATE payments SET expires_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE booking_id = :id')->execute([':id' => (int) $bExp['id']]);

    $expStatus = $service->getClientPaymentStatus($pdo, $bExp['booking_code'], $tokExp);
    assertSame('expired', $expStatus['data']['deposit_status'] ?? '', 'Expiração: sinal expirado automaticamente');
    assertSame(null, $expStatus['data']['qr_code_text'], 'Expiração: QR/Copia e Cola ocultados');

    // Outra cliente ocupa o horário 14:00 liberado
    $bHijack = $service->createBookingWithPayment($pdo, [
        'service_ids' => [$serviceId],
        'date' => $testDate,
        'start_time' => '14:00',
        'client_name' => 'Nova Cliente 14h',
        'client_whatsapp' => '14999994001',
        'no_refund_acknowledged' => true,
    ])['data']['booking'];
    $createdBookingIds[] = (int) $bHijack['id'];

    $e2eLate = 'E777000000000000000000000000001';
    $mockCharges[$txExp]['status'] = 'CONCLUIDA';
    $mockCharges[$txExp]['pix'] = [['endToEndId' => $e2eLate, 'txid' => $txExp, 'valor' => $depositStr]];
    $lateRes = $service->processEfiWebhookNotification($pdo, [
        'pix' => [['txid' => $txExp, 'endToEndId' => $e2eLate, 'valor' => $depositStr]],
    ], ['hmac' => EFI_WEBHOOK_HMAC_SECRET]);
    assertSame(0, $lateRes['summary']['confirmed'] ?? -1, 'Notificação atrasada: não confirma sinal expirado cujo horário pertence a outra cliente');

    // Bloqueio HTTP real em endpoints admin proibidos (aprovação manual / estorno de sinal)
    $unauthCtx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\n", 'content' => '{}']]);
    @file_get_contents('http://localhost/antigravity/antigravity.landingpageHelenaLash/api/admin/payments.php', false, $unauthCtx);
    if (isset($http_response_header[0])) {
        assertTrue(str_contains($http_response_header[0], '401'), 'Segurança: api/admin/payments.php rejeita sem sessão (401)');
    }
} finally {
    if (count($createdBookingIds) > 0) {
        $ph = implode(',', array_fill(0, count($createdBookingIds), '?'));
        $pdo->prepare("DELETE FROM notification_logs WHERE booking_id IN ({$ph})")->execute($createdBookingIds);
        $pdo->prepare("DELETE FROM payment_events WHERE booking_id IN ({$ph})")->execute($createdBookingIds);
        $pdo->prepare("DELETE FROM bookings WHERE id IN ({$ph})")->execute($createdBookingIds);
    }
    $pdo->exec('DELETE FROM payment_events WHERE event_type = "webhook_unknown_txid"');
}

echo "\nResumo: {$passed} passou(aram), {$failed} falhou(aram).\n";
exit($failed > 0 ? 1 : 0);
