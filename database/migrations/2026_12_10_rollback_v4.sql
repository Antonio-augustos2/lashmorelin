-- ============================================================================
-- Reversão da Migração v4 — Pagamentos Híbridos (apenas estrutura adicional)
-- ============================================================================

USE helena_morelin;

DROP TABLE IF EXISTS payment_events;
DROP TABLE IF EXISTS payments;

ALTER TABLE bookings
  DROP INDEX IF EXISTS idx_bookings_awaiting_expires,
  DROP COLUMN IF EXISTS access_token_hash,
  DROP COLUMN IF EXISTS expires_at,
  DROP COLUMN IF EXISTS confirmed_at,
  DROP COLUMN IF EXISTS cancelled_reason,
  DROP COLUMN IF EXISTS payment_modality,
  MODIFY COLUMN payment_status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
  MODIFY COLUMN status ENUM('confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'confirmed';
