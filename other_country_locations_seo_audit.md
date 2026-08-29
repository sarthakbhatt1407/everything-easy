# Other Country Locations SEO Audit

- Source file: `other_country_locations.sql`
- Audit date: 2026-08-28
- Table count: 1
- Table name: `other_country_locations`
- Column count: 36
- Record count: 20926
- Unique state or territory codes: 52
- Existing strong fields: `id`, `location_name`, `city_name`, `state`, `country`, `slug`, `meta_title`, `h1_title`, `robots`, `status`, timestamps, coordinates where present
- Important SEO/content fields currently empty across the dump: `meta_description`, `meta_keyword`, `page_title`, `short_description`, `content`, `og_title`, `og_description`, `og_image`, `canonical_url`, `schema_type`, `schema_json`, `faq_json`, `area_served`, `image_alt`
- Existing content quality note: the `country` column is populated with full state or territory names and is useful as a human-readable region label in this dump
- Preservation rule used in generated SQL: each update uses `IF(column IS NULL OR TRIM(column) = '', new_value, column)` so existing non-empty SEO content is never overwritten

## Columns

`id`, `location_name`, `city_name`, `state`, `country`, `postal_code`, `latitude`, `longitude`, `slug`, `meta_title`, `meta_description`, `meta_keyword`, `h1_title`, `page_title`, `short_description`, `content`, `og_title`, `og_description`, `og_image`, `canonical_url`, `robots`, `schema_type`, `schema_json`, `faq_json`, `area_served`, `image`, `image_alt`, `banner_image`, `review_rating`, `review_count`, `priority`, `changefreq`, `lastmod`, `status`, `created_at`, `updated_at`
