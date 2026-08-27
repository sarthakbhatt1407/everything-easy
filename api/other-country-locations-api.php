<?php
require_once __DIR__ . '/location-api-core.php';

handleLocationApiRequest([
    'table' => 'other_country_locations',
    'default_country' => 'United States',
    'create_table_like' => 'locations',
]);
