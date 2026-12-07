<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

requireAdminApi();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$portfolioCatalog = getPortfolioCatalog();
$validPortfolioMap = [];
foreach ($portfolioCatalog as $item) {
    $validPortfolioMap[$item['key']] = $item;
}

try {
    $pdo = getDb();

    if ($method === 'GET') {
        $stmt = $pdo->query(
            'SELECT t.id, t.portfolio_key, t.portfolio_title, t.service_id, s.name AS service_name,
                    t.client_display_name, t.consent_confirmed, t.quote_text, t.is_published, t.sort_order,
                    t.created_at, t.updated_at
             FROM portfolio_testimonials t
             LEFT JOIN services s ON s.id = t.service_id
             ORDER BY t.sort_order ASC, t.id DESC'
        );

        $testimonials = array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'portfolio_key' => (string) $r['portfolio_key'],
                'portfolio_title' => (string) $r['portfolio_title'],
                'service_id' => $r['service_id'] !== null ? (int) $r['service_id'] : null,
                'service_name' => $r['service_name'],
                'client_display_name' => $r['client_display_name'],
                'consent_confirmed' => (int) $r['consent_confirmed'] === 1,
                'quote_text' => (string) $r['quote_text'],
                'is_published' => (int) $r['is_published'] === 1,
                'sort_order' => (int) $r['sort_order'],
            ];
        }, $stmt->fetchAll());

        jsonResponse([
            'testimonials' => $testimonials,
            'portfolio_items' => $portfolioCatalog,
        ]);
    }

    if ($method === 'POST') {
        $input = getJsonInput();
        $id = isset($input['id']) ? (int) $input['id'] : 0;
        $portfolioKey = trim((string) ($input['portfolio_key'] ?? ''));
        $serviceId = !empty($input['service_id']) ? (int) $input['service_id'] : null;
        $clientDisplayName = trim((string) ($input['client_display_name'] ?? ''));
        $consentConfirmed = !empty($input['consent_confirmed']) ? 1 : 0;
        $quoteText = trim((string) ($input['quote_text'] ?? ''));
        $isPublished = !empty($input['is_published']) ? 1 : 0;

        if (!isset($validPortfolioMap[$portfolioKey])) {
            jsonResponse(['error' => 'Selecione uma foto válida do portfólio.'], 422);
        }

        if (mb_strlen($quoteText) < 5 || mb_strlen($quoteText) > 600) {
            jsonResponse(['error' => 'Informe o depoimento da cliente (entre 5 e 600 caracteres).'], 422);
        }

        if ($isPublished === 1 && $consentConfirmed !== 1) {
            jsonResponse(['error' => 'Confirme que a cliente autorizou a divulgação antes de publicar o depoimento.'], 422);
        }

        $portfolioTitle = $validPortfolioMap[$portfolioKey]['title'];

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE portfolio_testimonials
                 SET portfolio_key = :pkey,
                     portfolio_title = :ptitle,
                     service_id = :sid,
                     client_display_name = :cname,
                     consent_confirmed = :consent,
                     quote_text = :quote,
                     is_published = :pub
                 WHERE id = :id'
            );
            $stmt->execute([
                ':pkey' => $portfolioKey,
                ':ptitle' => $portfolioTitle,
                ':sid' => $serviceId,
                ':cname' => $clientDisplayName !== '' ? mb_substr($clientDisplayName, 0, 100) : null,
                ':consent' => $consentConfirmed,
                ':quote' => $quoteText,
                ':pub' => $isPublished,
                ':id' => $id,
            ]);

            jsonResponse(['message' => 'Depoimento atualizado com sucesso.']);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO portfolio_testimonials (
                portfolio_key, portfolio_title, service_id, client_display_name,
                consent_confirmed, quote_text, is_published
             ) VALUES (
                :pkey, :ptitle, :sid, :cname, :consent, :quote, :pub
             )'
        );
        $stmt->execute([
            ':pkey' => $portfolioKey,
            ':ptitle' => $portfolioTitle,
            ':sid' => $serviceId,
            ':cname' => $clientDisplayName !== '' ? mb_substr($clientDisplayName, 0, 100) : null,
            ':consent' => $consentConfirmed,
            ':quote' => $quoteText,
            ':pub' => $isPublished,
        ]);

        jsonResponse([
            'message' => 'Depoimento salvo com sucesso.',
            'id' => (int) $pdo->lastInsertId(),
        ], 201);
    }

    if ($method === 'PATCH') {
        $input = getJsonInput();
        $id = (int) ($input['id'] ?? 0);
        $isPublished = !empty($input['is_published']) ? 1 : 0;

        if ($id <= 0) {
            jsonResponse(['error' => 'ID inválido.'], 422);
        }

        if ($isPublished === 1) {
            $chk = $pdo->prepare('SELECT consent_confirmed FROM portfolio_testimonials WHERE id = :id LIMIT 1');
            $chk->execute([':id' => $id]);
            $consent = (int) $chk->fetchColumn();
            if ($consent !== 1) {
                jsonResponse(['error' => 'Edite o depoimento e confirme a autorização da cliente antes de publicar.'], 422);
            }
        }

        $stmt = $pdo->prepare('UPDATE portfolio_testimonials SET is_published = :pub WHERE id = :id');
        $stmt->execute([':pub' => $isPublished, ':id' => $id]);

        jsonResponse(['message' => $isPublished ? 'Depoimento publicado na galeria.' : 'Depoimento movido para rascunho/oculto.']);
    }

    if ($method === 'DELETE') {
        $input = getJsonInput();
        $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            jsonResponse(['error' => 'ID inválido.'], 422);
        }

        $stmt = $pdo->prepare('DELETE FROM portfolio_testimonials WHERE id = :id');
        $stmt->execute([':id' => $id]);

        jsonResponse(['message' => 'Depoimento excluído.']);
    }

    jsonResponse(['error' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    jsonResponse(['error' => 'Erro ao gerenciar depoimentos.'], 500);
}

