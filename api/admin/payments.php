<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/payments/PaymentService.php';

$admin = requireAdminApi();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$paymentService = new PaymentService();
$paymentRepo = new PaymentRepository();
$efi = new EfiPixService();

try {
    $pdo = getDb();

    if ($method === 'GET') {
        $paymentService->expireStaleOnlineBookings($pdo);

        $filters = [
            'month' => trim((string) ($_GET['month'] ?? '')),
            'role' => trim((string) ($_GET['role'] ?? '')),
            'status' => trim((string) ($_GET['status'] ?? '')),
        ];

        $rawPayments = $paymentRepo->listPaymentsForAdmin($pdo, $filters);
        $payments = array_map(static function (array $p): array {
            $role = ($p['payment_role'] ?? 'deposit') === 'balance' ? 'balance' : 'deposit';
            $status = (string) $p['status'];
            $methodCode = (string) $p['payment_method'];
            $remainingAmount = (float) ($p['remaining_amount'] ?? 0);
            $balancePaid = (float) ($p['balance_paid_amount'] ?? 0);

            return [
                'id' => (int) $p['id'],
                'booking_id' => (int) $p['booking_id'],
                'booking_code' => (string) $p['booking_code'],
                'booking_date' => (string) $p['booking_date'],
                'start_time' => substr((string) $p['start_time'], 0, 5),
                'end_time' => substr((string) $p['end_time'], 0, 5),
                'client_name' => (string) $p['client_name'],
                'booking_status' => (string) $p['booking_status'],
                'booking_total_price' => (float) $p['booking_total_price'],
                'deposit_amount' => (float) ($p['deposit_amount'] ?? 0),
                'remaining_amount' => $remainingAmount,
                'deposit_status' => (string) ($p['deposit_status'] ?? 'pending'),
                'balance_status' => (string) ($p['balance_status'] ?? 'pending'),
                'balance_paid_amount' => $balancePaid,
                'balance_due' => round(max(0.0, $remainingAmount - $balancePaid), 2),
                'payment_role' => $role,
                'role_label' => $role === 'deposit' ? 'Sinal (20%)' : 'Saldo (80%)',
                'payment_method' => $methodCode,
                'payment_method_label' => PaymentValidator::getMethodLabel($methodCode, $role),
                'provider' => (string) $p['provider'],
                'txid' => $p['txid'],
                'end_to_end_id' => $p['end_to_end_id'],
                'transaction_ref' => $p['transaction_ref'] ?? null,
                'amount' => (float) $p['amount'],
                'amount_paid' => $p['amount_paid'] !== null ? (float) $p['amount_paid'] : null,
                'status' => $status,
                'status_label' => $role === 'deposit'
                    ? PaymentValidator::getDepositStatusLabel($status)
                    : PaymentValidator::getBalanceStatusLabel($status),
                'expires_at' => $p['expires_at'],
                'paid_at' => $p['paid_at'],
                'confirmed_by_username' => $p['confirmed_by_username'],
                'confirmation_source' => $p['confirmation_source'],
                'notes' => $p['notes'],
                'created_at' => $p['created_at'],
            ];
        }, $rawPayments);

        $bookingIdFilter = isset($_GET['booking_id']) ? (int) $_GET['booking_id'] : null;
        $events = $paymentRepo->listEventsForAdmin($pdo, $bookingIdFilter);

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $appBase = preg_replace('#/api/admin$#', '', $scriptDir) ?: '';
        $suggestedWebhookBase = "{$scheme}://{$host}{$appBase}/webhooks/efi/pix";

        jsonResponse([
            'efi_config' => $efi->getConfigStatus(),
            'suggested_webhook_url' => $suggestedWebhookBase,
            'payments' => $payments,
            'events' => $events,
        ]);
    }

    if ($method === 'POST') {
        $input = getJsonInput();
        $action = trim((string) ($input['action'] ?? ''));

        // Proibir expressamente qualquer aprovação manual de sinal ou devolução do sinal
        if (in_array($action, ['exceptional_confirm', 'manual_confirm_deposit', 'approve_deposit', 'refund_pix'], true)) {
            jsonResponse([
                'error' => 'Operação não permitida: o sinal obrigatório de 20% só é confirmado mediante liquidação verificada na Efí e não possui estorno em caso de cancelamento.',
            ], 403);
        }

        if ($action === 'reconcile_efi') {
            $bookingId = (int) ($input['booking_id'] ?? 0);
            $res = $paymentService->reconcileOnlinePaymentWithEfi($pdo, $admin, $bookingId);
            if (empty($res['ok'])) {
                jsonResponse(['error' => $res['error'] ?? 'Falha ao consultar cobrança na Efí.'], (int) ($res['status'] ?? 422));
            }
            jsonResponse($res['data'] ?? [], 200);
        }

        if ($action === 'register_balance_payment') {
            $bookingId = (int) ($input['booking_id'] ?? 0);
            $res = $paymentService->registerBalancePayment($pdo, $admin, $bookingId, $input);
            if (empty($res['ok'])) {
                jsonResponse(['error' => $res['error'] ?? 'Falha ao registrar pagamento do saldo.'], (int) ($res['status'] ?? 422));
            }
            jsonResponse($res['data'] ?? [], 200);
        }

        if ($action === 'configure_webhook_efi') {
            if (!$efi->isConfigured()) {
                jsonResponse(['error' => 'Configure credenciais e certificado Efí no .env antes de registrar o webhook.'], 422);
            }

            $baseUrl = trim((string) ($input['webhook_base_url'] ?? ''));
            if ($baseUrl === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL) || !str_starts_with(strtolower($baseUrl), 'https://')) {
                jsonResponse(['error' => 'A URL do webhook Efí precisa ser uma URL HTTPS pública válida (ex.: https://seudominio.com/webhooks/efi/pix).'], 422);
            }

            $finalUrl = rtrim($baseUrl, '/');
            if (EFI_WEBHOOK_SKIP_MTLS) {
                if (EFI_WEBHOOK_HMAC_SECRET === '') {
                    jsonResponse(['error' => 'Defina EFI_WEBHOOK_HMAC_SECRET no .env para usar webhook com skip-mtls com segurança.'], 422);
                }
                $sep = str_contains($finalUrl, '?') ? '&' : '?';
                $finalUrl .= $sep . 'hmac=' . rawurlencode(EFI_WEBHOOK_HMAC_SECRET) . '&ignorar=';
            }

            $res = $efi->configureWebhook($finalUrl);
            if (empty($res['ok'])) {
                jsonResponse(['error' => $res['error'] ?? 'Falha ao registrar webhook na Efí.'], 502);
            }

            jsonResponse([
                'message' => 'Webhook registrado com sucesso na API Pix Efí!',
                'provider_response' => $res['data'] ?? [],
            ]);
        }

        jsonResponse(['error' => 'Ação financeira inválida.'], 422);
    }

    jsonResponse(['error' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro interno na API financeira.'], 500);
}
