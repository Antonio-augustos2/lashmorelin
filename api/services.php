<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['error' => 'Método não permitido.'], 405);
}

try {
    $pdo = getDb();
    $stmt = $pdo->query(
        'SELECT id, slug, name, category, description, duration_minutes, price, badge
         FROM services
         WHERE is_active = 1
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
        ];
    }, $stmt->fetchAll());

    jsonResponse(['services' => $services]);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Não foi possível carregar o catálogo de serviços.'], 500);
}
