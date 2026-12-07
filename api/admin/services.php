<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

requireAdminApi();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function slugifyServiceName(string $name): string
{
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
    $base = strtolower($ascii !== false ? $ascii : $name);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $base) ?? 'servico';
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'servico-' . time();
}

try {
    $pdo = getDb();

    if ($method === 'GET') {
        $stmt = $pdo->query(
            'SELECT id, slug, name, category, description, duration_minutes, price, badge, sort_order, is_active
             FROM services
             ORDER BY sort_order ASC, id ASC'
        );

        $services = array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'slug' => (string) $row['slug'],
                'name' => (string) $row['name'],
                'category' => (string) $row['category'],
                'description' => (string) $row['description'],
                'duration_minutes' => (int) $row['duration_minutes'],
                'price' => (float) $row['price'],
                'badge' => $row['badge'],
                'sort_order' => (int) $row['sort_order'],
                'is_active' => (int) $row['is_active'] === 1,
            ];
        }, $stmt->fetchAll());

        jsonResponse(['services' => $services]);
    }

    if ($method === 'POST') {
        $input = getJsonInput();
        $id = isset($input['id']) ? (int) $input['id'] : 0;
        $name = trim((string) ($input['name'] ?? ''));
        $category = trim((string) ($input['category'] ?? 'Extensão de Cílios'));
        $description = trim((string) ($input['description'] ?? ''));
        $duration = (int) ($input['duration_minutes'] ?? 60);
        $price = (float) ($input['price'] ?? 0);
        $badge = trim((string) ($input['badge'] ?? ''));
        $isActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : 1;

        if ($name === '' || $description === '') {
            jsonResponse(['error' => 'Nome e descrição do serviço são obrigatórios.'], 422);
        }

        if ($duration < SLOT_STEP_MINUTES || $duration % SLOT_STEP_MINUTES !== 0 || $duration > 480) {
            jsonResponse(['error' => 'A duração deve ser múltipla de 30 minutos (entre 30 e 480 min).'], 422);
        }

        if ($price < 0) {
            jsonResponse(['error' => 'O valor do serviço não pode ser negativo.'], 422);
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE services
                 SET name = :name,
                     category = :category,
                     description = :description,
                     duration_minutes = :duration_minutes,
                     price = :price,
                     badge = :badge,
                     is_active = :is_active
                 WHERE id = :id'
            );
            $stmt->execute([
                ':name' => mb_substr($name, 0, 150),
                ':category' => mb_substr($category, 0, 80),
                ':description' => $description,
                ':duration_minutes' => $duration,
                ':price' => number_format($price, 2, '.', ''),
                ':badge' => $badge !== '' ? mb_substr($badge, 0, 60) : null,
                ':is_active' => $isActive,
                ':id' => $id,
            ]);

            jsonResponse(['message' => 'Serviço atualizado com sucesso.']);
        }

        $slug = slugifyServiceName($name);
        $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM services WHERE slug = :slug');
        $existsStmt->execute([':slug' => $slug]);
        if ((int) $existsStmt->fetchColumn() > 0) {
            $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        $maxOrder = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM services')->fetchColumn();

        $stmt = $pdo->prepare(
            'INSERT INTO services (slug, name, category, description, duration_minutes, price, badge, sort_order, is_active)
             VALUES (:slug, :name, :category, :description, :duration_minutes, :price, :badge, :sort_order, :is_active)'
        );
        $stmt->execute([
            ':slug' => $slug,
            ':name' => mb_substr($name, 0, 150),
            ':category' => mb_substr($category, 0, 80),
            ':description' => $description,
            ':duration_minutes' => $duration,
            ':price' => number_format($price, 2, '.', ''),
            ':badge' => $badge !== '' ? mb_substr($badge, 0, 60) : null,
            ':sort_order' => $maxOrder + 1,
            ':is_active' => $isActive,
        ]);

        jsonResponse([
            'message' => 'Novo serviço cadastrado com sucesso.',
            'id' => (int) $pdo->lastInsertId(),
        ], 201);
    }

    if ($method === 'PATCH') {
        $input = getJsonInput();
        $id = (int) ($input['id'] ?? 0);
        $isActive = !empty($input['is_active']) ? 1 : 0;

        if ($id <= 0) {
            jsonResponse(['error' => 'ID de serviço inválido.'], 422);
        }

        $stmt = $pdo->prepare('UPDATE services SET is_active = :is_active WHERE id = :id');
        $stmt->execute([':is_active' => $isActive, ':id' => $id]);

        jsonResponse(['message' => $isActive ? 'Serviço ativado no catálogo.' : 'Serviço ocultado do catálogo público.']);
    }

    jsonResponse(['error' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro ao gerenciar serviços.'], 500);
}
