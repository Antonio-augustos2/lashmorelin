<?php

declare(strict_types=1);

/**
 * Carrega variáveis do arquivo .env (quando existir) e define constantes globais da aplicação.
 */
function loadEnvFile(string $envPath): void
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $separatorPos = strpos($trimmed, '=');
        if ($separatorPos === false) {
            continue;
        }

        $key = trim(substr($trimmed, 0, $separatorPos));
        $value = trim(substr($trimmed, $separatorPos + 1));

        if ($key === '') {
            continue;
        }

        $len = strlen($value);
        if ($len >= 2 && (($value[0] === '"' && $value[$len - 1] === '"') || ($value[0] === "'" && $value[$len - 1] === "'"))) {
            $value = substr($value, 1, -1);
        }

        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv("{$key}={$value}");
        }
    }
}

function envValue(string $key, string $default = ''): string
{
    $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($val === false || $val === null || $val === '') {
        return $default;
    }
    return (string) $val;
}

loadEnvFile(dirname(__DIR__) . '/.env');

date_default_timezone_set(envValue('APP_TIMEZONE', 'America/Sao_Paulo'));

define('APP_NAME', envValue('APP_NAME', 'Helena Morelin | Lash & Estética do Olhar'));
define('APP_ENV', envValue('APP_ENV', 'production'));
define('HELENA_WHATSAPP', preg_replace('/\D+/', '', envValue('HELENA_WHATSAPP', '5514999999999')) ?: '5514999999999');
define('STUDIO_ADDRESS', envValue('STUDIO_ADDRESS', 'Rua Manoel Vieira Júnior, 922 - Jardim Europa, Ourinhos - SP'));
define('BRAND_LOGO_PATH', envValue('BRAND_LOGO_PATH', 'assets/images/logo.jpeg'));

$defaultMapsEmbed = 'https://maps.google.com/maps?q=' . rawurlencode(STUDIO_ADDRESS) . '&t=&z=16&ie=UTF8&iwloc=&output=embed';
$defaultMapsLink = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(STUDIO_ADDRESS);
define('GOOGLE_MAPS_EMBED_URL', envValue('GOOGLE_MAPS_EMBED_URL', $defaultMapsEmbed));
define('GOOGLE_MAPS_LINK_URL', envValue('GOOGLE_MAPS_LINK_URL', $defaultMapsLink));

define('DB_HOST', envValue('DB_HOST', '127.0.0.1'));
define('DB_PORT', envValue('DB_PORT', '3306'));
define('DB_NAME', envValue('DB_NAME', 'helena_morelin'));
define('DB_USER', envValue('DB_USER', 'root'));
define('DB_PASS', envValue('DB_PASS', ''));

define('ADMIN_DEFAULT_USER', envValue('ADMIN_USERNAME', 'helena'));
define('ADMIN_DEFAULT_DISPLAY_NAME', envValue('ADMIN_DISPLAY_NAME', 'Helena Morelin'));
define('ADMIN_DEFAULT_PASSWORD', envValue('ADMIN_PASSWORD', 'helena@2026'));

// Gmail API OAuth2
define('GMAIL_CLIENT_ID', envValue('GMAIL_CLIENT_ID', ''));
define('GMAIL_CLIENT_SECRET', envValue('GMAIL_CLIENT_SECRET', ''));
define('GMAIL_REFRESH_TOKEN', envValue('GMAIL_REFRESH_TOKEN', ''));
define('GMAIL_REDIRECT_URI', envValue('GMAIL_REDIRECT_URI', ''));
define('GMAIL_SENDER_EMAIL', envValue('GMAIL_SENDER_EMAIL', ''));
define('HELENA_NOTIFICATION_EMAIL', envValue('HELENA_NOTIFICATION_EMAIL', envValue('GMAIL_SENDER_EMAIL', '')));

// Efí Bank API Pix (Pagamentos Antecipados)
$efiEnvRaw = strtolower(envValue('EFI_ENV', 'homologation'));
define('EFI_ENV', in_array($efiEnvRaw, ['production', 'prod'], true) ? 'production' : 'homologation');
define('EFI_CLIENT_ID', envValue('EFI_CLIENT_ID', ''));
define('EFI_CLIENT_SECRET', envValue('EFI_CLIENT_SECRET', ''));
define('EFI_PIX_KEY', envValue('EFI_PIX_KEY', ''));
define('EFI_CERT_PATH', envValue('EFI_CERT_PATH', ''));
define('EFI_KEY_PATH', envValue('EFI_KEY_PATH', ''));
define('EFI_CERT_PASSWORD', envValue('EFI_CERT_PASSWORD', ''));
define('EFI_CA_BUNDLE_PATH', envValue('EFI_CA_BUNDLE_PATH', ''));
define('EFI_PIX_EXPIRATION_MINUTES', max(5, min(1440, (int) envValue('EFI_PIX_EXPIRATION_MINUTES', '15'))));
define('EFI_WEBHOOK_SKIP_MTLS', strtolower(envValue('EFI_WEBHOOK_SKIP_MTLS', 'true')) !== 'false');
define('EFI_WEBHOOK_HMAC_SECRET', envValue('EFI_WEBHOOK_HMAC_SECRET', ''));
define('EFI_WEBHOOK_ALLOWED_IPS', envValue('EFI_WEBHOOK_ALLOWED_IPS', ''));
define('EFI_HTTP_TIMEOUT_SECONDS', max(5, min(30, (int) envValue('EFI_HTTP_TIMEOUT_SECONDS', '12'))));

// Regras de expediente (em minutos a partir de 00:00 e passo de 30 minutos)
define('SLOT_STEP_MINUTES', 30);
