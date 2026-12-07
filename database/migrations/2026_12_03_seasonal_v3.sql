-- ============================================================================
-- Migração Incremental v3 (Não Destrutiva) — Temas Sazonais & Controles
-- Compatível com MySQL 8+ e MariaDB 10.4+
-- ============================================================================

USE helena_morelin;

ALTER TABLE seasonal_campaigns
  MODIFY COLUMN starts_at DATETIME NOT NULL,
  MODIFY COLUMN ends_at DATETIME NOT NULL,
  MODIFY COLUMN theme_starts_at DATETIME NULL,
  MODIFY COLUMN theme_ends_at DATETIME NULL,
  ADD COLUMN activation_mode ENUM('scheduled', 'manual') NOT NULL DEFAULT 'scheduled' AFTER is_active,
  ADD COLUMN card_decorations_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER theme_ends_at,
  ADD COLUMN decoration_density ENUM('off', 'low', 'standard') NOT NULL DEFAULT 'standard' AFTER card_decorations_enabled,
  ADD COLUMN animations_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER decoration_density,
  ADD COLUMN animation_intensity ENUM('off', 'low', 'standard') NOT NULL DEFAULT 'standard' AFTER animations_enabled;

UPDATE seasonal_campaigns
SET ends_at = CONCAT(DATE(ends_at), ' 23:59:59')
WHERE TIME(ends_at) = '00:00:00';

UPDATE seasonal_campaigns
SET theme_ends_at = CONCAT(DATE(theme_ends_at), ' 23:59:59')
WHERE theme_ends_at IS NOT NULL AND TIME(theme_ends_at) = '00:00:00';
