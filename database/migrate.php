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

function indexExists(PDO $pdo, string $dbName, string $table, string $indexName): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl AND INDEX_NAME = :idx'
    );
    $stmt->execute([':db' => $dbName, ':tbl' => $table, ':idx' => $indexName]);
    return (int) $stmt->fetchColumn() > 0;
}

echo "Aplicando migração incremental v4 (pagamentos híbridos, Pix Efí e auditoria)...\n";

$pdo->exec("ALTER TABLE bookings MODIFY COLUMN status ENUM('awaiting_payment', 'confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'confirmed'");
$pdo->exec("ALTER TABLE bookings MODIFY COLUMN payment_status ENUM('pending', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending'");

$bookingColumnsV4 = [
    'payment_modality' => "ALTER TABLE bookings ADD COLUMN payment_modality ENUM('in_person', 'online') NOT NULL DEFAULT 'in_person' AFTER notes",
    'cancelled_reason' => "ALTER TABLE bookings ADD COLUMN cancelled_reason VARCHAR(60) NULL AFTER cancelled_at",
    'confirmed_at' => "ALTER TABLE bookings ADD COLUMN confirmed_at DATETIME NULL AFTER reactivated_at",
    'expires_at' => "ALTER TABLE bookings ADD COLUMN expires_at DATETIME NULL AFTER confirmed_at",
    'access_token_hash' => "ALTER TABLE bookings ADD COLUMN access_token_hash CHAR(64) NULL AFTER expires_at",
];

foreach ($bookingColumnsV4 as $col => $sql) {
    if (!columnExists($pdo, $dbName, 'bookings', $col)) {
        $pdo->exec($sql);
        echo "  + Coluna bookings.{$col} adicionada.\n";
    } else {
        echo "  = Coluna bookings.{$col} já existe.\n";
    }
}

if (!indexExists($pdo, $dbName, 'bookings', 'idx_bookings_awaiting_expires')) {
    $pdo->exec("ALTER TABLE bookings ADD INDEX idx_bookings_awaiting_expires (status, expires_at)");
    echo "  + Índice bookings.idx_bookings_awaiting_expires adicionado.\n";
}

$confirmedBackfill = $pdo->exec("UPDATE bookings SET confirmed_at = created_at WHERE status IN ('confirmed', 'completed') AND confirmed_at IS NULL");
echo "  + Backfill de confirmed_at em {$confirmedBackfill} registro(s).\n";

$pdo->exec("
CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  modality ENUM('in_person', 'online') NOT NULL DEFAULT 'in_person',
  payment_method ENUM('pix', 'credit_card', 'debit_card', 'cash') NOT NULL,
  provider VARCHAR(40) NOT NULL DEFAULT 'manual',
  txid VARCHAR(64) NULL UNIQUE,
  loc_id BIGINT UNSIGNED NULL,
  end_to_end_id VARCHAR(64) NULL UNIQUE,
  amount DECIMAL(10, 2) NOT NULL,
  amount_paid DECIMAL(10, 2) NULL,
  status ENUM('pending', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending',
  qr_code_text TEXT NULL,
  qr_code_image MEDIUMTEXT NULL,
  provider_status VARCHAR(60) NULL,
  expires_at DATETIME NULL,
  paid_at DATETIME NULL,
  refund_id VARCHAR(64) NULL,
  refund_status VARCHAR(40) NULL,
  refunded_at DATETIME NULL,
  confirmed_by_admin_id INT UNSIGNED NULL,
  confirmed_by_username VARCHAR(80) NULL,
  confirmation_source ENUM('manual_admin', 'webhook', 'admin_reconcile', 'admin_exceptional', 'system') NULL,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_payments_booking_status (booking_id, status),
  INDEX idx_payments_status_expires (status, expires_at),
  CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "  = Tabela payments verificada/criada.\n";

$pdo->exec("
CREATE TABLE IF NOT EXISTS payment_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id INT UNSIGNED NULL,
  booking_id INT UNSIGNED NULL,
  event_type VARCHAR(60) NOT NULL,
  previous_status VARCHAR(30) NULL,
  new_status VARCHAR(30) NULL,
  source ENUM('webhook', 'admin', 'system') NOT NULL,
  actor_username VARCHAR(80) NULL,
  external_event_id VARCHAR(120) NULL UNIQUE,
  txid_ref VARCHAR(64) NULL,
  e2eid_ref VARCHAR(64) NULL,
  amount_ref DECIMAL(10, 2) NULL,
  details TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pe_payment (payment_id),
  INDEX idx_pe_booking (booking_id),
  INDEX idx_pe_created (created_at),
  CONSTRAINT fk_pe_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE,
  CONSTRAINT fk_pe_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "  = Tabela payment_events verificada/criada.\n";

$paymentsBackfill = $pdo->exec("
INSERT INTO payments (
  booking_id, modality, payment_method, provider, amount, amount_paid,
  status, paid_at, confirmation_source, notes, created_at
)
SELECT
  b.id,
  'in_person',
  CASE
    WHEN LOWER(COALESCE(b.payment_method, '')) LIKE '%crédito%' OR LOWER(COALESCE(b.payment_method, '')) LIKE '%credito%' THEN 'credit_card'
    WHEN LOWER(COALESCE(b.payment_method, '')) LIKE '%débito%' OR LOWER(COALESCE(b.payment_method, '')) LIKE '%debito%' THEN 'debit_card'
    WHEN LOWER(COALESCE(b.payment_method, '')) LIKE '%dinheiro%' THEN 'cash'
    ELSE 'pix'
  END,
  'manual',
  b.total_price,
  b.amount_paid,
  CASE
    WHEN b.payment_status = 'paid' THEN 'paid'
    WHEN b.status = 'cancelled' THEN 'cancelled'
    ELSE 'pending'
  END,
  b.paid_at,
  IF(b.payment_status = 'paid', 'manual_admin', NULL),
  b.payment_notes,
  b.created_at
FROM bookings b
WHERE NOT EXISTS (
  SELECT 1 FROM payments p WHERE p.booking_id = b.id
)
");
echo "  + Backfill de payments em {$paymentsBackfill} registro(s).\n";

echo "Aplicando migração incremental v5 (sinal obrigatório 20% + saldo 80% + pagamentos parciais)...\n";

$pdo->exec("ALTER TABLE bookings MODIFY COLUMN payment_modality ENUM('in_person', 'online') NOT NULL DEFAULT 'online'");
$pdo->exec("ALTER TABLE bookings MODIFY COLUMN payment_status ENUM('pending', 'partial', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending'");

$bookingColumnsV5 = [
    'deposit_percent' => "ALTER TABLE bookings ADD COLUMN deposit_percent DECIMAL(5, 2) NOT NULL DEFAULT 20.00 AFTER total_price",
    'deposit_amount' => "ALTER TABLE bookings ADD COLUMN deposit_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER deposit_percent",
    'remaining_amount' => "ALTER TABLE bookings ADD COLUMN remaining_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER deposit_amount",
    'deposit_status' => "ALTER TABLE bookings ADD COLUMN deposit_status ENUM('pending', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending' AFTER payment_modality",
    'deposit_paid_at' => "ALTER TABLE bookings ADD COLUMN deposit_paid_at DATETIME NULL AFTER deposit_status",
    'balance_status' => "ALTER TABLE bookings ADD COLUMN balance_status ENUM('pending', 'partial', 'paid', 'cancelled') NOT NULL DEFAULT 'pending' AFTER deposit_paid_at",
    'balance_paid_amount' => "ALTER TABLE bookings ADD COLUMN balance_paid_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER balance_status",
    'balance_paid_at' => "ALTER TABLE bookings ADD COLUMN balance_paid_at DATETIME NULL AFTER balance_paid_amount",
    'no_refund_acknowledged' => "ALTER TABLE bookings ADD COLUMN no_refund_acknowledged TINYINT(1) NOT NULL DEFAULT 0 AFTER access_token_hash",
    'no_refund_acknowledged_at' => "ALTER TABLE bookings ADD COLUMN no_refund_acknowledged_at DATETIME NULL AFTER no_refund_acknowledged",
];

foreach ($bookingColumnsV5 as $col => $sql) {
    if (!columnExists($pdo, $dbName, 'bookings', $col)) {
        $pdo->exec($sql);
        echo "  + Coluna bookings.{$col} adicionada.\n";
    } else {
        echo "  = Coluna bookings.{$col} já existe.\n";
    }
}

$paymentColumnsV5 = [
    'payment_role' => "ALTER TABLE payments ADD COLUMN payment_role ENUM('deposit', 'balance') NOT NULL DEFAULT 'deposit' AFTER booking_id",
    'transaction_ref' => "ALTER TABLE payments ADD COLUMN transaction_ref VARCHAR(120) NULL AFTER end_to_end_id",
];

foreach ($paymentColumnsV5 as $col => $sql) {
    if (!columnExists($pdo, $dbName, 'payments', $col)) {
        $pdo->exec($sql);
        echo "  + Coluna payments.{$col} adicionada.\n";
    } else {
        echo "  = Coluna payments.{$col} já existe.\n";
    }
}

if (!indexExists($pdo, $dbName, 'payments', 'idx_payments_booking_role_status')) {
    $pdo->exec("ALTER TABLE payments ADD INDEX idx_payments_booking_role_status (booking_id, payment_role, status)");
    echo "  + Índice payments.idx_payments_booking_role_status adicionado.\n";
}

$pdo->exec("
UPDATE bookings
SET deposit_percent = 20.00,
    deposit_amount = ROUND(total_price * 0.20, 2),
    remaining_amount = ROUND(total_price - ROUND(total_price * 0.20, 2), 2)
WHERE deposit_amount = 0.00 AND total_price > 0.00
");

$pdo->exec("
UPDATE bookings
SET deposit_status = 'paid',
    deposit_paid_at = COALESCE(paid_at, created_at),
    balance_status = 'paid',
    balance_paid_amount = remaining_amount,
    balance_paid_at = COALESCE(paid_at, created_at)
WHERE payment_status = 'paid' AND deposit_status = 'pending' AND balance_status = 'pending'
");

$pdo->exec("
UPDATE bookings
SET deposit_status = 'cancelled',
    balance_status = 'cancelled'
WHERE status = 'cancelled' AND deposit_status = 'pending'
");

$pdo->exec("
UPDATE payments
SET payment_role = CASE
  WHEN modality = 'in_person' THEN 'balance'
  ELSE 'deposit'
END
");

echo "Migração incremental concluída com sucesso!\n";

