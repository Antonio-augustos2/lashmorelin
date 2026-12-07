<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/gmail.php';

requireAdminApi();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

try {
    $pdo = getDb();

    if ($method === 'GET') {
        $stmt = $pdo->query(
            'SELECT id, booking_id, event_type, recipient_email, status, error_message, created_at
             FROM notification_logs
             ORDER BY id DESC
             LIMIT 25'
        );

        jsonResponse([
            'config' => getGmailConfigStatus(),
            'logs' => $stmt->fetchAll(),
        ]);
    }

    if ($method === 'POST') {
        $input = getJsonInput();
        $action = (string) ($input['action'] ?? '');

        if ($action === 'send_test') {
            $idem = 'test_email:' . date('YmdHis') . ':' . bin2hex(random_bytes(3));
            $res = sendBookingGmailNotification($pdo, 'test_email', [
                'booking_code' => 'TESTE',
                'date' => date('Y-m-d'),
                'start_time' => date('H:i'),
                'end_time' => date('H:i'),
                'services' => [['name' => 'Teste controlado Gmail API']],
                'total_price' => 0,
            ], $idem);

            if (($res['status'] ?? '') === 'sent') {
                jsonResponse(['message' => 'E-mail de teste enviado com sucesso via Gmail API!']);
            }
            if (($res['status'] ?? '') === 'skipped') {
                jsonResponse(['error' => 'Integração ainda não configurada no .env. Preencha as variáveis OAuth2 primeiro.'], 422);
            }
            jsonResponse(['error' => 'Falha ao enviar teste: ' . ($res['error'] ?? 'verifique o log.')], 502);
        }

        jsonResponse(['error' => 'Ação inválida.'], 422);
    }

    jsonResponse(['error' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro ao consultar notificações Gmail.'], 500);
}

