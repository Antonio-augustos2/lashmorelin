<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execução permitida apenas via CLI.');
}

require_once __DIR__ . '/../config/database.php';

$pdo = getDb();
$dbName = DB_NAME;

function columnExists(PDO $pdo, string $dbName, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl AND COLUMN_NAME = :col'
    );
    $stmt->execute([':db' => $dbName, ':tbl' => $table, ':col' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

echo "Iniciando migração incremental v2 em '{$dbName}'...\n";

$pdo->exec("ALTER TABLE bookings MODIFY COLUMN status ENUM('confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'confirmed'");

$bookingColumns = [
    'subtotal_price' => "ALTER TABLE bookings ADD COLUMN subtotal_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER total_duration_minutes",
    'discount_amount' => "ALTER TABLE bookings ADD COLUMN discount_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER subtotal_price",
    'coupon_id' => "ALTER TABLE bookings ADD COLUMN coupon_id INT UNSIGNED NULL AFTER total_price",
    'coupon_code' => "ALTER TABLE bookings ADD COLUMN coupon_code VARCHAR(40) NULL AFTER coupon_id",
    'coupon_campaign_name' => "ALTER TABLE bookings ADD COLUMN coupon_campaign_name VARCHAR(150) NULL AFTER coupon_code",
    'coupon_discount_type' => "ALTER TABLE bookings ADD COLUMN coupon_discount_type ENUM('percent', 'fixed') NULL AFTER coupon_campaign_name",
    'coupon_discount_value' => "ALTER TABLE bookings ADD COLUMN coupon_discount_value DECIMAL(10, 2) NULL AFTER coupon_discount_type",
    'payment_status' => "ALTER TABLE bookings ADD COLUMN payment_status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending' AFTER notes",
    'amount_paid' => "ALTER TABLE bookings ADD COLUMN amount_paid DECIMAL(10, 2) NULL AFTER payment_status",
    'payment_method' => "ALTER TABLE bookings ADD COLUMN payment_method VARCHAR(60) NULL AFTER amount_paid",
    'payment_notes' => "ALTER TABLE bookings ADD COLUMN payment_notes VARCHAR(255) NULL AFTER payment_method",
    'paid_at' => "ALTER TABLE bookings ADD COLUMN paid_at DATETIME NULL AFTER payment_notes",
    'completed_at' => "ALTER TABLE bookings ADD COLUMN completed_at DATETIME NULL AFTER paid_at",
    'reactivated_at' => "ALTER TABLE bookings ADD COLUMN reactivated_at DATETIME NULL AFTER cancelled_at",
];

foreach ($bookingColumns as $col => $sql) {
    if (!columnExists($pdo, $dbName, 'bookings', $col)) {
        $pdo->exec($sql);
        echo "  + Coluna bookings.{$col} adicionada.\n";
    } else {
        echo "  = Coluna bookings.{$col} já existe.\n";
    }
}

$updated = $pdo->exec('UPDATE bookings SET subtotal_price = total_price WHERE subtotal_price = 0.00 AND total_price > 0.00');
echo "  + Backfill de subtotal_price em {$updated} registro(s).\n";

$pdo->exec("
CREATE TABLE IF NOT EXISTS booking_audit_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  details TEXT NULL,
  admin_username VARCHAR(80) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_booking (booking_id),
  CONSTRAINT fk_audit_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS portfolio_testimonials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portfolio_key VARCHAR(80) NOT NULL,
  portfolio_title VARCHAR(150) NOT NULL,
  service_id INT UNSIGNED NULL,
  client_display_name VARCHAR(100) NULL,
  consent_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  quote_text TEXT NOT NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 0,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_testimonials_pub_key (is_published, portfolio_key),
  CONSTRAINT fk_testimonial_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS seasonal_campaigns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  coupon_code VARCHAR(40) NULL UNIQUE,
  discount_type ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
  discount_value DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  starts_at DATE NOT NULL,
  ends_at DATE NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  min_order_value DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  rules_text TEXT NULL,
  seasonal_theme ENUM('default', 'natal', 'pascoa', 'halloween', 'festa_junina', 'custom') NOT NULL DEFAULT 'default',
  banner_text VARCHAR(255) NULL,
  theme_accent_color VARCHAR(20) NULL,
  theme_secondary_color VARCHAR(20) NULL,
  theme_banner_bg VARCHAR(20) NULL,
  theme_banner_text_color VARCHAR(20) NULL,
  theme_starts_at DATE NULL,
  theme_ends_at DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_campaigns_active_dates (is_active, starts_at, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS campaign_services (
  campaign_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (campaign_id, service_id),
  CONSTRAINT fk_cs_campaign FOREIGN KEY (campaign_id) REFERENCES seasonal_campaigns(id) ON DELETE CASCADE,
  CONSTRAINT fk_cs_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS notification_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NULL,
  event_type VARCHAR(40) NOT NULL,
  idempotency_key VARCHAR(120) NOT NULL UNIQUE,
  recipient_email VARCHAR(190) NOT NULL,
  status ENUM('sent', 'skipped', 'failed') NOT NULL,
  error_message VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notif_booking (booking_id),
  CONSTRAINT fk_notif_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

echo "Aplicando migração incremental v3 (temas sazonais e controles)...\n";

$pdo->exec("
ALTER TABLE seasonal_campaigns
  MODIFY COLUMN starts_at DATETIME NOT NULL,
  MODIFY COLUMN ends_at DATETIME NOT NULL,
  MODIFY COLUMN theme_starts_at DATETIME NULL,
  MODIFY COLUMN theme_ends_at DATETIME NULL
");

$campaignColumnsV3 = [
    'activation_mode' => "ALTER TABLE seasonal_campaigns ADD COLUMN activation_mode ENUM('scheduled', 'manual') NOT NULL DEFAULT 'scheduled' AFTER is_active",
    'card_decorations_enabled' => "ALTER TABLE seasonal_campaigns ADD COLUMN card_decorations_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER theme_ends_at",
    'decoration_density' => "ALTER TABLE seasonal_campaigns ADD COLUMN decoration_density ENUM('off', 'low', 'standard') NOT NULL DEFAULT 'standard' AFTER card_decorations_enabled",
    'animations_enabled' => "ALTER TABLE seasonal_campaigns ADD COLUMN animations_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER decoration_density",
    'animation_intensity' => "ALTER TABLE seasonal_campaigns ADD COLUMN animation_intensity ENUM('off', 'low', 'standard') NOT NULL DEFAULT 'standard' AFTER animations_enabled",
];

foreach ($campaignColumnsV3 as $col => $sql) {
    if (!columnExists($pdo, $dbName, 'seasonal_campaigns', $col)) {
        $pdo->exec($sql);
        echo "  + Coluna seasonal_campaigns.{$col} adicionada.\n";
    } else {
        echo "  = Coluna seasonal_campaigns.{$col} já existe.\n";
    }
}

$pdo->exec("UPDATE seasonal_campaigns SET ends_at = CONCAT(DATE(ends_at), ' 23:59:59') WHERE TIME(ends_at) = '00:00:00'");
$pdo->exec("UPDATE seasonal_campaigns SET theme_ends_at = CONCAT(DATE(theme_ends_at), ' 23:59:59') WHERE theme_ends_at IS NOT NULL AND TIME(theme_ends_at) = '00:00:00'");

echo "Migração incremental concluída com sucesso!\n";

