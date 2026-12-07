-- ============================================================================
-- Migração Incremental v2 (Não Destrutiva) — Helena Morelin
-- Compatível com MySQL 8+ e MariaDB 10.4+
-- ============================================================================

USE helena_morelin;

ALTER TABLE bookings
  MODIFY COLUMN status ENUM('confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'confirmed',
  ADD COLUMN subtotal_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER total_duration_minutes,
  ADD COLUMN discount_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER subtotal_price,
  ADD COLUMN coupon_id INT UNSIGNED NULL AFTER total_price,
  ADD COLUMN coupon_code VARCHAR(40) NULL AFTER coupon_id,
  ADD COLUMN coupon_campaign_name VARCHAR(150) NULL AFTER coupon_code,
  ADD COLUMN coupon_discount_type ENUM('percent', 'fixed') NULL AFTER coupon_campaign_name,
  ADD COLUMN coupon_discount_value DECIMAL(10, 2) NULL AFTER coupon_discount_type,
  ADD COLUMN payment_status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending' AFTER notes,
  ADD COLUMN amount_paid DECIMAL(10, 2) NULL AFTER payment_status,
  ADD COLUMN payment_method VARCHAR(60) NULL AFTER amount_paid,
  ADD COLUMN payment_notes VARCHAR(255) NULL AFTER payment_method,
  ADD COLUMN paid_at DATETIME NULL AFTER payment_notes,
  ADD COLUMN completed_at DATETIME NULL AFTER paid_at,
  ADD COLUMN reactivated_at DATETIME NULL AFTER cancelled_at;

UPDATE bookings
SET subtotal_price = total_price
WHERE subtotal_price = 0.00 AND total_price > 0.00;

CREATE TABLE IF NOT EXISTS booking_audit_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  details TEXT NULL,
  admin_username VARCHAR(80) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_booking (booking_id),
  CONSTRAINT fk_audit_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campaign_services (
  campaign_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (campaign_id, service_id),
  CONSTRAINT fk_cs_campaign FOREIGN KEY (campaign_id) REFERENCES seasonal_campaigns(id) ON DELETE CASCADE,
  CONSTRAINT fk_cs_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

