<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

function jsonResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function isValidDateString(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function isValidTimeString(string $time): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time);
}

/**
 * Normaliza entrada de data/hora (YYYY-MM-DD, YYYY-MM-DDTHH:MM ou YYYY-MM-DD HH:MM:SS) para DATETIME MySQL.
 */
function normalizeDateTimeInput(string $raw, bool $endOfDayIfDateOnly = false): ?string
{
    $val = trim($raw);
    if ($val === '') {
        return null;
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
        if (!isValidDateString($val)) {
            return null;
        }
        return $val . ($endOfDayIfDateOnly ? ' 23:59:59' : ' 00:00:00');
    }

    $normalized = str_replace('T', ' ', $val);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $normalized)) {
        $normalized .= ':00';
    }

    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $normalized);
    if ($dt === false || $dt->format('Y-m-d H:i:s') !== $normalized) {
        return null;
    }

    return $normalized;
}

function isValidHexColor(?string $color): bool
{
    if ($color === null || $color === '') {
        return false;
    }
    return (bool) preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', trim($color));
}

function formatPriceBrl(float $price): string
{
    return 'R$ ' . number_format($price, 2, ',', '.');
}

function formatDurationPt(int $minutes): string
{
    $hours = intdiv($minutes, 60);
    $mins = $minutes % 60;
    if ($hours > 0 && $mins > 0) {
        return "{$hours}h {$mins}min";
    }
    if ($hours > 0) {
        return "{$hours}h";
    }
    return "{$mins} min";
}

/**
 * Catálogo oficial das fotos do portfólio (fonte única entre site público e painel /admin).
 *
 * @return array<int, array{key:string, src:string, title:string, category:string, alt:string, default_service_slug:string}>
 */
function getPortfolioCatalog(): array
{
    return [
        ['key' => 'p3',   'src' => 'assets/images/p3.webp',   'title' => 'Volume Brasileiro',              'category' => 'Extensão de Cílios',   'alt' => 'Volume brasileiro: resultado em cliente',          'default_service_slug' => 'volume-brasileiro'],
        ['key' => 'p4a',  'src' => 'assets/images/p4a.webp',  'title' => 'Volume Egípcio 4D/5D',           'category' => 'Extensão de Cílios',   'alt' => 'Volume egípcio 4D/5D: resultado em cliente',       'default_service_slug' => 'volume-egipcio'],
        ['key' => 'p4b',  'src' => 'assets/images/p4b.webp',  'title' => 'Volume Egípcio — Detalhe',       'category' => 'Extensão de Cílios',   'alt' => 'Volume egípcio 4D/5D: detalhe do olhar',           'default_service_slug' => 'volume-egipcio'],
        ['key' => 'p5',   'src' => 'assets/images/p5.webp',   'title' => 'Efeito Anime',                   'category' => 'Efeitos Especiais',    'alt' => 'Efeito anime: resultado em cliente',               'default_service_slug' => 'efeito-fox-eyes'],
        ['key' => 'p6',   'src' => 'assets/images/p6.webp',   'title' => 'Volume Aurora',                  'category' => 'Efeitos Especiais',    'alt' => 'Volume Aurora: resultado em cliente',              'default_service_slug' => 'volume-brasileiro'],
        ['key' => 'p7a',  'src' => 'assets/images/p7a.webp',  'title' => 'Efeito Fox Eyes',                'category' => 'Efeitos Especiais',    'alt' => 'Efeito fox eyes: resultado em cliente',            'default_service_slug' => 'efeito-fox-eyes'],
        ['key' => 'p7b',  'src' => 'assets/images/p7b.webp',  'title' => 'Fox Eyes — Alongamento Externo', 'category' => 'Efeitos Especiais',    'alt' => 'Efeito fox eyes: ângulo lateral',                  'default_service_slug' => 'efeito-fox-eyes'],
        ['key' => 'p8a',  'src' => 'assets/images/p8a.webp',  'title' => 'Fox Eyes Marrom',                'category' => 'Efeitos Especiais',    'alt' => 'Efeito fox eyes marrom: resultado em cliente',     'default_service_slug' => 'efeito-fox-eyes'],
        ['key' => 'p8b',  'src' => 'assets/images/p8b.webp',  'title' => 'Fox Eyes Marrom — Suavidade',    'category' => 'Efeitos Especiais',    'alt' => 'Efeito fox eyes marrom: detalhe',                  'default_service_slug' => 'efeito-fox-eyes'],
        ['key' => 'p10a', 'src' => 'assets/images/p10a.webp', 'title' => 'Volume Capping',                 'category' => 'Extensão de Cílios',   'alt' => 'Volume capping: resultado em cliente',             'default_service_slug' => 'volume-brasileiro'],
        ['key' => 'p10b', 'src' => 'assets/images/p10b.webp', 'title' => 'Volume Express',                 'category' => 'Extensão de Cílios',   'alt' => 'Volume express: resultado em cliente',             'default_service_slug' => 'volume-express'],
        ['key' => 'p9a',  'src' => 'assets/images/p9a.webp',  'title' => 'Design de Sobrancelhas',         'category' => 'Sobrancelhas & Lifting', 'alt' => 'Design de sobrancelhas: resultado em cliente',   'default_service_slug' => 'design-sobrancelhas'],
        ['key' => 'p9b',  'src' => 'assets/images/p9b.webp',  'title' => 'Lash Lifting',                   'category' => 'Sobrancelhas & Lifting', 'alt' => 'Lash lifting: resultado em cliente',             'default_service_slug' => 'lash-lifting'],
        ['key' => 'p9c',  'src' => 'assets/images/p9c.webp',  'title' => 'Brow Lamination',                'category' => 'Sobrancelhas & Lifting', 'alt' => 'Brow lamination: resultado em cliente',          'default_service_slug' => 'brow-lamination'],
    ];
}

function timeToMinutes(string $time): int
{
    $parts = explode(':', $time);
    return ((int) $parts[0] * 60) + (int) $parts[1];
}

function minutesToTime(int $minutes): string
{
    $hours = intdiv($minutes, 60);
    $mins = $minutes % 60;
    return sprintf('%02d:%02d', $hours, $mins);
}

function minutesToSqlTime(int $minutes): string
{
    return minutesToTime($minutes) . ':00';
}

function normalizeWhatsappDigits(string $raw): string
{
    return preg_replace('/\D+/', '', $raw) ?? '';
}

function generateBookingCode(): string
{
    $datePart = date('ymd');
    $randPart = strtoupper(bin2hex(random_bytes(2)));
    return "HM-{$datePart}-{$randPart}";
}

/**
 * Regras de funcionamento:
 * - Segunda a Sexta (1..5): 08:00 às 19:00, almoço 11:30 às 12:30
 * - Sábado (6): 09:00 às 16:30, contínuo
 * - Domingo (0): fechado
 */
function getScheduleRuleForDate(string $date): ?array
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if ($dt === false) {
        return null;
    }

    $weekday = (int) $dt->format('w');

    if ($weekday === 0) {
        return null;
    }

    if ($weekday === 6) {
        return [
            'open' => 9 * 60,
            'close' => 16 * 60 + 30,
            'lunch_start' => null,
            'lunch_end' => null,
        ];
    }

    return [
        'open' => 8 * 60,
        'close' => 19 * 60,
        'lunch_start' => 11 * 60 + 30,
        'lunch_end' => 12 * 60 + 30,
    ];
}

function isMinuteInsideLunch(int $minute, array $rule): bool
{
    if ($rule['lunch_start'] === null || $rule['lunch_end'] === null) {
        return false;
    }
    return $minute >= $rule['lunch_start'] && $minute < $rule['lunch_end'];
}

/**
 * Calcula todos os slots de 30 minutos necessários para um agendamento e valida regras de expediente.
 *
 * @return array{ok:bool, error?:string, slots?:string[], start_sql?:string, end_sql?:string}
 */
function resolveRequiredBookingSlots(string $date, string $startTime, int $durationMinutes): array
{
    if (!isValidDateString($date) || !isValidTimeString($startTime)) {
        return ['ok' => false, 'error' => 'Data ou horário em formato inválido.'];
    }

    $today = date('Y-m-d');
    if ($date < $today) {
        return ['ok' => false, 'error' => 'Não é possível agendar em datas passadas.'];
    }

    $rule = getScheduleRuleForDate($date);
    if ($rule === null) {
        return ['ok' => false, 'error' => 'Não há atendimento aos domingos.'];
    }

    if ($durationMinutes < SLOT_STEP_MINUTES || $durationMinutes % SLOT_STEP_MINUTES !== 0) {
        return ['ok' => false, 'error' => 'Duração total dos serviços inválida.'];
    }

    $startMinute = timeToMinutes($startTime);
    if ($startMinute % SLOT_STEP_MINUTES !== 0) {
        return ['ok' => false, 'error' => 'Horário inicial inválido para a grade de atendimento.'];
    }

    if ($date === $today) {
        $nowMinute = ((int) date('H') * 60) + (int) date('i');
        if ($startMinute <= $nowMinute) {
            return ['ok' => false, 'error' => 'Este horário já passou para o dia de hoje.'];
        }
    }

    $endMinute = $startMinute + $durationMinutes;
    if ($startMinute < $rule['open'] || $endMinute > $rule['close']) {
        return ['ok' => false, 'error' => 'O procedimento ultrapassa o horário de expediente do estúdio.'];
    }

    $slots = [];
    for ($m = $startMinute; $m < $endMinute; $m += SLOT_STEP_MINUTES) {
        if (isMinuteInsideLunch($m, $rule)) {
            return ['ok' => false, 'error' => 'O período selecionado coincide com o intervalo de almoço (11:30 às 12:30).'];
        }
        $slots[] = minutesToSqlTime($m);
    }

    return [
        'ok' => true,
        'slots' => $slots,
        'start_sql' => minutesToSqlTime($startMinute),
        'end_sql' => minutesToSqlTime($endMinute),
    ];
}

/**
 * Monta a grade completa de um dia para o calendário público, considerando:
 * - Expediente e horário de almoço
 * - Bloqueios manuais (dia inteiro ou faixa)
 * - Slots já reservados no banco
 * - Duração total selecionada (bloqueio por duração)
 */
function computeDayAvailability(PDO $pdo, string $date, int $durationMinutes): array
{
    if (!isValidDateString($date)) {
        return [
            'date' => $date,
            'closed' => true,
            'reason' => 'Data inválida.',
            'slots' => [],
        ];
    }

    $today = date('Y-m-d');
    if ($date < $today) {
        return [
            'date' => $date,
            'closed' => true,
            'reason' => 'Data passada.',
            'slots' => [],
        ];
    }

    $rule = getScheduleRuleForDate($date);
    if ($rule === null) {
        return [
            'date' => $date,
            'closed' => true,
            'reason' => 'Domingo — Estúdio fechado.',
            'slots' => [],
        ];
    }

    if ($durationMinutes < SLOT_STEP_MINUTES || $durationMinutes % SLOT_STEP_MINUTES !== 0) {
        return [
            'date' => $date,
            'closed' => true,
            'reason' => 'A duração dos serviços precisa ser múltipla de 30 minutos para esta grade.',
            'slots' => [],
        ];
    }

    // Buscar bloqueios manuais
    $blockStmt = $pdo->prepare(
        'SELECT is_full_day, start_time, end_time, reason FROM manual_blocks WHERE block_date = :block_date'
    );
    $blockStmt->execute([':block_date' => $date]);
    $blocks = $blockStmt->fetchAll();

    $manualBlockedMinutes = [];
    foreach ($blocks as $block) {
        if ((int) $block['is_full_day'] === 1) {
            return [
                'date' => $date,
                'closed' => true,
                'full_day_blocked' => true,
                'reason' => $block['reason'] ?: 'Agenda fechada nesta data.',
                'slots' => [],
            ];
        }

        if ($block['start_time'] !== null && $block['end_time'] !== null) {
            $bStart = timeToMinutes((string) $block['start_time']);
            $bEnd = timeToMinutes((string) $block['end_time']);
            for ($m = $bStart; $m < $bEnd; $m += SLOT_STEP_MINUTES) {
                $manualBlockedMinutes[$m] = $block['reason'] ?: 'Horário bloqueado';
            }
        }
    }

    // Buscar slots reservados
    $slotStmt = $pdo->prepare(
        'SELECT slot_time FROM booking_slots WHERE slot_date = :slot_date'
    );
    $slotStmt->execute([':slot_date' => $date]);
    $bookedRows = $slotStmt->fetchAll();

    $bookedMinutes = [];
    foreach ($bookedRows as $row) {
        $bookedMinutes[timeToMinutes((string) $row['slot_time'])] = true;
    }

    $nowMinute = ($date === $today) ? (((int) date('H') * 60) + (int) date('i')) : -1;
    $slots = [];

    for ($m = $rule['open']; $m < $rule['close']; $m += SLOT_STEP_MINUTES) {
        if (isMinuteInsideLunch($m, $rule)) {
            continue;
        }

        $timeLabel = minutesToTime($m);
        $period = $m < (12 * 60) ? 'morning' : 'afternoon';

        $isPast = ($date === $today && $m <= $nowMinute);
        $isBooked = isset($bookedMinutes[$m]);
        $isManualBlocked = isset($manualBlockedMinutes[$m]);

        if ($isBooked || $isManualBlocked) {
            $slots[] = [
                'time' => $timeLabel,
                'period' => $period,
                'status' => 'reserved',
                'label' => 'Reservado',
                'selectable' => false,
            ];
            continue;
        }

        if ($isPast) {
            $slots[] = [
                'time' => $timeLabel,
                'period' => $period,
                'status' => 'unavailable',
                'label' => 'Encerrado',
                'selectable' => false,
            ];
            continue;
        }

        // Verifica se a duração total do(s) serviço(s) cabe integralmente a partir de $m
        $endMinute = $m + $durationMinutes;
        $fits = ($endMinute <= $rule['close']);
        $conflictReason = '';

        if (!$fits) {
            $conflictReason = 'Tempo insuficiente antes do fechamento';
        } else {
            for ($check = $m; $check < $endMinute; $check += SLOT_STEP_MINUTES) {
                if (isMinuteInsideLunch($check, $rule)) {
                    $fits = false;
                    $conflictReason = 'Invade intervalo de almoço';
                    break;
                }
                if (isset($bookedMinutes[$check]) || isset($manualBlockedMinutes[$check])) {
                    $fits = false;
                    $conflictReason = 'Horário subsequente reservado';
                    break;
                }
            }
        }

        if (!$fits) {
            $slots[] = [
                'time' => $timeLabel,
                'period' => $period,
                'status' => 'unavailable',
                'label' => 'Indisponível',
                'reason' => $conflictReason,
                'selectable' => false,
            ];
            continue;
        }

        $slots[] = [
            'time' => $timeLabel,
            'period' => $period,
            'status' => 'available',
            'label' => 'Disponível',
            'selectable' => true,
        ];
    }

    return [
        'date' => $date,
        'closed' => false,
        'duration_minutes' => $durationMinutes,
        'slots' => $slots,
    ];
}

/**
 * Valida e calcula desconto de cupom no servidor (nunca confia em valores do cliente).
 * Regra padrão: 1 cupom por reserva (não acumulativo), desconto limitado ao subtotal elegível.
 *
 * @param array<int, array{id:int|string, name:string, price:float|string}> $services
 * @return array<string, mixed>
 */
function validateAndCalculateCoupon(PDO $pdo, string $rawCode, array $services, ?string $today = null): array
{
    $code = strtoupper(trim($rawCode));
    if ($code === '') {
        return ['ok' => false, 'error' => 'Informe um código de cupom válido.'];
    }

    $nowInput = $today ?? date('Y-m-d H:i:s');
    $nowDt = strlen($nowInput) === 10 ? ($nowInput . ' 12:00:00') : $nowInput;
    $subtotal = 0.0;
    foreach ($services as $srv) {
        $subtotal += (float) $srv['price'];
    }
    $subtotal = round($subtotal, 2);

    $stmt = $pdo->prepare(
        'SELECT id, name, coupon_code, discount_type, discount_value, starts_at, ends_at,
                is_active, activation_mode, min_order_value, rules_text
         FROM seasonal_campaigns
         WHERE UPPER(coupon_code) = :code
         LIMIT 1'
    );
    $stmt->execute([':code' => $code]);
    $campaign = $stmt->fetch();

    if (!$campaign) {
        return ['ok' => false, 'error' => 'Cupom não encontrado. Verifique a digitação do código.'];
    }

    if ((int) $campaign['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'Este cupom está desativado no momento.'];
    }

    if (($campaign['activation_mode'] ?? 'scheduled') !== 'manual') {
        if ($nowDt < (string) $campaign['starts_at']) {
            return ['ok' => false, 'error' => 'Esta campanha promocional ainda não iniciou.'];
        }

        if ($nowDt > (string) $campaign['ends_at']) {
            return ['ok' => false, 'error' => 'Este cupom está expirado.'];
        }
    }

    $minOrder = round((float) $campaign['min_order_value'], 2);
    if ($minOrder > 0 && $subtotal < $minOrder) {
        return [
            'ok' => false,
            'error' => sprintf('Este cupom exige pedido mínimo de %s.', formatPriceBrl($minOrder)),
        ];
    }

    $eligStmt = $pdo->prepare('SELECT service_id FROM campaign_services WHERE campaign_id = :cid');
    $eligStmt->execute([':cid' => (int) $campaign['id']]);
    $eligibleIds = array_map('intval', $eligStmt->fetchAll(PDO::FETCH_COLUMN));

    $discountBase = $subtotal;
    if (count($eligibleIds) > 0) {
        $eligibleSubtotal = 0.0;
        foreach ($services as $srv) {
            if (in_array((int) $srv['id'], $eligibleIds, true)) {
                $eligibleSubtotal += (float) $srv['price'];
            }
        }
        $eligibleSubtotal = round($eligibleSubtotal, 2);
        if ($eligibleSubtotal <= 0.0) {
            return ['ok' => false, 'error' => 'Este cupom não é válido para os serviços selecionados.'];
        }
        $discountBase = $eligibleSubtotal;
    }

    $discountType = (string) $campaign['discount_type'];
    $discountValue = round((float) $campaign['discount_value'], 2);

    if ($discountValue <= 0) {
        return ['ok' => false, 'error' => 'Esta campanha não possui desconto configurado para cupom.'];
    }

    if ($discountType === 'percent') {
        $clampedPercent = min(100.0, max(0.0, $discountValue));
        $discountAmount = round($discountBase * ($clampedPercent / 100.0), 2);
    } else {
        $discountAmount = round($discountValue, 2);
    }

    $discountAmount = min($discountAmount, $discountBase, $subtotal);
    $finalTotal = round(max(0.0, $subtotal - $discountAmount), 2);

    return [
        'ok' => true,
        'campaign_id' => (int) $campaign['id'],
        'campaign_name' => (string) $campaign['name'],
        'coupon_code' => (string) $campaign['coupon_code'],
        'discount_type' => $discountType,
        'discount_value' => $discountValue,
        'rules_text' => (string) ($campaign['rules_text'] ?? ''),
        'subtotal' => $subtotal,
        'discount_amount' => $discountAmount,
        'total_price' => $finalTotal,
    ];
}

/**
 * Registro central extensível dos temas sazonais (evita duplicação de lógica).
 */
function getSeasonalThemeRegistry(): array
{
    return [
        'natal' => [
            'season' => 'christmas',
            'accent' => '#9E1B2B',
            'secondary' => '#161316',
            'banner_bg' => '#161316',
            'banner_text' => '#FFFFFF',
            'badge' => 'Especial de Natal',
        ],
        'pascoa' => [
            'season' => 'easter',
            'accent' => '#2F649C',
            'secondary' => '#E07A38',
            'banner_bg' => '#244D7A',
            'banner_text' => '#FFFFFF',
            'badge' => 'Especial de Páscoa',
        ],
        'halloween' => [
            'season' => 'halloween',
            'accent' => '#D96B27',
            'secondary' => '#D4AF37',
            'banner_bg' => '#161119',
            'banner_text' => '#FAF4EC',
            'badge' => 'Edição Halloween',
        ],
        'festa_junina' => [
            'season' => 'june',
            'accent' => '#B44D2B',
            'secondary' => '#D49A3A',
            'banner_bg' => '#8E3920',
            'banner_text' => '#FFF8EE',
            'badge' => 'Arraiá de Beleza',
        ],
        'custom' => [
            'season' => 'custom',
            'accent' => '#7B4B8A',
            'secondary' => '#C77892',
            'banner_bg' => '#5C3469',
            'banner_text' => '#FFFFFF',
            'badge' => 'Campanha Especial',
        ],
    ];
}

/**
 * Resolve o estado determinístico de uma campanha no momento atual (America/Sao_Paulo).
 */
function computeCampaignLifecycleState(array $row, ?string $now = null): string
{
    if ((int) ($row['is_active'] ?? 0) !== 1) {
        return 'inactive';
    }

    if (($row['activation_mode'] ?? 'scheduled') === 'manual') {
        return 'active_now';
    }

    $now = $now ?? date('Y-m-d H:i:s');
    $effStart = (string) ($row['theme_starts_at'] ?: $row['starts_at']);
    $effEnd = (string) ($row['theme_ends_at'] ?: $row['ends_at']);

    if ($now < $effStart) {
        return 'scheduled_future';
    }
    if ($now > $effEnd) {
        return 'expired';
    }
    return 'active_now';
}

/**
 * Verifica se há conflito de período/ativação entre campanhas visuais ativas (regra determinística: sem sobreposição).
 */
function findConflictingVisualCampaign(
    PDO $pdo,
    ?int $excludeId,
    string $activationMode,
    string $effStart,
    string $effEnd
): ?array {
    $sql = 'SELECT id, name, activation_mode, starts_at, ends_at, theme_starts_at, theme_ends_at
            FROM seasonal_campaigns
            WHERE is_active = 1
              AND seasonal_theme <> "default"';
    $params = [];
    if ($excludeId !== null && $excludeId > 0) {
        $sql .= ' AND id <> :exclude_id';
        $params[':exclude_id'] = $excludeId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $now = date('Y-m-d H:i:s');

    foreach ($stmt->fetchAll() as $other) {
        $otherMode = (string) ($other['activation_mode'] ?? 'scheduled');
        $otherStart = (string) ($other['theme_starts_at'] ?: $other['starts_at']);
        $otherEnd = (string) ($other['theme_ends_at'] ?: $other['ends_at']);

        if ($activationMode === 'manual') {
            if ($otherMode === 'manual' || ($now >= $otherStart && $now <= $otherEnd)) {
                return $other;
            }
            continue;
        }

        if ($otherMode === 'manual') {
            if ($now >= $effStart && $now <= $effEnd) {
                return $other;
            }
            continue;
        }

        if ($effStart <= $otherEnd && $effEnd >= $otherStart) {
            return $other;
        }
    }

    return null;
}

/**
 * Retorna a campanha sazonal visualmente ativa para a data/hora informada (ou modo prévia administrativa).
 */
function getActiveSeasonalTheme(PDO $pdo, ?string $nowInput = null, ?int $previewCampaignId = null): ?array
{
    $nowRaw = $nowInput ?? date('Y-m-d H:i:s');
    $nowDt = strlen($nowRaw) === 10 ? ($nowRaw . ' 12:00:00') : $nowRaw;

    try {
        if ($previewCampaignId !== null && $previewCampaignId > 0) {
            $stmt = $pdo->prepare(
                'SELECT id, name, coupon_code, seasonal_theme, banner_text, activation_mode,
                        theme_accent_color, theme_secondary_color, theme_banner_bg, theme_banner_text_color,
                        card_decorations_enabled, decoration_density, animations_enabled, animation_intensity,
                        COALESCE(theme_starts_at, starts_at) AS active_from,
                        COALESCE(theme_ends_at, ends_at) AS active_until
                 FROM seasonal_campaigns
                 WHERE id = :id
                   AND seasonal_theme <> "default"
                 LIMIT 1'
            );
            $stmt->execute([':id' => $previewCampaignId]);
            $row = $stmt->fetch();
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, name, coupon_code, seasonal_theme, banner_text, activation_mode,
                        theme_accent_color, theme_secondary_color, theme_banner_bg, theme_banner_text_color,
                        card_decorations_enabled, decoration_density, animations_enabled, animation_intensity,
                        COALESCE(theme_starts_at, starts_at) AS active_from,
                        COALESCE(theme_ends_at, ends_at) AS active_until
                 FROM seasonal_campaigns
                 WHERE is_active = 1
                   AND seasonal_theme <> "default"
                   AND (
                     activation_mode = "manual"
                     OR :now_dt BETWEEN COALESCE(theme_starts_at, starts_at) AND COALESCE(theme_ends_at, ends_at)
                   )
                 ORDER BY (activation_mode = "manual") DESC, id ASC
                 LIMIT 1'
            );
            $stmt->execute([':now_dt' => $nowDt]);
            $row = $stmt->fetch();
        }
    } catch (Throwable $e) {
        return null;
    }

    if (!$row) {
        return null;
    }

    $registry = getSeasonalThemeRegistry();
    $themeKey = (string) $row['seasonal_theme'];
    $base = $registry[$themeKey] ?? $registry['custom'];

    $cardDecorEnabled = (int) ($row['card_decorations_enabled'] ?? 1) === 1;
    $decorDensity = (string) ($row['decoration_density'] ?? 'standard');
    if (!$cardDecorEnabled || !in_array($decorDensity, ['off', 'low', 'standard'], true)) {
        $decorDensity = 'off';
    }

    $animsEnabled = (int) ($row['animations_enabled'] ?? 1) === 1;
    $animIntensity = (string) ($row['animation_intensity'] ?? 'standard');
    if (!$animsEnabled || !in_array($animIntensity, ['off', 'low', 'standard'], true)) {
        $animIntensity = 'off';
    }

    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'coupon_code' => $row['coupon_code'] ? (string) $row['coupon_code'] : null,
        'theme' => $themeKey,
        'season' => $base['season'],
        'badge' => $base['badge'],
        'banner_text' => (string) ($row['banner_text'] ?: $row['name']),
        'accent_color' => isValidHexColor($row['theme_accent_color']) ? (string) $row['theme_accent_color'] : $base['accent'],
        'secondary_color' => isValidHexColor($row['theme_secondary_color']) ? (string) $row['theme_secondary_color'] : $base['secondary'],
        'banner_bg' => isValidHexColor($row['theme_banner_bg']) ? (string) $row['theme_banner_bg'] : $base['banner_bg'],
        'banner_text_color' => isValidHexColor($row['theme_banner_text_color']) ? (string) $row['theme_banner_text_color'] : $base['banner_text'],
        'card_decorations_enabled' => $cardDecorEnabled && $decorDensity !== 'off',
        'decoration_density' => $decorDensity,
        'animations_enabled' => $animsEnabled && $animIntensity !== 'off',
        'animation_intensity' => $animIntensity,
        'is_preview' => ($previewCampaignId !== null && $previewCampaignId > 0),
    ];
}

function writeBookingAuditLog(PDO $pdo, int $bookingId, string $action, string $details, string $adminUsername): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO booking_audit_logs (booking_id, action, details, admin_username)
         VALUES (:booking_id, :action, :details, :admin_username)'
    );
    $stmt->execute([
        ':booking_id' => $bookingId,
        ':action' => mb_substr($action, 0, 40),
        ':details' => $details !== '' ? $details : null,
        ':admin_username' => mb_substr($adminUsername, 0, 80),
    ]);
}
