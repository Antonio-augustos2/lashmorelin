-- ============================================================================
-- Reversão da Migração v2 — Helena Morelin
-- Preserva a tabela bookings e seus registros originais.
-- ============================================================================

USE helena_morelin;

DROP TABLE IF EXISTS notification_logs;
DROP TABLE IF EXISTS campaign_services;
DROP TABLE IF EXISTS seasonal_campaigns;
DROP TABLE IF EXISTS portfolio_testimonials;
DROP TABLE IF EXISTS booking_audit_logs;

UPDATE bookings SET status = 'confirmed' WHERE status = 'completed';

ALTER TABLE bookings
  MODIFY COLUMN status ENUM('confirmed', 'cancelled') NOT NULL DEFAULT 'confirmed',
  DROP COLUMN IF EXISTS reactivated_at,
  DROP COLUMN IF EXISTS completed_at,
  DROP COLUMN IF EXISTS paid_at,
  DROP COLUMN IF EXISTS payment_notes,
  DROP COLUMN IF EXISTS payment_method,
  DROP COLUMN IF EXISTS amount_paid,
  DROP COLUMN IF EXISTS payment_status,
  DROP COLUMN IF EXISTS coupon_discount_value,
  DROP COLUMN IF EXISTS coupon_discount_type,
  DROP COLUMN IF EXISTS coupon_campaign_name,
  DROP COLUMN IF EXISTS coupon_code,
  DROP COLUMN IF EXISTS coupon_id,
  DROP COLUMN IF EXISTS discount_amount,
  DROP COLUMN IF EXISTS subtotal_price;

