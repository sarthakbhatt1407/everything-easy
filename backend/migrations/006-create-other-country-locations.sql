-- Create a dedicated table for service locations outside India.
-- This mirrors the current `locations` table so the existing admin/editor flow can be reused safely.

CREATE TABLE IF NOT EXISTS `other_country_locations` LIKE `locations`;
