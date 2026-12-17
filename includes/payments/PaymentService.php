<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../gmail.php';
require_once __DIR__ . '/PaymentValidator.php';
require_once __DIR__ . '/PaymentRepository.php';
require_once __DIR__ . '/PaymentEventLogger.php';
require_once __DIR__ . '/EfiPixService.php';

final class PaymentService
{
    private PaymentRepository $repo;
    private PaymentEventLogger $logger;
    private EfiPixService $efi;

    public function __construct(
        ?PaymentRepository $repo = null,
        ?PaymentEventLogger $logger = null,
        ?EfiPixService $efi = null
    ) {
        $this->repo = $repo ?? new PaymentRepository();
        $this->logger = $logger ?? new PaymentEventLogger();
        $this->efi = $efi ?? new EfiPixService();
    }

    /**
     * Expira reservas em AGUARDANDO_SINAL cujo prazo Pix venceu, liberando os slots atomicamente.
     */
    public function expireStaleOnlineBookings(PDO $pdo): int
    {
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            $stmt = $pdo->query(
                'SELECT id, booking_code
                 FROM bookings
                 WHERE status = "awaiting_payment"
                   AND expires_at IS NOT NULL
                   AND expires_at <= NOW()
                 FOR UPDATE'
            );
            $expiredRows = $stmt->fetchAll();

            if (count($expiredRows) === 0) {
                if ($ownTx) {
                    $pdo->commit();
                }
                return 0;
            }

            $updPayment = $pdo->prepare(
                'UPDATE payments
                 SET status = "expired"
                 WHERE booking_id = :booking_id AND payment_role = "deposit" AND status = "pending"'
            );
            $updBooking = $pdo->prepare(
                'UPDATE bookings
                 SET status = "cancelled",
                     deposit_status = "expired",
                     balance_status = "cancelled",
                     payment_status = "expired",
                     cancelled_at = COALESCE(cancelled_at, NOW()),
                     cancelled_reason = "expired"
                 WHERE id = :id AND status = "awaiting_payment"'
            );
            $delSlots = $pdo->prepare('DELETE FROM booking_slots WHERE booking_id = :booking_id');
            $findDeposit = $pdo->prepare(
                'SELECT id, txid, amount FROM payments WHERE booking_id = :bid AND payment_role = "deposit" ORDER BY id DESC LIMIT 1'
            );

            $count = 0;
            foreach ($expiredRows as $row) {
                $bookingId = (int) $row['id'];
                $findDeposit->execute([':bid' => $bookingId]);
                $latestPay = $findDeposit->fetch();

                $updPayment->execute([':booking_id' => $bookingId]);
                $updBooking->execute([':id' => $bookingId]);
                $delSlots->execute([':booking_id' => $bookingId]);

                $this->logger->log($pdo, [
                    'payment_id' => $latestPay ? (int) $latestPay['id'] : null,
                    'booking_id' => $bookingId,
                    'event_type' => 'deposit_expired',
                    'previous_status' => 'pending',
                    'new_status' => 'expired',
                    'source' => 'system',
                    'txid_ref' => $latestPay['txid'] ?? null,
                    'amount_ref' => $latestPay['amount'] ?? null,
                    'details' => 'Prazo da cobrança Pix do sinal (20%) expirado; agendamento cancelado e horário liberado.',
                ]);

                writeBookingAuditLog(
                    $pdo,
                    $bookingId,
                    'expired_unpaid',
                    'Cobrança Pix do sinal (20%) expirada sem pagamento. Horários liberados na agenda pública.',
                    'sistema'
                );
                $count++;
            }

            if ($ownTx) {
                $pdo->commit();
            }
            return $count;
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cria agendamento exigindo obrigatoriamente sinal antecipado de 20% exclusivamente via Pix Efí.
     *
     * @return array{ok:bool, status:int, error?:string, code?:string, data?:array}
     */
    public function createBookingWithPayment(PDO $pdo, array $input): array
    {
        $date = trim((string) ($input['date'] ?? ''));
        $startTime = trim((string) ($input['start_time'] ?? ''));
        $clientName = trim((string) ($input['client_name'] ?? ''));
        $clientWhatsappRaw = trim((string) ($input['client_whatsapp'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));
        $couponCodeInput = trim((string) ($input['coupon_code'] ?? ''));
        $requestIdempotency = trim((string) ($input['idempotency_key'] ?? ''));
        $serviceIdsRaw = $input['service_ids'] ?? [];

        // Regra inegociável: proibir tentativa de pagar sinal presencial ou por outro método além de Pix
        if (array_key_exists('payment_modality', $input)) {
            $reqModality = strtolower(trim((string) $input['payment_modality']));
            if ($reqModality !== '' && $reqModality !== 'online') {
                return [
                    'ok' => false,
                    'status' => 422,
                    'error' => 'Todo agendamento exige pagamento antecipado do sinal de 20% exclusivamente via Pix.',
                ];
            }
        }

        if (array_key_exists('payment_method', $input)) {
            $reqMethod = strtolower(trim((string) $input['payment_method']));
            if ($reqMethod !== '' && $reqMethod !== 'pix') {
                return [
                    'ok' => false,
                    'status' => 422,
                    'error' => 'O sinal obrigatório de 20% deve ser pago exclusivamente via Pix.',
                ];
            }
        }

        // Checkbox obrigatório declarando ciência de sinal 20% sem estorno em caso de cancelamento
        $noRefundAck = filter_var($input['no_refund_acknowledged'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (!$noRefundAck) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'É obrigatório confirmar a ciência do sinal de 20% via Pix sem estorno em caso de cancelamento.',
            ];
        }

        if (!is_array($serviceIdsRaw) || count($serviceIdsRaw) === 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'Selecione ao menos um serviço para continuar.'];
        }

        $serviceIds = array_values(array_unique(array_filter(array_map('intval', $serviceIdsRaw), static fn (int $id): bool => $id > 0)));
        if (count($serviceIds) === 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'Serviços selecionados inválidos.'];
        }

        if (mb_strlen($clientName) < 3 || mb_strlen($clientName) > 150) {
            return ['ok' => false, 'status' => 422, 'error' => 'Informe seu nome completo (mínimo de 3 caracteres).'];
        }

        $whatsappDigits = normalizeWhatsappDigits($clientWhatsappRaw);
        if (strlen($whatsappDigits) < 10 || strlen($whatsappDigits) > 15) {
            return ['ok' => false, 'status' => 422, 'error' => 'Informe um número de WhatsApp válido com DDD.'];
        }

        if (mb_strlen($notes) > 500) {
            $notes = mb_substr($notes, 0, 500);
        }

        // Busca preços reais exclusivamente no banco (nunca confia no frontend)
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
            return ['ok' => false, 'status' => 422, 'error' => 'Um ou mais serviços selecionados não estão mais disponíveis.'];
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
                return ['ok' => false, 'status' => 422, 'error' => (string) ($couponEval['error'] ?? 'Cupom inválido ou expirado.')];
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

        // Cálculo exclusivo no backend: 20% sinal / 80% saldo restante
        $breakdown = PaymentValidator::calculateDepositBreakdown($totalPrice);
        $depositAmount = $breakdown['deposit_amount'];
        $remainingAmount = $breakdown['remaining_amount'];

        if ($depositAmount < 0.01) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'O valor final com desconto não pode zerar o sinal obrigatório de 20% via Pix.',
            ];
        }

        if (!$this->efi->isConfigured()) {
            return [
                'ok' => false,
                'status' => 503,
                'error' => 'A integração Pix com a Efí Bank está temporariamente indisponível para receber o sinal de 20%. Tente novamente em instantes.',
            ];
        }

        $slotResolution = resolveRequiredBookingSlots($date, $startTime, $totalDuration);
        if (empty($slotResolution['ok'])) {
            return ['ok' => false, 'status' => 422, 'error' => (string) $slotResolution['error']];
        }

        $requiredSlots = $slotResolution['slots'];
        $startSql = $slotResolution['start_sql'];
        $endSql = $slotResolution['end_sql'];

        $pdo->beginTransaction();

        try {
            $this->expireStaleOnlineBookings($pdo);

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
                    return [
                        'ok' => false,
                        'status' => 409,
                        'code' => 'SLOT_CONFLICT',
                        'error' => 'Esta data foi fechada na agenda. Por favor, escolha outro dia.',
                    ];
                }

                if ($block['start_time'] !== null && $block['end_time'] !== null) {
                    $bStart = timeToMinutes((string) $block['start_time']);
                    $bEnd = timeToMinutes((string) $block['end_time']);
                    foreach ($requiredSlots as $slotSql) {
                        $slotMin = timeToMinutes($slotSql);
                        if ($slotMin >= $bStart && $slotMin < $bEnd) {
                            $pdo->rollBack();
                            return [
                                'ok' => false,
                                'status' => 409,
                                'code' => 'SLOT_CONFLICT',
                                'error' => 'Este horário acabou de ficar indisponível. Atualizamos a grade para você escolher outro horário.',
                            ];
                        }
                    }
                }
            }

            $bookingCode = generateBookingCode();
            $publicAccessToken = bin2hex(random_bytes(32));
            $accessTokenHash = hash('sha256', $publicAccessToken);
            $expirationMinutes = EFI_PIX_EXPIRATION_MINUTES;
            $expiresAtSql = date('Y-m-d H:i:s', time() + ($expirationMinutes * 60));
            $nowSql = date('Y-m-d H:i:s');

            $insertBooking = $pdo->prepare(
                'INSERT INTO bookings (
                    booking_code, booking_date, start_time, end_time,
                    total_duration_minutes, subtotal_price, discount_amount, total_price,
                    deposit_percent, deposit_amount, remaining_amount,
                    coupon_id, coupon_code, coupon_campaign_name, coupon_discount_type, coupon_discount_value,
                    client_name, client_whatsapp, notes,
                    payment_modality, deposit_status, balance_status, balance_paid_amount,
                    payment_status, amount_paid, payment_method,
                    status, expires_at, access_token_hash,
                    no_refund_acknowledged, no_refund_acknowledged_at
                 ) VALUES (
                    :booking_code, :booking_date, :start_time, :end_time,
                    :total_duration_minutes, :subtotal_price, :discount_amount, :total_price,
                    :deposit_percent, :deposit_amount, :remaining_amount,
                    :coupon_id, :coupon_code, :coupon_campaign_name, :coupon_discount_type, :coupon_discount_value,
                    :client_name, :client_whatsapp, :notes,
                    "online", "pending", "pending", 0.00,
                    "pending", 0.00, "Sinal Pix (20% Efí)",
                    "awaiting_payment", :expires_at, :access_token_hash,
                    1, :ack_at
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
                ':total_price' => number_format($breakdown['total_price'], 2, '.', ''),
                ':deposit_percent' => number_format($breakdown['deposit_percent'], 2, '.', ''),
                ':deposit_amount' => number_format($depositAmount, 2, '.', ''),
                ':remaining_amount' => number_format($remainingAmount, 2, '.', ''),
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
                ':expires_at' => $expiresAtSql,
                ':access_token_hash' => $accessTokenHash,
                ':ack_at' => $nowSql,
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

            // Cobrança na Efí corresponde EXCLUSIVAMENTE ao sinal de 20%
            $txid = PaymentValidator::generateTxid();
            $chargeRes = $this->efi->createImmediateCharge(
                $txid,
                $depositAmount,
                $expirationMinutes * 60,
                $bookingCode,
                $clientName
            );

            if (empty($chargeRes['ok'])) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'status' => 502,
                    'error' => 'Não foi possível gerar o Pix do sinal (20%) na Efí: ' . ($chargeRes['error'] ?? 'tente novamente em instantes.'),
                ];
            }

            $paymentId = $this->repo->createPayment($pdo, [
                'booking_id' => $bookingId,
                'payment_role' => 'deposit',
                'modality' => 'online',
                'payment_method' => 'pix',
                'provider' => 'efi',
                'txid' => $chargeRes['txid'],
                'loc_id' => $chargeRes['loc_id'] ?? null,
                'amount' => $depositAmount,
                'status' => 'pending',
                'qr_code_text' => $chargeRes['qr_code_text'],
                'qr_code_image' => $chargeRes['qr_code_image'] ?? null,
                'provider_status' => $chargeRes['provider_status'] ?? 'ATIVA',
                'expires_at' => $expiresAtSql,
                'notes' => 'Sinal obrigatório de 20% via Pix Efí (sem estorno em cancelamento).',
            ]);

            $this->logger->log($pdo, [
                'payment_id' => $paymentId,
                'booking_id' => $bookingId,
                'event_type' => 'deposit_charge_created',
                'previous_status' => null,
                'new_status' => 'pending',
                'source' => 'system',
                'txid_ref' => $chargeRes['txid'],
                'amount_ref' => $depositAmount,
                'details' => sprintf(
                    'Cobrança Pix do sinal (20%% = %s de %s) criada na Efí. Expira em %d min. Ciência de não-estorno registrada.',
                    formatPriceBrl($depositAmount),
                    formatPriceBrl($breakdown['total_price']),
                    $expirationMinutes
                ),
            ]);

            writeBookingAuditLog(
                $pdo,
                $bookingId,
                'awaiting_deposit',
                sprintf(
                    'Reserva em AGUARDANDO_SINAL. Sinal 20%% Pix (%s, txid %s). Saldo presencial: %s.',
                    formatPriceBrl($depositAmount),
                    $chargeRes['txid'],
                    formatPriceBrl($remainingAmount)
                ),
                'sistema'
            );

            $pdo->commit();

            $bookingPayload = [
                'id' => $bookingId,
                'booking_code' => $bookingCode,
                'status' => 'awaiting_payment',
                'status_code' => 'AGUARDANDO_SINAL',
                'status_label' => PaymentValidator::getBookingStatusLabel('awaiting_payment'),
                'date' => $date,
                'start_time' => substr($startSql, 0, 5),
                'end_time' => substr($endSql, 0, 5),
                'total_duration_minutes' => $totalDuration,
                'subtotal_price' => $subtotalPrice,
                'discount_amount' => $discountAmount,
                'total_price' => $breakdown['total_price'],
                'deposit_percent' => $breakdown['deposit_percent'],
                'deposit_amount' => $depositAmount,
                'remaining_amount' => $remainingAmount,
                'deposit_status' => 'pending',
                'balance_status' => 'pending',
                'balance_paid_amount' => 0.0,
                'balance_due' => $remainingAmount,
                'total_received' => 0.0,
                'no_refund_acknowledged' => true,
                'coupon_code' => $couponSnapshot['coupon_code'],
                'coupon_campaign_name' => $couponSnapshot['campaign_name'],
                'client_name' => $clientName,
                'client_whatsapp' => $clientWhatsappRaw,
                'payment_modality' => 'online',
                'payment_method' => 'pix',
                'payment_method_label' => 'Pix (Sinal 20% Efí)',
                'payment_status' => 'pending',
                'payment' => [
                    'id' => $paymentId,
                    'role' => 'deposit',
                    'modality' => 'online',
                    'method' => 'pix',
                    'status' => 'pending',
                    'amount' => $depositAmount,
                    'txid' => $chargeRes['txid'],
                    'qr_code_text' => $chargeRes['qr_code_text'],
                    'qr_code_image' => $chargeRes['qr_code_image'] ?? null,
                    'expires_at' => $expiresAtSql,
                    'remaining_seconds' => $expirationMinutes * 60,
                    'payment_token' => $publicAccessToken,
                ],
                'services' => array_map(static fn (array $s): array => [
                    'id' => (int) $s['id'],
                    'name' => (string) $s['name'],
                    'duration_minutes' => (int) $s['duration_minutes'],
                    'price' => (float) $s['price'],
                ], $services),
                'studio_address' => STUDIO_ADDRESS,
                'helena_whatsapp' => HELENA_WHATSAPP,
            ];

            $idemPrefix = 'booking_awaiting_payment:';
            $idemKey = $requestIdempotency !== ''
                ? ($idemPrefix . preg_replace('/[^a-zA-Z0-9_\-:]/', '', $requestIdempotency))
                : ($idemPrefix . $bookingId);
            sendBookingGmailNotification($pdo, 'booking_awaiting_payment', $bookingPayload, $idemKey);

            return [
                'ok' => true,
                'status' => 201,
                'data' => [
                    'message' => 'Horário reservado temporariamente! Realize o pagamento do sinal de 20% via Pix para confirmar seu agendamento.',
                    'booking' => $bookingPayload,
                ],
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                return [
                    'ok' => false,
                    'status' => 409,
                    'code' => 'SLOT_CONFLICT',
                    'error' => 'Este horário acabou de ser reservado por outra cliente. Atualizamos a grade para você escolher outro horário.',
                ];
            }
            throw $e;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Consulta segura e autenticada por token de sessão da cliente para polling do sinal Pix.
     *
     * @return array{ok:bool, status:int, error?:string, data?:array}
     */
    public function getClientPaymentStatus(PDO $pdo, string $bookingCode, string $token): array
    {
        $code = trim($bookingCode);
        $tok = trim($token);

        if ($code === '' || $tok === '') {
            return ['ok' => false, 'status' => 401, 'error' => 'Token de consulta de pagamento obrigatório.'];
        }

        $this->expireStaleOnlineBookings($pdo);

        $booking = $this->repo->findBookingByCode($pdo, $code);
        if (!$booking || empty($booking['access_token_hash'])) {
            return ['ok' => false, 'status' => 404, 'error' => 'Agendamento não encontrado.'];
        }

        if (!hash_equals((string) $booking['access_token_hash'], hash('sha256', $tok))) {
            return ['ok' => false, 'status' => 403, 'error' => 'Acesso não autorizado a este pagamento.'];
        }

        $depositPay = $this->repo->findLatestPaymentByBookingId($pdo, (int) $booking['id'], false, 'deposit');
        $depositStatus = (string) ($depositPay['status'] ?? $booking['deposit_status'] ?? 'pending');
        $expiresAt = $depositPay['expires_at'] ?? $booking['expires_at'];

        $remainingSeconds = 0;
        if ($depositStatus === 'pending' && $expiresAt) {
            $remainingSeconds = max(0, strtotime((string) $expiresAt) - time());
        }

        $isPendingActive = ($depositStatus === 'pending' && $booking['status'] === 'awaiting_payment' && $remainingSeconds > 0);

        $depositAmount = (float) ($booking['deposit_amount'] ?? ($depositPay['amount'] ?? 0));
        $remainingAmount = (float) ($booking['remaining_amount'] ?? 0);
        $balancePaid = (float) ($booking['balance_paid_amount'] ?? 0);

        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'booking_code' => (string) $booking['booking_code'],
                'booking_status' => (string) $booking['status'],
                'booking_status_code' => PaymentValidator::getBookingStatusCode((string) $booking['status']),
                'booking_status_label' => PaymentValidator::getBookingStatusLabel((string) $booking['status']),
                'cancelled_reason' => $booking['cancelled_reason'] ?? null,
                'total_price' => (float) $booking['total_price'],
                'deposit_percent' => (float) ($booking['deposit_percent'] ?? 20.0),
                'deposit_amount' => $depositAmount,
                'remaining_amount' => $remainingAmount,
                'deposit_status' => $depositStatus,
                'deposit_status_label' => PaymentValidator::getDepositStatusLabel($depositStatus),
                'balance_status' => (string) ($booking['balance_status'] ?? 'pending'),
                'balance_status_label' => PaymentValidator::getBalanceStatusLabel((string) ($booking['balance_status'] ?? 'pending')),
                'balance_paid_amount' => $balancePaid,
                'balance_due' => round(max(0.0, $remainingAmount - $balancePaid), 2),
                'total_received' => (float) ($booking['amount_paid'] ?? 0),
                'payment_status' => $depositStatus,
                'amount' => $depositAmount,
                'expires_at' => $expiresAt,
                'remaining_seconds' => $remainingSeconds,
                'paid_at' => $depositPay['paid_at'] ?? $booking['deposit_paid_at'],
                'qr_code_text' => $isPendingActive ? ($depositPay['qr_code_text'] ?? null) : null,
                'qr_code_image' => $isPendingActive ? ($depositPay['qr_code_image'] ?? null) : null,
                'can_retry' => (in_array($depositStatus, ['expired', 'cancelled'], true)
                    && ($booking['cancelled_reason'] ?? null) !== 'admin'),
            ],
        ];
    }

    /**
     * Permite gerar nova cobrança Pix do sinal (20%) após expiração, respeitando disponibilidade atual.
     *
     * @return array{ok:bool, status:int, code?:string, error?:string, data?:array}
     */
    public function retryOnlinePixPayment(PDO $pdo, string $bookingCode, string $token): array
    {
        $code = trim($bookingCode);
        $tok = trim($token);

        if ($code === '' || $tok === '') {
            return ['ok' => false, 'status' => 401, 'error' => 'Credenciais de consulta inválidas.'];
        }

        $this->expireStaleOnlineBookings($pdo);

        $pdo->beginTransaction();

        try {
            $booking = $this->repo->findBookingByCode($pdo, $code, true);
            if (!$booking || empty($booking['access_token_hash'])) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'error' => 'Agendamento não encontrado.'];
            }

            if (!hash_equals((string) $booking['access_token_hash'], hash('sha256', $tok))) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 403, 'error' => 'Não autorizado a renovar este pagamento.'];
            }

            if ($booking['deposit_status'] === 'paid' || $booking['deposit_status'] === 'refunded' || $booking['status'] === 'completed') {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => 'O sinal deste agendamento já foi liquidado e não pode receber nova cobrança.'];
            }

            if ($booking['status'] === 'cancelled' && ($booking['cancelled_reason'] ?? null) === 'admin') {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => 'Este agendamento foi cancelado pela administração. Realize um novo agendamento.'];
            }

            $bookingId = (int) $booking['id'];
            $latestDeposit = $this->repo->findLatestPaymentByBookingId($pdo, $bookingId, true, 'deposit');

            if ($booking['status'] === 'awaiting_payment' && $latestDeposit && $latestDeposit['status'] === 'pending' && $booking['expires_at'] && strtotime((string) $booking['expires_at']) > time()) {
                $remaining = max(0, strtotime((string) $booking['expires_at']) - time());
                $pdo->commit();
                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => [
                        'message' => 'Cobrança Pix do sinal (20%) reutilizada.',
                        'payment' => [
                            'txid' => $latestDeposit['txid'],
                            'status' => 'pending',
                            'amount' => (float) $latestDeposit['amount'],
                            'expires_at' => $booking['expires_at'],
                            'remaining_seconds' => $remaining,
                            'qr_code_text' => $latestDeposit['qr_code_text'],
                            'qr_code_image' => $latestDeposit['qr_code_image'],
                        ],
                    ],
                ];
            }

            if (!$this->efi->isConfigured()) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 503, 'error' => 'Integração Efí Bank não configurada.'];
            }

            $bDate = (string) $booking['booking_date'];
            $bStart = substr((string) $booking['start_time'], 0, 5);
            $bDuration = (int) $booking['total_duration_minutes'];

            $slotResolution = resolveRequiredBookingSlots($bDate, $bStart, $bDuration);
            if (empty($slotResolution['ok'])) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'status' => 409,
                    'code' => 'SLOT_CONFLICT',
                    'error' => $slotResolution['error'] ?? 'Este horário não está mais disponível para pagamento.',
                ];
            }

            $requiredSlots = $slotResolution['slots'];
            $blockStmt = $pdo->prepare('SELECT is_full_day, start_time, end_time FROM manual_blocks WHERE block_date = :d FOR UPDATE');
            $blockStmt->execute([':d' => $bDate]);
            foreach ($blockStmt->fetchAll() as $block) {
                if ((int) $block['is_full_day'] === 1) {
                    $pdo->rollBack();
                    return ['ok' => false, 'status' => 409, 'code' => 'SLOT_CONFLICT', 'error' => 'Esta data foi bloqueada na agenda. Escolha outro dia.'];
                }
                if ($block['start_time'] !== null && $block['end_time'] !== null) {
                    $blStart = timeToMinutes((string) $block['start_time']);
                    $blEnd = timeToMinutes((string) $block['end_time']);
                    foreach ($requiredSlots as $slotSql) {
                        $sm = timeToMinutes($slotSql);
                        if ($sm >= $blStart && $sm < $blEnd) {
                            $pdo->rollBack();
                            return ['ok' => false, 'status' => 409, 'code' => 'SLOT_CONFLICT', 'error' => 'Este horário foi bloqueado na agenda. Escolha outro horário.'];
                        }
                    }
                }
            }

            $pdo->prepare('DELETE FROM booking_slots WHERE booking_id = :bid')->execute([':bid' => $bookingId]);
            $insertSlot = $pdo->prepare('INSERT INTO booking_slots (booking_id, slot_date, slot_time) VALUES (:bid, :sdate, :stime)');
            foreach ($requiredSlots as $slotSql) {
                $insertSlot->execute([
                    ':bid' => $bookingId,
                    ':sdate' => $bDate,
                    ':stime' => $slotSql,
                ]);
            }

            $expirationMinutes = EFI_PIX_EXPIRATION_MINUTES;
            $newExpiresAt = date('Y-m-d H:i:s', time() + ($expirationMinutes * 60));
            $txid = PaymentValidator::generateTxid();
            $depositAmount = (float) $booking['deposit_amount'];

            $chargeRes = $this->efi->createImmediateCharge(
                $txid,
                $depositAmount,
                $expirationMinutes * 60,
                (string) $booking['booking_code'],
                (string) $booking['client_name']
            );

            if (empty($chargeRes['ok'])) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 502, 'error' => 'Falha ao gerar nova cobrança Pix do sinal: ' . ($chargeRes['error'] ?? '')];
            }

            $pdo->prepare('UPDATE payments SET status = "expired" WHERE booking_id = :bid AND payment_role = "deposit" AND status = "pending"')
                ->execute([':bid' => $bookingId]);

            $paymentId = $this->repo->createPayment($pdo, [
                'booking_id' => $bookingId,
                'payment_role' => 'deposit',
                'modality' => 'online',
                'payment_method' => 'pix',
                'provider' => 'efi',
                'txid' => $chargeRes['txid'],
                'loc_id' => $chargeRes['loc_id'] ?? null,
                'amount' => $depositAmount,
                'status' => 'pending',
                'qr_code_text' => $chargeRes['qr_code_text'],
                'qr_code_image' => $chargeRes['qr_code_image'] ?? null,
                'provider_status' => $chargeRes['provider_status'] ?? 'ATIVA',
                'expires_at' => $newExpiresAt,
                'notes' => 'Nova tentativa de cobrança Pix do sinal (20%) após expiração.',
            ]);

            $pdo->prepare(
                'UPDATE bookings
                 SET status = "awaiting_payment",
                     deposit_status = "pending",
                     balance_status = "pending",
                     payment_status = "pending",
                     cancelled_at = NULL,
                     cancelled_reason = NULL,
                     expires_at = :expires_at
                 WHERE id = :id'
            )->execute([
                ':expires_at' => $newExpiresAt,
                ':id' => $bookingId,
            ]);

            $this->logger->log($pdo, [
                'payment_id' => $paymentId,
                'booking_id' => $bookingId,
                'event_type' => 'deposit_charge_retried',
                'previous_status' => 'expired',
                'new_status' => 'pending',
                'source' => 'system',
                'txid_ref' => $chargeRes['txid'],
                'amount_ref' => $depositAmount,
                'details' => 'Nova cobrança Pix do sinal (20%) emitida após expiração anterior.',
            ]);

            writeBookingAuditLog($pdo, $bookingId, 'pix_retried', "Nova cobrança Pix do sinal gerada ({$chargeRes['txid']}).", 'sistema');
            $pdo->commit();

            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'message' => 'Novo QR Code Pix do sinal (20%) gerado! Conclua o pagamento dentro do prazo.',
                    'payment' => [
                        'txid' => $chargeRes['txid'],
                        'status' => 'pending',
                        'amount' => $depositAmount,
                        'expires_at' => $newExpiresAt,
                        'remaining_seconds' => $expirationMinutes * 60,
                        'qr_code_text' => $chargeRes['qr_code_text'],
                        'qr_code_image' => $chargeRes['qr_code_image'] ?? null,
                    ],
                ],
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                return [
                    'ok' => false,
                    'status' => 409,
                    'code' => 'SLOT_CONFLICT',
                    'error' => 'Este horário acabou de ser ocupado por outra cliente após a expiração anterior. Escolha um novo horário.',
                ];
            }
            throw $e;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Valida autenticidade da requisição HTTP recebida no endpoint de webhook Efí.
     *
     * @return array{ok:bool, status:int, error?:string}
     */
    public function validateWebhookSecurity(array $context): array
    {
        if (EFI_WEBHOOK_ALLOWED_IPS !== '') {
            $allowed = array_filter(array_map('trim', explode(',', EFI_WEBHOOK_ALLOWED_IPS)));
            $remoteIp = trim((string) ($context['remote_addr'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
            if (count($allowed) > 0 && !in_array($remoteIp, $allowed, true)) {
                return ['ok' => false, 'status' => 403, 'error' => 'Origem de webhook não autorizada.'];
            }
        }

        if (!EFI_WEBHOOK_SKIP_MTLS) {
            $sslVerify = (string) ($context['ssl_client_verify'] ?? ($_SERVER['SSL_CLIENT_VERIFY'] ?? ''));
            if ($sslVerify !== 'SUCCESS') {
                return ['ok' => false, 'status' => 401, 'error' => 'Certificado de cliente mTLS inválido ou ausente.'];
            }
        }

        if (EFI_WEBHOOK_SKIP_MTLS || EFI_WEBHOOK_HMAC_SECRET !== '') {
            if (EFI_WEBHOOK_HMAC_SECRET === '') {
                return ['ok' => false, 'status' => 503, 'error' => 'Segredo HMAC do webhook não configurado.'];
            }
            $receivedHmac = (string) ($context['hmac'] ?? ($_GET['hmac'] ?? ''));
            if ($receivedHmac === '' || !hash_equals(EFI_WEBHOOK_HMAC_SECRET, $receivedHmac)) {
                return ['ok' => false, 'status' => 401, 'error' => 'Assinatura HMAC do webhook inválida.'];
            }
        }

        return ['ok' => true, 'status' => 200];
    }

    /**
     * Autoridade única de confirmação do sinal de 20%: webhook Efí com consulta ativa obrigatória.
     *
     * @return array{ok:bool, status:int, summary?:array, error?:string}
     */
    public function processEfiWebhookNotification(PDO $pdo, array $payload, array $context = []): array
    {
        $sec = $this->validateWebhookSecurity($context);
        if (empty($sec['ok'])) {
            return $sec;
        }

        if (($payload['evento'] ?? null) === 'teste_webhook' && empty($payload['pix'])) {
            return ['ok' => true, 'status' => 200, 'summary' => ['handshake' => true]];
        }

        if (!isset($payload['pix']) || !is_array($payload['pix'])) {
            return ['ok' => false, 'status' => 400, 'error' => 'Payload de webhook inválido (campo pix ausente).'];
        }

        $summary = [
            'processed' => 0,
            'confirmed' => 0,
            'duplicates' => 0,
            'ignored_unknown' => 0,
            'rejected' => 0,
        ];

        $gmailQueue = [];

        foreach ($payload['pix'] as $item) {
            if (!is_array($item)) {
                $summary['rejected']++;
                continue;
            }

            $txid = trim((string) ($item['txid'] ?? ''));
            $e2eId = trim((string) ($item['endToEndId'] ?? ''));
            $notifValueRaw = $item['valor'] ?? null;

            if ($txid === '' || $e2eId === '' || !is_numeric($notifValueRaw)) {
                $summary['rejected']++;
                continue;
            }

            $notifAmount = round((float) $notifValueRaw, 2);
            $externalEventId = "efi:{$e2eId}:{$txid}";

            $paymentPre = $this->repo->findPaymentByTxid($pdo, $txid);
            if (!$paymentPre || ($paymentPre['payment_role'] ?? 'deposit') !== 'deposit') {
                $this->logger->log($pdo, [
                    'payment_id' => null,
                    'booking_id' => null,
                    'event_type' => 'webhook_unknown_txid',
                    'source' => 'webhook',
                    'txid_ref' => $txid,
                    'e2eid_ref' => $e2eId,
                    'amount_ref' => $notifAmount,
                    'details' => 'Notificação recebida para txid de sinal não encontrado no sistema.',
                ]);
                $summary['ignored_unknown']++;
                continue;
            }

            if ($paymentPre['status'] === 'paid' && $this->logger->hasExternalEvent($pdo, $externalEventId)) {
                $summary['duplicates']++;
                continue;
            }

            // Consulta ativa obrigatória na Efí (GET /v2/cob/{txid})
            $cobRes = $this->efi->getCharge($txid);
            if (empty($cobRes['ok']) || empty($cobRes['data'])) {
                $this->logger->log($pdo, [
                    'payment_id' => (int) $paymentPre['id'],
                    'booking_id' => (int) $paymentPre['booking_id'],
                    'event_type' => 'webhook_provider_check_failed',
                    'source' => 'webhook',
                    'txid_ref' => $txid,
                    'e2eid_ref' => $e2eId,
                    'amount_ref' => $notifAmount,
                    'details' => 'Falha ao consultar cobrança do sinal na API Efí: ' . ($cobRes['error'] ?? 'erro desconhecido'),
                ]);
                return ['ok' => false, 'status' => 502, 'error' => 'Erro ao consultar cobrança na provedora.'];
            }

            $cob = $cobRes['data'];
            $cobStatus = (string) ($cob['status'] ?? '');
            $cobOriginalAmount = isset($cob['valor']['original']) ? round((float) $cob['valor']['original'], 2) : 0.0;

            if ($cobStatus !== 'CONCLUIDA') {
                $this->logger->log($pdo, [
                    'payment_id' => (int) $paymentPre['id'],
                    'booking_id' => (int) $paymentPre['booking_id'],
                    'event_type' => 'webhook_not_concluded',
                    'source' => 'webhook',
                    'txid_ref' => $txid,
                    'e2eid_ref' => $e2eId,
                    'amount_ref' => $notifAmount,
                    'details' => "Status na Efí ainda não concluído ({$cobStatus}).",
                ]);
                $summary['rejected']++;
                continue;
            }

            $matchedPix = null;
            $paidTotalFromProvider = 0.0;
            if (!empty($cob['pix']) && is_array($cob['pix'])) {
                foreach ($cob['pix'] as $pItem) {
                    if (!is_array($pItem)) {
                        continue;
                    }
                    $paidTotalFromProvider += (float) ($pItem['valor'] ?? 0);
                    if (($pItem['endToEndId'] ?? '') === $e2eId) {
                        $matchedPix = $pItem;
                    }
                }
            }
            $paidTotalFromProvider = round($paidTotalFromProvider, 2);
            $expectedDeposit = round((float) $paymentPre['amount'], 2);

            if (
                $matchedPix === null
                || !PaymentValidator::amountsMatch($expectedDeposit, $cobOriginalAmount)
                || !PaymentValidator::amountsMatch($expectedDeposit, $paidTotalFromProvider)
                || !PaymentValidator::amountsMatch($expectedDeposit, $notifAmount)
            ) {
                $this->logger->log($pdo, [
                    'payment_id' => (int) $paymentPre['id'],
                    'booking_id' => (int) $paymentPre['booking_id'],
                    'event_type' => 'webhook_amount_or_e2e_mismatch',
                    'source' => 'webhook',
                    'txid_ref' => $txid,
                    'e2eid_ref' => $e2eId,
                    'amount_ref' => $notifAmount,
                    'details' => sprintf(
                        'Divergência detectada no sinal (20%%): esperado R$ %.2f, notificação R$ %.2f, Efí original R$ %.2f, Efí pago R$ %.2f, e2eId match=%s.',
                        $expectedDeposit,
                        $notifAmount,
                        $cobOriginalAmount,
                        $paidTotalFromProvider,
                        $matchedPix !== null ? 'sim' : 'nao'
                    ),
                ]);
                $summary['rejected']++;
                continue;
            }

            $pdo->beginTransaction();
            try {
                if ($this->logger->hasExternalEvent($pdo, $externalEventId)) {
                    $pdo->rollBack();
                    $summary['duplicates']++;
                    continue;
                }

                $payment = $this->repo->findPaymentByTxid($pdo, $txid, true);
                if (!$payment) {
                    $pdo->rollBack();
                    $summary['ignored_unknown']++;
                    continue;
                }

                $bookingId = (int) $payment['booking_id'];
                $booking = $this->repo->findBookingById($pdo, $bookingId, true);
                if (!$booking) {
                    $pdo->rollBack();
                    $summary['rejected']++;
                    continue;
                }

                // Confirma também que o valor esperado bate com os 20% do agendamento
                $bookingDeposit = round((float) $booking['deposit_amount'], 2);
                if (!PaymentValidator::amountsMatch($bookingDeposit, $paidTotalFromProvider)) {
                    $pdo->rollBack();
                    $summary['rejected']++;
                    continue;
                }

                if ($payment['status'] === 'paid' || $booking['deposit_status'] === 'paid') {
                    $pdo->rollBack();
                    $summary['duplicates']++;
                    continue;
                }

                if ($payment['status'] === 'refunded') {
                    $this->logger->log($pdo, [
                        'payment_id' => (int) $payment['id'],
                        'booking_id' => $bookingId,
                        'event_type' => 'webhook_ignored_refunded',
                        'previous_status' => 'refunded',
                        'new_status' => 'refunded',
                        'source' => 'webhook',
                        'external_event_id' => $externalEventId,
                        'txid_ref' => $txid,
                        'e2eid_ref' => $e2eId,
                        'amount_ref' => $paidTotalFromProvider,
                        'details' => 'Sinal já estornado; notificação ignorada sem reverter status.',
                    ]);
                    $pdo->commit();
                    $summary['duplicates']++;
                    continue;
                }

                $isExpiredByTime = $payment['expires_at'] !== null && strtotime((string) $payment['expires_at']) <= time();
                $slotStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_slots WHERE booking_id = :bid');
                $slotStmt->execute([':bid' => $bookingId]);
                $heldSlotsCount = (int) $slotStmt->fetchColumn();

                if (
                    $payment['status'] !== 'pending'
                    || $booking['status'] !== 'awaiting_payment'
                    || $isExpiredByTime
                    || $heldSlotsCount === 0
                ) {
                    if ($payment['status'] === 'pending' && $isExpiredByTime) {
                        $pdo->prepare('UPDATE payments SET status = "expired" WHERE id = :pid')->execute([':pid' => (int) $payment['id']]);
                        if ($booking['status'] === 'awaiting_payment') {
                            $pdo->prepare(
                                'UPDATE bookings
                                 SET status = "cancelled", deposit_status = "expired", balance_status = "cancelled",
                                     payment_status = "expired", cancelled_at = COALESCE(cancelled_at, NOW()), cancelled_reason = "expired"
                                 WHERE id = :bid'
                            )->execute([':bid' => $bookingId]);
                            $pdo->prepare('DELETE FROM booking_slots WHERE booking_id = :bid')->execute([':bid' => $bookingId]);
                        }
                    }

                    $this->logger->log($pdo, [
                        'payment_id' => (int) $payment['id'],
                        'booking_id' => $bookingId,
                        'event_type' => 'webhook_late_or_cancelled_conflict',
                        'previous_status' => (string) $payment['status'],
                        'new_status' => $isExpiredByTime ? 'expired' : (string) $payment['status'],
                        'source' => 'webhook',
                        'external_event_id' => $externalEventId,
                        'txid_ref' => $txid,
                        'e2eid_ref' => $e2eId,
                        'amount_ref' => $paidTotalFromProvider,
                        'details' => 'Recebida notificação de sinal Pix para reserva já expirada, cancelada ou cujo horário não está mais travado. Agendamento NÃO foi confirmado automaticamente.',
                    ]);

                    writeBookingAuditLog(
                        $pdo,
                        $bookingId,
                        'deposit_late_conflict',
                        "Notificação Pix atrasada/em cobrança expirada ou cancelada (e2eId {$e2eId}). Agendamento mantido sem confirmação automática.",
                        'webhook'
                    );

                    $pdo->commit();
                    $summary['rejected']++;
                    continue;
                }

                // Confirmação legítima do sinal (20%): agendamento vai para CONFIRMADO e saldo fica PENDENTE (80%)
                $nowSql = date('Y-m-d H:i:s');
                $balanceAlreadyPaid = round((float) ($booking['balance_paid_amount'] ?? 0), 2);
                $remainingAmount = round((float) $booking['remaining_amount'], 2);
                $newTotalReceived = round($paidTotalFromProvider + $balanceAlreadyPaid, 2);
                $balanceStatus = PaymentValidator::amountsMatch($balanceAlreadyPaid, $remainingAmount)
                    ? 'paid'
                    : ($balanceAlreadyPaid > 0 ? 'partial' : 'pending');
                $overallPaymentStatus = $balanceStatus === 'paid' ? 'paid' : 'partial';

                $pdo->prepare(
                    'UPDATE payments
                     SET status = "paid",
                         end_to_end_id = :e2e,
                         amount_paid = :amt,
                         provider_status = "CONCLUIDA",
                         paid_at = :paid_at,
                         confirmation_source = "webhook",
                         notes = "Sinal de 20% confirmado automaticamente via webhook Efí."
                     WHERE id = :pid'
                )->execute([
                    ':e2e' => $e2eId,
                    ':amt' => number_format($paidTotalFromProvider, 2, '.', ''),
                    ':paid_at' => $nowSql,
                    ':pid' => (int) $payment['id'],
                ]);

                $pdo->prepare(
                    'UPDATE bookings
                     SET status = "confirmed",
                         deposit_status = "paid",
                         deposit_paid_at = :dep_paid_at,
                         balance_status = :bal_status,
                         payment_status = :pstatus,
                         amount_paid = :amt,
                         payment_method = "Pix (Sinal 20% Efí)",
                         payment_notes = :pnotes,
                         paid_at = :paid_at,
                         confirmed_at = COALESCE(confirmed_at, :confirmed_at),
                         expires_at = NULL
                     WHERE id = :bid'
                )->execute([
                    ':dep_paid_at' => $nowSql,
                    ':bal_status' => $balanceStatus,
                    ':pstatus' => $overallPaymentStatus,
                    ':amt' => number_format($newTotalReceived, 2, '.', ''),
                    ':pnotes' => mb_substr("Sinal 20% confirmado via webhook Efí ({$e2eId})", 0, 255),
                    ':paid_at' => $nowSql,
                    ':confirmed_at' => $nowSql,
                    ':bid' => $bookingId,
                ]);

                $this->logger->log($pdo, [
                    'payment_id' => (int) $payment['id'],
                    'booking_id' => $bookingId,
                    'event_type' => 'deposit_confirmed',
                    'previous_status' => 'pending',
                    'new_status' => 'paid',
                    'source' => 'webhook',
                    'external_event_id' => $externalEventId,
                    'txid_ref' => $txid,
                    'e2eid_ref' => $e2eId,
                    'amount_ref' => $paidTotalFromProvider,
                    'details' => sprintf(
                        'Sinal de 20%% (%s) validado na Efí e confirmado. Agendamento CONFIRMADO; saldo restante de %s mantido PENDENTE.',
                        formatPriceBrl($paidTotalFromProvider),
                        formatPriceBrl($remainingAmount)
                    ),
                ]);

                writeBookingAuditLog(
                    $pdo,
                    $bookingId,
                    'deposit_confirmed',
                    sprintf(
                        'Sinal de 20%% (%s) confirmado via webhook Efí (%s). Agendamento confirmado; saldo restante: %s.',
                        formatPriceBrl($paidTotalFromProvider),
                        $e2eId,
                        formatPriceBrl($remainingAmount)
                    ),
                    'webhook'
                );

                $pdo->commit();
                $summary['confirmed']++;
                $summary['processed']++;
                $gmailQueue[] = $bookingId;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getCode() === '23000') {
                    $summary['duplicates']++;
                    continue;
                }
                throw $e;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        }

        foreach ($gmailQueue as $confirmedBookingId) {
            $b = $this->repo->findBookingById($pdo, $confirmedBookingId);
            if (!$b) {
                continue;
            }
            $srvStmt = $pdo->prepare('SELECT service_name AS name FROM booking_services WHERE booking_id = :id ORDER BY id ASC');
            $srvStmt->execute([':id' => $confirmedBookingId]);
            $services = $srvStmt->fetchAll();

            sendBookingGmailNotification($pdo, 'booking_pix_paid', [
                'id' => $confirmedBookingId,
                'booking_code' => (string) $b['booking_code'],
                'date' => (string) $b['booking_date'],
                'start_time' => substr((string) $b['start_time'], 0, 5),
                'end_time' => substr((string) $b['end_time'], 0, 5),
                'total_price' => (float) $b['total_price'],
                'deposit_amount' => (float) $b['deposit_amount'],
                'remaining_amount' => (float) $b['remaining_amount'],
                'discount_amount' => (float) ($b['discount_amount'] ?? 0),
                'coupon_code' => $b['coupon_code'],
                'client_name' => (string) $b['client_name'],
                'services' => $services,
            ], 'booking_pix_paid:' . $confirmedBookingId);
        }

        return ['ok' => true, 'status' => 200, 'summary' => $summary];
    }

    /**
     * Consulta ativa na API Efí pelo painel /admin para sincronizar cobrança do sinal (NÃO permite aprovar manualmente sem pagamento na Efí).
     */
    public function reconcileOnlinePaymentWithEfi(PDO $pdo, array $admin, int $bookingId): array
    {
        if (!$this->efi->isConfigured()) {
            return ['ok' => false, 'status' => 503, 'error' => 'Credenciais Efí não configuradas no .env.'];
        }

        $booking = $this->repo->findBookingById($pdo, $bookingId);
        if (!$booking) {
            return ['ok' => false, 'status' => 404, 'error' => 'Agendamento não encontrado.'];
        }

        $payment = $this->repo->findLatestPaymentByBookingId($pdo, $bookingId, false, 'deposit');
        if (!$payment || empty($payment['txid'])) {
            return ['ok' => false, 'status' => 422, 'error' => 'Nenhuma cobrança Pix do sinal encontrada para este agendamento.'];
        }

        if ($payment['status'] === 'paid') {
            return ['ok' => true, 'status' => 200, 'data' => ['message' => 'O sinal de 20% já está confirmado como pago.']];
        }

        $cobRes = $this->efi->getCharge((string) $payment['txid']);
        if (empty($cobRes['ok']) || empty($cobRes['data'])) {
            return ['ok' => false, 'status' => 502, 'error' => 'Falha ao consultar cobrança na Efí: ' . ($cobRes['error'] ?? '')];
        }

        $cob = $cobRes['data'];
        $cobStatus = (string) ($cob['status'] ?? '');

        if ($cobStatus !== 'CONCLUIDA' || empty($cob['pix'][0]['endToEndId'])) {
            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'message' => "Status atual na Efí: {$cobStatus}. Sinal de 20% ainda não liquidado.",
                    'provider_status' => $cobStatus,
                ],
            ];
        }

        $e2eId = (string) $cob['pix'][0]['endToEndId'];
        $paidAmount = round(array_reduce($cob['pix'], static fn (float $acc, array $p): float => $acc + (float) ($p['valor'] ?? 0), 0.0), 2);
        $expectedDeposit = round((float) $booking['deposit_amount'], 2);

        if (!PaymentValidator::amountsMatch($expectedDeposit, $paidAmount)) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => sprintf('Valor retornado pela Efí (R$ %.2f) diverge do sinal obrigatório (R$ %.2f).', $paidAmount, $expectedDeposit),
            ];
        }

        $pdo->beginTransaction();
        try {
            $payLock = $this->repo->findPaymentByTxid($pdo, (string) $payment['txid'], true);
            $bookLock = $this->repo->findBookingById($pdo, $bookingId, true);

            if (!$payLock || !$bookLock) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'error' => 'Registro não encontrado.'];
            }

            if ($payLock['status'] === 'paid') {
                $pdo->commit();
                return ['ok' => true, 'status' => 200, 'data' => ['message' => 'Sinal já confirmado anteriormente.']];
            }

            $slotStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_slots WHERE booking_id = :bid');
            $slotStmt->execute([':bid' => $bookingId]);
            $heldSlots = (int) $slotStmt->fetchColumn();

            if ($bookLock['status'] === 'cancelled' || $payLock['status'] === 'expired' || $heldSlots === 0) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 409, 'error' => 'A reserva já expirou ou foi cancelada e não detém mais o horário exclusivo.'];
            }

            $nowSql = date('Y-m-d H:i:s');
            $pdo->prepare(
                'UPDATE payments
                 SET status = "paid",
                     end_to_end_id = :e2e,
                     amount_paid = :amt,
                     provider_status = "CONCLUIDA",
                     paid_at = :paid_at,
                     confirmed_by_admin_id = :aid,
                     confirmed_by_username = :auser,
                     confirmation_source = "admin_reconcile",
                     notes = "Sinal de 20% conciliado diretamente com a API Efí."
                 WHERE id = :pid'
            )->execute([
                ':e2e' => $e2eId,
                ':amt' => number_format($paidAmount, 2, '.', ''),
                ':paid_at' => $nowSql,
                ':aid' => (int) $admin['id'],
                ':auser' => (string) $admin['username'],
                ':pid' => (int) $payLock['id'],
            ]);

            $pdo->prepare(
                'UPDATE bookings
                 SET status = "confirmed",
                     deposit_status = "paid",
                     deposit_paid_at = :dep_paid,
                     balance_status = "pending",
                     payment_status = "partial",
                     amount_paid = :amt,
                     payment_method = "Pix (Sinal 20% Efí)",
                     paid_at = :paid_at,
                     confirmed_at = COALESCE(confirmed_at, :confirmed_at),
                     expires_at = NULL
                 WHERE id = :bid'
            )->execute([
                ':dep_paid' => $nowSql,
                ':amt' => number_format($paidAmount, 2, '.', ''),
                ':paid_at' => $nowSql,
                ':confirmed_at' => $nowSql,
                ':bid' => $bookingId,
            ]);

            $this->logger->log($pdo, [
                'payment_id' => (int) $payLock['id'],
                'booking_id' => $bookingId,
                'event_type' => 'deposit_confirmed_reconcile',
                'previous_status' => (string) $payLock['status'],
                'new_status' => 'paid',
                'source' => 'admin',
                'actor_username' => (string) $admin['username'],
                'external_event_id' => "efi:{$e2eId}:{$payLock['txid']}",
                'txid_ref' => (string) $payLock['txid'],
                'e2eid_ref' => $e2eId,
                'amount_ref' => $paidAmount,
                'details' => 'Sinal de 20% validado na API Efí via consulta sob demanda.',
            ]);

            writeBookingAuditLog($pdo, $bookingId, 'deposit_reconciled', "Sinal 20% conciliado na Efí ({$e2eId}).", (string) $admin['username']);
            $pdo->commit();

            return ['ok' => true, 'status' => 200, 'data' => ['message' => 'Sinal de 20% confirmado pela Efí e agendamento efetivado!']];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Registra pagamento presencial (integral ou parcial) do SALDO RESTANTE (80%) durante o atendimento.
     * Nunca altera o registro do sinal de 20% e exige sinal PAGO.
     *
     * @return array{ok:bool, status:int, error?:string, data?:array}
     */
    public function registerBalancePayment(PDO $pdo, array $admin, int $bookingId, array $input): array
    {
        $methodCheck = PaymentValidator::validateBalanceMethod($input['payment_method'] ?? '');
        if (empty($methodCheck['ok'])) {
            return ['ok' => false, 'status' => 422, 'error' => (string) $methodCheck['error']];
        }
        $methodCode = (string) $methodCheck['method'];

        $amountRaw = $input['amount'] ?? null;
        if ($amountRaw === null || $amountRaw === '' || !is_numeric($amountRaw) || (float) $amountRaw <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'Informe um valor recebido válido (maior que R$ 0,00) para o saldo restante.'];
        }
        $amount = round((float) $amountRaw, 2);

        $transactionRef = trim((string) ($input['transaction_ref'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));
        $markCompleted = !empty($input['mark_completed']);

        $pdo->beginTransaction();

        try {
            $booking = $this->repo->findBookingById($pdo, $bookingId, true);
            if (!$booking) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'error' => 'Agendamento não encontrado.'];
            }

            if ($booking['status'] === 'cancelled') {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => 'Não é possível registrar pagamento do saldo para um agendamento cancelado.'];
            }

            if (($booking['deposit_status'] ?? 'pending') !== 'paid' || $booking['status'] === 'awaiting_payment') {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'status' => 403,
                    'error' => 'Não é possível registrar pagamento do saldo antes da confirmação legítima do sinal obrigatório de 20% via Pix.',
                ];
            }

            $remainingTotal = round((float) $booking['remaining_amount'], 2);
            $prevBalancePaid = round((float) ($booking['balance_paid_amount'] ?? 0), 2);
            $balanceDue = round($remainingTotal - $prevBalancePaid, 2);

            if ($balanceDue <= 0.00) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => 'O saldo restante deste agendamento já está integralmente quitado.'];
            }

            if ($amount > $balanceDue && !PaymentValidator::amountsMatch($amount, $balanceDue)) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'status' => 422,
                    'error' => sprintf(
                        'O valor informado (%s) ultrapassa o saldo devido de %s.',
                        formatPriceBrl($amount),
                        formatPriceBrl($balanceDue)
                    ),
                ];
            }

            if (PaymentValidator::amountsMatch($amount, $balanceDue)) {
                $amount = $balanceDue;
            }

            $nowSql = date('Y-m-d H:i:s');
            $methodLabel = PaymentValidator::getMethodLabel($methodCode, 'balance');
            $prevBalanceStatus = (string) ($booking['balance_status'] ?? 'pending');

            $paymentId = $this->repo->createPayment($pdo, [
                'booking_id' => $bookingId,
                'payment_role' => 'balance',
                'modality' => 'in_person',
                'payment_method' => $methodCode,
                'provider' => 'manual',
                'transaction_ref' => $transactionRef !== '' ? $transactionRef : null,
                'amount' => $amount,
                'amount_paid' => $amount,
                'status' => 'paid',
                'paid_at' => $nowSql,
                'confirmed_by_admin_id' => (int) $admin['id'],
                'confirmed_by_username' => (string) $admin['username'],
                'confirmation_source' => 'manual_admin',
                'notes' => $notes !== '' ? mb_substr($notes, 0, 255) : "Recebimento presencial do saldo ({$methodLabel}).",
            ]);

            $newBalancePaid = round($prevBalancePaid + $amount, 2);
            $newBalanceDue = round(max(0.0, $remainingTotal - $newBalancePaid), 2);
            $isFullyPaid = PaymentValidator::amountsMatch($newBalancePaid, $remainingTotal);
            $newBalanceStatus = $isFullyPaid ? 'paid' : 'partial';

            $depositPaidAmount = round((float) $booking['deposit_amount'], 2);
            $newTotalReceived = round($depositPaidAmount + $newBalancePaid, 2);
            $newOverallPaymentStatus = $isFullyPaid ? 'paid' : 'partial';

            $nextBookingStatus = ($markCompleted && $isFullyPaid) ? 'completed' : ($markCompleted ? 'completed' : (string) $booking['status']);

            $pdo->prepare(
                'UPDATE bookings
                 SET status = :bstatus,
                     completed_at = CASE WHEN :is_complete = 1 THEN COALESCE(completed_at, :comp_at) ELSE completed_at END,
                     balance_paid_amount = :bal_paid,
                     balance_status = :bal_status,
                     balance_paid_at = CASE WHEN :is_full = 1 THEN COALESCE(balance_paid_at, :bal_paid_at) ELSE balance_paid_at END,
                     amount_paid = :total_rec,
                     payment_status = :pstatus,
                     payment_method = :pm_summary,
                     payment_notes = :pnotes
                 WHERE id = :bid'
            )->execute([
                ':bstatus' => $nextBookingStatus,
                ':is_complete' => $markCompleted ? 1 : 0,
                ':comp_at' => $nowSql,
                ':bal_paid' => number_format($newBalancePaid, 2, '.', ''),
                ':bal_status' => $newBalanceStatus,
                ':is_full' => $isFullyPaid ? 1 : 0,
                ':bal_paid_at' => $nowSql,
                ':total_rec' => number_format($newTotalReceived, 2, '.', ''),
                ':pstatus' => $newOverallPaymentStatus,
                ':pm_summary' => mb_substr("Sinal Pix + {$methodLabel}", 0, 60),
                ':pnotes' => $notes !== '' ? mb_substr($notes, 0, 255) : null,
                ':bid' => $bookingId,
            ]);

            $detail = sprintf(
                'Saldo recebido via %s no valor de %s por %s. Total pago no saldo: %s | Saldo restante: %s.',
                $methodLabel,
                formatPriceBrl($amount),
                $admin['username'],
                formatPriceBrl($newBalancePaid),
                formatPriceBrl($newBalanceDue)
            );

            $this->logger->log($pdo, [
                'payment_id' => $paymentId,
                'booking_id' => $bookingId,
                'event_type' => $isFullyPaid ? 'balance_paid_in_full' : 'balance_partial_payment',
                'previous_status' => $prevBalanceStatus,
                'new_status' => $newBalanceStatus,
                'source' => 'admin',
                'actor_username' => (string) $admin['username'],
                'txid_ref' => $transactionRef !== '' ? $transactionRef : null,
                'amount_ref' => $amount,
                'details' => $detail,
            ]);

            writeBookingAuditLog($pdo, $bookingId, 'balance_payment', $detail, (string) $admin['username']);
            $pdo->commit();

            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'message' => $isFullyPaid
                        ? 'Saldo restante quitado com sucesso!'
                        : sprintf('Pagamento parcial de %s registrado! Ainda resta %s.', formatPriceBrl($amount), formatPriceBrl($newBalanceDue)),
                    'booking_id' => $bookingId,
                    'balance_paid_amount' => $newBalancePaid,
                    'balance_due' => $newBalanceDue,
                    'balance_status' => $newBalanceStatus,
                    'total_received' => $newTotalReceived,
                ],
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Conclui atendimento no /admin (apenas quando o sinal obrigatório de 20% já estiver PAGO).
     */
    public function markBookingCompleted(PDO $pdo, array $admin, int $bookingId): array
    {
        $pdo->beginTransaction();

        try {
            $booking = $this->repo->findBookingById($pdo, $bookingId, true);
            if (!$booking) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'error' => 'Agendamento não encontrado.'];
            }

            if ($booking['status'] === 'cancelled') {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => 'Agendamento cancelado não pode ser concluído.'];
            }

            if (($booking['deposit_status'] ?? 'pending') !== 'paid' || $booking['status'] === 'awaiting_payment') {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'status' => 403,
                    'error' => 'Não é permitido concluir um agendamento sem o pagamento confirmado do sinal obrigatório de 20%.',
                ];
            }

            $pdo->prepare(
                'UPDATE bookings SET status = "completed", completed_at = COALESCE(completed_at, NOW()) WHERE id = :id'
            )->execute([':id' => $bookingId]);

            writeBookingAuditLog($pdo, $bookingId, 'completed', 'Atendimento marcado como concluído.', (string) $admin['username']);
            $pdo->commit();

            return [
                'ok' => true,
                'status' => 200,
                'data' => ['message' => 'Atendimento marcado como concluído.', 'booking_id' => $bookingId],
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancelamento administrativo: libera horários na agenda e, caso o sinal de 20% já tenha sido pago,
     * RETÉM o sinal sem devolução conforme termo aceito pela cliente no checkout.
     */
    public function cancelBookingByAdmin(PDO $pdo, array $admin, int $bookingId): array
    {
        $pdo->beginTransaction();

        try {
            $booking = $this->repo->findBookingById($pdo, $bookingId, true);
            if (!$booking) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'error' => 'Agendamento não encontrado.'];
            }

            if ($booking['status'] === 'cancelled') {
                $pdo->rollBack();
                return ['ok' => true, 'status' => 200, 'data' => ['message' => 'Este agendamento já estava cancelado.']];
            }

            if ($booking['status'] === 'completed') {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => 'Não é possível cancelar um atendimento já concluído.'];
            }

            $depositPaid = ($booking['deposit_status'] ?? 'pending') === 'paid';
            $nowSql = date('Y-m-d H:i:s');

            if ($depositPaid) {
                // Política explícita: não há estorno/devolução do sinal em caso de cancelamento
                $pdo->prepare(
                    'UPDATE bookings
                     SET status = "cancelled",
                         cancelled_at = :cat,
                         cancelled_reason = "admin",
                         balance_status = "cancelled"
                     WHERE id = :id'
                )->execute([':cat' => $nowSql, ':id' => $bookingId]);

                $depositPay = $this->repo->findLatestPaymentByBookingId($pdo, $bookingId, true, 'deposit');
                $this->logger->log($pdo, [
                    'payment_id' => $depositPay ? (int) $depositPay['id'] : null,
                    'booking_id' => $bookingId,
                    'event_type' => 'booking_cancelled_deposit_retained',
                    'previous_status' => 'paid',
                    'new_status' => 'paid',
                    'source' => 'admin',
                    'actor_username' => (string) $admin['username'],
                    'txid_ref' => $depositPay['txid'] ?? null,
                    'amount_ref' => (float) $booking['deposit_amount'],
                    'details' => 'Agendamento cancelado pela administração. Sinal de 20% retido sem devolução conforme política aceita pela cliente; horário liberado.',
                ]);

                $auditMsg = 'Agendamento cancelado e horários liberados. Sinal de 20% mantido sem devolução conforme política de cancelamento.';
            } else {
                $pdo->prepare(
                    'UPDATE bookings
                     SET status = "cancelled",
                         cancelled_at = :cat,
                         cancelled_reason = "admin",
                         deposit_status = "cancelled",
                         balance_status = "cancelled",
                         payment_status = "cancelled"
                     WHERE id = :id'
                )->execute([':cat' => $nowSql, ':id' => $bookingId]);

                $depositPay = $this->repo->findLatestPaymentByBookingId($pdo, $bookingId, true, 'deposit');
                if ($depositPay && $depositPay['status'] === 'pending') {
                    $pdo->prepare('UPDATE payments SET status = "cancelled", notes = "Cancelado pela administração antes do pagamento do sinal." WHERE id = :pid')
                        ->execute([':pid' => (int) $depositPay['id']]);
                    $this->logger->log($pdo, [
                        'payment_id' => (int) $depositPay['id'],
                        'booking_id' => $bookingId,
                        'event_type' => 'deposit_cancelled_by_admin',
                        'previous_status' => 'pending',
                        'new_status' => 'cancelled',
                        'source' => 'admin',
                        'actor_username' => (string) $admin['username'],
                        'txid_ref' => $depositPay['txid'] ?? null,
                        'details' => 'Cobrança Pix do sinal cancelada junto ao cancelamento administrativo.',
                    ]);
                }

                $auditMsg = 'Agendamento cancelado (sinal não havia sido pago) e horários liberados na agenda pública.';
            }

            $pdo->prepare('DELETE FROM booking_slots WHERE booking_id = :bid')->execute([':bid' => $bookingId]);
            writeBookingAuditLog($pdo, $bookingId, 'cancelled', $auditMsg, (string) $admin['username']);
            $pdo->commit();

            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'message' => $depositPaid
                        ? 'Agendamento cancelado e horários liberados (sinal de 20% retido sem estorno conforme política).'
                        : 'Agendamento cancelado e horários liberados na agenda pública.',
                    'booking_id' => $bookingId,
                ],
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
