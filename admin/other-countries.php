<?php
$pageConfig = [
    'document_title' => 'Other Countries Locations - Admin Dashboard',
    'page_title' => 'Other Countries Locations',
    'hero_eyebrow' => 'Admin Directory',
    'hero_heading' => 'Other Countries Locations',
    'hero_subtitle' => 'Manage country, state and city records outside India. New entries default to United States.',
    'api_url' => '../api/other-country-locations-api.php',
    'editor_page_url' => 'location-editor.php?dataset=other-countries',
    'default_country' => 'United States',
    'location_placeholder' => 'e.g. Los Angeles Web Development',
    'city_placeholder' => 'e.g. Los Angeles',
    'state_placeholder' => 'e.g. California',
];

$activeLocationSection = 'other-countries';

require __DIR__ . '/locations-management.php';
