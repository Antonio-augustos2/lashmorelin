-- ============================================================================
-- Reversão da Migração v3 — Temas Sazonais
-- ============================================================================

USE helena_morelin;

ALTER TABLE seasonal_campaigns
  DROP COLUMN IF EXISTS animation_intensity,
  DROP COLUMN IF EXISTS animations_enabled,
  DROP COLUMN IF EXISTS decoration_density,
  DROP COLUMN IF EXISTS card_decorations_enabled,
  DROP COLUMN IF EXISTS activation_mode,
  MODIFY COLUMN starts_at DATE NOT NULL,
  MODIFY COLUMN ends_at DATE NOT NULL,
  MODIFY COLUMN theme_starts_at DATE NULL,
  MODIFY COLUMN theme_ends_at DATE NULL;
