<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

requireAdminApi();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

try {
    $pdo = getDb();

    if ($method === 'GET') {
        $from = trim((string) ($_GET['from'] ?? date('Y-m-d')));
        if (!isValidDateString($from)) {
            $from = date('Y-m-d');
        }

        $stmt = $pdo->prepare(
            'SELECT id, block_date, is_full_day, start_time, end_time, reason, created_at
             FROM manual_blocks
             WHERE block_date >= :from_date
             ORDER BY block_date ASC, is_full_day DESC, start_time ASC'
        );
        $stmt->execute([':from_date' => $from]);

        $blocks = array_map(static function (array $b): array {
            return [
                'id' => (int) $b['id'],
                'block_date' => (string) $b['block_date'],
                'is_full_day' => (int) $b['is_full_day'] === 1,
                'start_time' => $b['start_time'] ? substr((string) $b['start_time'], 0, 5) : null,
                'end_time' => $b['end_time'] ? substr((string) $b['end_time'], 0, 5) : null,
                'reason' => (string) $b['reason'],
            ];
        }, $stmt->fetchAll());

        jsonResponse(['blocks' => $blocks]);
    }

    if ($method === 'POST') {
        $input = getJsonInput();
        $blockDate = trim((string) ($input['block_date'] ?? ''));
        $isFullDay = !empty($input['is_full_day']);
        $startTime = trim((string) ($input['start_time'] ?? ''));
        $endTime = trim((string) ($input['end_time'] ?? ''));
        $reason = trim((string) ($input['reason'] ?? 'Indisponível'));

        if (!isValidDateString($blockDate)) {
            jsonResponse(['error' => 'Informe uma data válida para o bloqueio.'], 422);
        }

        if ($reason === '') {
            $reason = 'Indisponível';
        }
        $reason = mb_substr($reason, 0, 200);

        $startSql = null;
        $endSql = null;

        if (!$isFullDay) {
            if (!isValidTimeString($startTime) || !isValidTimeString($endTime)) {
                jsonResponse(['error' => 'Informe os horários de início e fim do bloqueio.'], 422);
            }

            $startMin = timeToMinutes($startTime);
            $endMin = timeToMinutes($endTime);
            if ($endMin <= $startMin) {
                jsonResponse(['error' => 'O horário final deve ser maior que o horário inicial.'], 422);
            }

            $startSql = minutesToSqlTime($startMin);
            $endSql = minutesToSqlTime($endMin);
        }

        $insertStmt = $pdo->prepare(
            'INSERT INTO manual_blocks (block_date, is_full_day, start_time, end_time, reason)
             VALUES (:block_date, :is_full_day, :start_time, :end_time, :reason)'
        );
        $insertStmt->execute([
            ':block_date' => $blockDate,
            ':is_full_day' => $isFullDay ? 1 : 0,
            ':start_time' => $startSql,
            ':end_time' => $endSql,
            ':reason' => $reason,
        ]);

        jsonResponse([
            'message' => 'Bloqueio salvo com sucesso.',
            'id' => (int) $pdo->lastInsertId(),
        ], 201);
    }

    if ($method === 'DELETE') {
        $input = getJsonInput();
        $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            jsonResponse(['error' => 'ID de bloqueio inválido.'], 422);
        }

        $stmt = $pdo->prepare('DELETE FROM manual_blocks WHERE id = :id');
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            jsonResponse(['error' => 'Bloqueio não encontrado.'], 404);
        }

        jsonResponse(['message' => 'Bloqueio removido. Os horários voltaram a ficar disponíveis conforme a agenda.']);
    }

    jsonResponse(['error' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro ao gerenciar bloqueios manuais.'], 500);
}
