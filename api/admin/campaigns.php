<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

requireAdminApi();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$allowedThemes = ['default', 'natal', 'pascoa', 'halloween', 'festa_junina', 'custom'];
$allowedModes = ['scheduled', 'manual'];
$allowedDensities = ['off', 'low', 'standard'];

try {
    $pdo = getDb();

    if ($method === 'GET') {
        $stmt = $pdo->query(
            'SELECT id, name, coupon_code, discount_type, discount_value,
                    starts_at, ends_at, is_active, activation_mode, min_order_value, rules_text,
                    seasonal_theme, banner_text, theme_accent_color, theme_secondary_color,
                    theme_banner_bg, theme_banner_text_color, theme_starts_at, theme_ends_at,
                    card_decorations_enabled, decoration_density, animations_enabled, animation_intensity,
                    created_at, updated_at
             FROM seasonal_campaigns
             ORDER BY is_active DESC, ends_at DESC, id DESC'
        );
        $rows = $stmt->fetchAll();

        $srvStmt = $pdo->query('SELECT campaign_id, service_id FROM campaign_services');
        $eligibleByCampaign = [];
        foreach ($srvStmt->fetchAll() as $cs) {
            $eligibleByCampaign[(int) $cs['campaign_id']][] = (int) $cs['service_id'];
        }

        $now = date('Y-m-d H:i:s');
        $campaigns = array_map(static function (array $r) use ($eligibleByCampaign, $now): array {
            $id = (int) $r['id'];
            return [
                'id' => $id,
                'name' => (string) $r['name'],
                'coupon_code' => $r['coupon_code'],
                'discount_type' => (string) $r['discount_type'],
                'discount_value' => (float) $r['discount_value'],
                'starts_at' => str_replace(' ', 'T', substr((string) $r['starts_at'], 0, 16)),
                'ends_at' => str_replace(' ', 'T', substr((string) $r['ends_at'], 0, 16)),
                'is_active' => (int) $r['is_active'] === 1,
                'activation_mode' => (string) ($r['activation_mode'] ?? 'scheduled'),
                'lifecycle_state' => computeCampaignLifecycleState($r, $now),
                'min_order_value' => (float) $r['min_order_value'],
                'rules_text' => (string) ($r['rules_text'] ?? ''),
                'seasonal_theme' => (string) $r['seasonal_theme'],
                'banner_text' => (string) ($r['banner_text'] ?? ''),
                'theme_accent_color' => (string) ($r['theme_accent_color'] ?? ''),
                'theme_secondary_color' => (string) ($r['theme_secondary_color'] ?? ''),
                'theme_banner_bg' => (string) ($r['theme_banner_bg'] ?? ''),
                'theme_banner_text_color' => (string) ($r['theme_banner_text_color'] ?? ''),
                'theme_starts_at' => $r['theme_starts_at'] ? str_replace(' ', 'T', substr((string) $r['theme_starts_at'], 0, 16)) : null,
                'theme_ends_at' => $r['theme_ends_at'] ? str_replace(' ', 'T', substr((string) $r['theme_ends_at'], 0, 16)) : null,
                'card_decorations_enabled' => (int) ($r['card_decorations_enabled'] ?? 1) === 1,
                'decoration_density' => (string) ($r['decoration_density'] ?? 'standard'),
                'animations_enabled' => (int) ($r['animations_enabled'] ?? 1) === 1,
                'animation_intensity' => (string) ($r['animation_intensity'] ?? 'standard'),
                'eligible_service_ids' => $eligibleByCampaign[$id] ?? [],
            ];
        }, $rows);

        jsonResponse([
            'timezone' => date_default_timezone_get(),
            'now' => $now,
            'active_theme' => getActiveSeasonalTheme($pdo, $now),
            'campaigns' => $campaigns,
        ]);
    }

    if ($method === 'POST') {
        $input = getJsonInput();
        $id = isset($input['id']) ? (int) $input['id'] : 0;
        $name = trim((string) ($input['name'] ?? ''));
        $couponCodeRaw = strtoupper(trim((string) ($input['coupon_code'] ?? '')));
        $couponCode = $couponCodeRaw !== '' ? preg_replace('/[^A-Z0-9_-]/', '', $couponCodeRaw) : null;
        $discountType = ($input['discount_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $discountValue = (float) ($input['discount_value'] ?? 0);

        $startsAt = normalizeDateTimeInput((string) ($input['starts_at'] ?? ''), false);
        $endsAt = normalizeDateTimeInput((string) ($input['ends_at'] ?? ''), true);

        $isActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : 1;
        $activationMode = (string) ($input['activation_mode'] ?? 'scheduled');
        if (!in_array($activationMode, $allowedModes, true)) {
            $activationMode = 'scheduled';
        }

        $minOrderValue = max(0.0, (float) ($input['min_order_value'] ?? 0));
        $rulesText = trim((string) ($input['rules_text'] ?? ''));

        $seasonalTheme = (string) ($input['seasonal_theme'] ?? 'default');
        if (!in_array($seasonalTheme, $allowedThemes, true)) {
            $seasonalTheme = 'default';
        }
        $bannerText = trim((string) ($input['banner_text'] ?? ''));
        $accentColor = trim((string) ($input['theme_accent_color'] ?? ''));
        $secondaryColor = trim((string) ($input['theme_secondary_color'] ?? ''));
        $bannerBg = trim((string) ($input['theme_banner_bg'] ?? ''));
        $bannerTextColor = trim((string) ($input['theme_banner_text_color'] ?? ''));

        $themeStartsAtRaw = trim((string) ($input['theme_starts_at'] ?? ''));
        $themeEndsAtRaw = trim((string) ($input['theme_ends_at'] ?? ''));
        $themeStartsAt = $themeStartsAtRaw !== '' ? normalizeDateTimeInput($themeStartsAtRaw, false) : null;
        $themeEndsAt = $themeEndsAtRaw !== '' ? normalizeDateTimeInput($themeEndsAtRaw, true) : null;

        $cardDecorEnabled = array_key_exists('card_decorations_enabled', $input) ? (!empty($input['card_decorations_enabled']) ? 1 : 0) : 1;
        $decorDensity = (string) ($input['decoration_density'] ?? 'standard');
        if (!in_array($decorDensity, $allowedDensities, true)) {
            $decorDensity = 'standard';
        }
        if ($cardDecorEnabled === 0) {
            $decorDensity = 'off';
        }

        $animsEnabled = array_key_exists('animations_enabled', $input) ? (!empty($input['animations_enabled']) ? 1 : 0) : 1;
        $animIntensity = (string) ($input['animation_intensity'] ?? 'standard');
        if (!in_array($animIntensity, $allowedDensities, true)) {
            $animIntensity = 'standard';
        }
        if ($animsEnabled === 0) {
            $animIntensity = 'off';
        }

        $eligibleIdsRaw = $input['eligible_service_ids'] ?? [];
        $eligibleIds = is_array($eligibleIdsRaw)
            ? array_values(array_unique(array_filter(array_map('intval', $eligibleIdsRaw), static fn (int $sid): bool => $sid > 0)))
            : [];

        if ($name === '') {
            jsonResponse(['error' => 'Informe o nome da campanha.'], 422);
        }

        if ($startsAt === null || $endsAt === null || $endsAt < $startsAt) {
            jsonResponse(['error' => 'Informe data e hora válidas de início e término (término igual ou posterior ao início).'], 422);
        }

        if ($discountValue < 0 || ($discountType === 'percent' && $discountValue > 100)) {
            jsonResponse(['error' => 'Valor de desconto inválido (percentual deve estar entre 0 e 100%).'], 422);
        }

        if ($couponCode === null && $seasonalTheme === 'default') {
            jsonResponse(['error' => 'Informe um código de cupom ou escolha um tema sazonal para a campanha.'], 422);
        }

        if ($themeStartsAtRaw !== '' && $themeStartsAt === null) {
            jsonResponse(['error' => 'Data/hora inicial de exibição do tema inválida.'], 422);
        }
        if ($themeEndsAtRaw !== '' && $themeEndsAt === null) {
            jsonResponse(['error' => 'Data/hora final de exibição do tema inválida.'], 422);
        }

        $effStart = $themeStartsAt ?? $startsAt;
        $effEnd = $themeEndsAt ?? $endsAt;
        if ($effEnd < $effStart) {
            jsonResponse(['error' => 'A data/hora final de exibição do tema deve ser igual ou posterior à inicial.'], 422);
        }

        // Regra determinística: impedir períodos conflitantes para campanhas com tema visual ativo
        if ($isActive === 1 && $seasonalTheme !== 'default') {
            $conflict = findConflictingVisualCampaign($pdo, $id > 0 ? $id : null, $activationMode, $effStart, $effEnd);
            if ($conflict !== null) {
                jsonResponse([
                    'error' => sprintf(
                        'Conflito de período/ativação com a campanha visual ativa "%s". Desative a campanha conflitante ou ajuste as datas para evitar sobreposição.',
                        $conflict['name']
                    ),
                ], 409);
            }
        }

        $pdo->beginTransaction();

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE seasonal_campaigns
                 SET name = :name,
                     coupon_code = :coupon_code,
                     discount_type = :discount_type,
                     discount_value = :discount_value,
                     starts_at = :starts_at,
                     ends_at = :ends_at,
                     is_active = :is_active,
                     activation_mode = :activation_mode,
                     min_order_value = :min_order_value,
                     rules_text = :rules_text,
                     seasonal_theme = :seasonal_theme,
                     banner_text = :banner_text,
                     theme_accent_color = :theme_accent_color,
                     theme_secondary_color = :theme_secondary_color,
                     theme_banner_bg = :theme_banner_bg,
                     theme_banner_text_color = :theme_banner_text_color,
                     theme_starts_at = :theme_starts_at,
                     theme_ends_at = :theme_ends_at,
                     card_decorations_enabled = :card_decorations_enabled,
                     decoration_density = :decoration_density,
                     animations_enabled = :animations_enabled,
                     animation_intensity = :animation_intensity
                 WHERE id = :id'
            );
            $stmt->execute([
                ':name' => mb_substr($name, 0, 150),
                ':coupon_code' => $couponCode,
                ':discount_type' => $discountType,
                ':discount_value' => number_format($discountValue, 2, '.', ''),
                ':starts_at' => $startsAt,
                ':ends_at' => $endsAt,
                ':is_active' => $isActive,
                ':activation_mode' => $activationMode,
                ':min_order_value' => number_format($minOrderValue, 2, '.', ''),
                ':rules_text' => $rulesText !== '' ? $rulesText : null,
                ':seasonal_theme' => $seasonalTheme,
                ':banner_text' => $bannerText !== '' ? mb_substr($bannerText, 0, 255) : null,
                ':theme_accent_color' => isValidHexColor($accentColor) ? $accentColor : null,
                ':theme_secondary_color' => isValidHexColor($secondaryColor) ? $secondaryColor : null,
                ':theme_banner_bg' => isValidHexColor($bannerBg) ? $bannerBg : null,
                ':theme_banner_text_color' => isValidHexColor($bannerTextColor) ? $bannerTextColor : null,
                ':theme_starts_at' => $themeStartsAt,
                ':theme_ends_at' => $themeEndsAt,
                ':card_decorations_enabled' => $cardDecorEnabled,
                ':decoration_density' => $decorDensity,
                ':animations_enabled' => $animsEnabled,
                ':animation_intensity' => $animIntensity,
                ':id' => $id,
            ]);
            $campaignId = $id;
            $pdo->prepare('DELETE FROM campaign_services WHERE campaign_id = :cid')->execute([':cid' => $campaignId]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO seasonal_campaigns (
                    name, coupon_code, discount_type, discount_value, starts_at, ends_at,
                    is_active, activation_mode, min_order_value, rules_text,
                    seasonal_theme, banner_text, theme_accent_color, theme_secondary_color,
                    theme_banner_bg, theme_banner_text_color, theme_starts_at, theme_ends_at,
                    card_decorations_enabled, decoration_density, animations_enabled, animation_intensity
                 ) VALUES (
                    :name, :coupon_code, :discount_type, :discount_value, :starts_at, :ends_at,
                    :is_active, :activation_mode, :min_order_value, :rules_text,
                    :seasonal_theme, :banner_text, :theme_accent_color, :theme_secondary_color,
                    :theme_banner_bg, :theme_banner_text_color, :theme_starts_at, :theme_ends_at,
                    :card_decorations_enabled, :decoration_density, :animations_enabled, :animation_intensity
                 )'
            );
            $stmt->execute([
                ':name' => mb_substr($name, 0, 150),
                ':coupon_code' => $couponCode,
                ':discount_type' => $discountType,
                ':discount_value' => number_format($discountValue, 2, '.', ''),
                ':starts_at' => $startsAt,
                ':ends_at' => $endsAt,
                ':is_active' => $isActive,
                ':activation_mode' => $activationMode,
                ':min_order_value' => number_format($minOrderValue, 2, '.', ''),
                ':rules_text' => $rulesText !== '' ? $rulesText : null,
                ':seasonal_theme' => $seasonalTheme,
                ':banner_text' => $bannerText !== '' ? mb_substr($bannerText, 0, 255) : null,
                ':theme_accent_color' => isValidHexColor($accentColor) ? $accentColor : null,
                ':theme_secondary_color' => isValidHexColor($secondaryColor) ? $secondaryColor : null,
                ':theme_banner_bg' => isValidHexColor($bannerBg) ? $bannerBg : null,
                ':theme_banner_text_color' => isValidHexColor($bannerTextColor) ? $bannerTextColor : null,
                ':theme_starts_at' => $themeStartsAt,
                ':theme_ends_at' => $themeEndsAt,
                ':card_decorations_enabled' => $cardDecorEnabled,
                ':decoration_density' => $decorDensity,
                ':animations_enabled' => $animsEnabled,
                ':animation_intensity' => $animIntensity,
            ]);
            $campaignId = (int) $pdo->lastInsertId();
        }

        if (count($eligibleIds) > 0) {
            $csStmt = $pdo->prepare('INSERT INTO campaign_services (campaign_id, service_id) VALUES (:cid, :sid)');
            foreach ($eligibleIds as $sid) {
                $csStmt->execute([':cid' => $campaignId, ':sid' => $sid]);
            }
        }

        $pdo->commit();

        jsonResponse([
            'message' => $id > 0 ? 'Campanha atualizada com sucesso.' : 'Campanha criada com sucesso.',
            'id' => $campaignId,
        ], $id > 0 ? 200 : 201);
    }

    if ($method === 'PATCH') {
        $input = getJsonInput();
        $id = (int) ($input['id'] ?? 0);
        $isActive = !empty($input['is_active']) ? 1 : 0;
        if ($id <= 0) {
            jsonResponse(['error' => 'ID inválido.'], 422);
        }

        if ($isActive === 1) {
            $rowStmt = $pdo->prepare(
                'SELECT id, seasonal_theme, activation_mode, starts_at, ends_at, theme_starts_at, theme_ends_at
                 FROM seasonal_campaigns WHERE id = :id LIMIT 1'
            );
            $rowStmt->execute([':id' => $id]);
            $row = $rowStmt->fetch();
            if ($row && $row['seasonal_theme'] !== 'default') {
                $effStart = (string) ($row['theme_starts_at'] ?: $row['starts_at']);
                $effEnd = (string) ($row['theme_ends_at'] ?: $row['ends_at']);
                $conflict = findConflictingVisualCampaign($pdo, $id, (string) ($row['activation_mode'] ?? 'scheduled'), $effStart, $effEnd);
                if ($conflict !== null) {
                    jsonResponse([
                        'error' => sprintf(
                            'Não foi possível ativar: há conflito com a campanha visual "%s".',
                            $conflict['name']
                        ),
                    ], 409);
                }
            }
        }

        $pdo->prepare('UPDATE seasonal_campaigns SET is_active = :active WHERE id = :id')->execute([':active' => $isActive, ':id' => $id]);
        jsonResponse(['message' => $isActive ? 'Campanha ativada.' : 'Campanha desativada.']);
    }

    if ($method === 'DELETE') {
        $input = getJsonInput();
        $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            jsonResponse(['error' => 'ID inválido.'], 422);
        }
        $pdo->prepare('DELETE FROM seasonal_campaigns WHERE id = :id')->execute([':id' => $id]);
        jsonResponse(['message' => 'Campanha excluída.']);
    }

    jsonResponse(['error' => 'Método não permitido.'], 405);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') {
        jsonResponse(['error' => 'Já existe outra campanha cadastrada com esse código de cupom.'], 409);
    }
    jsonResponse(['error' => 'Erro ao salvar campanha.'], 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['error' => 'Erro ao gerenciar campanhas.'], 500);
}
