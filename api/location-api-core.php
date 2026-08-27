<?php
/**
 * Shared location API core.
 * Allows multiple admin pages to reuse the same CRUD flow with separate tables.
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../backend/config.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

function handleLocationApiRequest($config = []) {
    $table = isset($config['table']) ? (string) $config['table'] : 'locations';
    $defaultCountry = isset($config['default_country']) ? (string) $config['default_country'] : 'India';
    $createTableLike = isset($config['create_table_like']) ? (string) $config['create_table_like'] : '';
    $locationFields = getLocationFieldDefinitions($defaultCountry);

    try {
        $conn = getDBConnection();
        ensureLocationTableExists($conn, $table, $createTableLike);
        $locationColumns = getLocationColumns($conn, $table);
        $supportedFields = filterSupportedLocationFields($locationFields, $locationColumns);

        $action = 'getAll';
        $data = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = file_get_contents('php://input');
            $decoded = json_decode($input, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
            $action = isset($data['action']) ? $data['action'] : '';
        } else {
            $action = isset($_GET['action']) ? $_GET['action'] : 'getAll';
        }

        switch ($action) {
            case 'getAll':
                getAllLocations($conn, $locationColumns, $table);
                break;

            case 'getFilters':
                getLocationFilters($conn, $table);
                break;

            case 'getOne':
                if (isset($_GET['id'])) {
                    getOneLocation($conn, $_GET['id'], $table);
                } else {
                    sendJSONResponse(false, 'Location ID is required');
                }
                break;

            case 'getBySlug':
                if (isset($_GET['slug'])) {
                    getLocationBySlug($conn, $_GET['slug'], $table);
                } else {
                    sendJSONResponse(false, 'Location slug is required');
                }
                break;

            case 'create':
                createLocation($conn, $data, $supportedFields, $table);
                break;

            case 'update':
                updateLocation($conn, $data, $supportedFields, $table, $locationColumns);
                break;

            case 'delete':
                deleteLocation($conn, isset($data['id']) ? $data['id'] : null, $table);
                break;

            default:
                sendJSONResponse(false, 'Invalid action');
        }
    } catch (Exception $e) {
        logError('Locations API exception: ' . $e->getMessage());
        sendJSONResponse(false, 'An error occurred. Please try again later.');
    }
}

function getLocationFieldDefinitions($defaultCountry) {
    return [
        'location_name'     => ['type' => 's', 'required' => true],
        'city_name'         => ['type' => 's', 'required' => true],
        'state'             => ['type' => 's', 'required' => true],
        'country'           => ['type' => 's', 'default' => $defaultCountry],
        'postal_code'       => ['type' => 's'],
        'latitude'          => ['type' => 'd'],
        'longitude'         => ['type' => 'd'],
        'slug'              => ['type' => 's', 'required' => true],
        'meta_title'        => ['type' => 's'],
        'meta_description'  => ['type' => 's'],
        'service_type'      => ['type' => 's', 'default' => ''],
        'meta_keyword'      => ['type' => 's'],
        'h1_title'          => ['type' => 's'],
        'page_title'        => ['type' => 's'],
        'short_description' => ['type' => 's'],
        'content'           => ['type' => 's'],
        'og_title'          => ['type' => 's'],
        'og_description'    => ['type' => 's'],
        'og_image'          => ['type' => 's'],
        'canonical_url'     => ['type' => 's'],
        'robots'            => ['type' => 's', 'default' => 'index, follow'],
        'schema_type'       => ['type' => 's'],
        'schema_json'       => ['type' => 's', 'json' => true],
        'faq_json'          => ['type' => 's', 'json' => true],
        'area_served'       => ['type' => 's'],
        'image'             => ['type' => 's'],
        'image_alt'         => ['type' => 's'],
        'banner_image'      => ['type' => 's'],
        'review_rating'     => ['type' => 'd'],
        'review_count'      => ['type' => 'i', 'default' => 0],
        'priority'          => ['type' => 'd', 'default' => 0.8],
        'changefreq'        => ['type' => 's', 'default' => 'monthly'],
        'lastmod'           => ['type' => 's'],
        'status'            => ['type' => 'i', 'default' => 1],
    ];
}

function getAllLocations($conn, $locationColumns, $table) {
    $tableSql = quoteLocationTable($table);
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 25;
    if (!in_array($limit, [25, 50, 100], true)) {
        $limit = max(1, min(100, $limit));
    }
    if ($limit <= 0) {
        $limit = 25;
    }

    $state = isset($_GET['state']) ? trim($_GET['state']) : '';
    $city = isset($_GET['city']) ? trim($_GET['city']) : '';
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $status = isset($_GET['status']) ? trim($_GET['status']) : '';

    $where = [];
    $types = '';
    $params = [];

    if ($state !== '') {
        $where[] = 'state = ?';
        $types .= 's';
        $params[] = $state;
    }

    if ($city !== '') {
        $where[] = 'city_name = ?';
        $types .= 's';
        $params[] = $city;
    }

    if ($status !== '' && isset($locationColumns['status'])) {
        $where[] = 'status = ?';
        $types .= 'i';
        $params[] = intval($status);
    }

    if ($search !== '') {
        $searchConditions = ['location_name LIKE ?', 'city_name LIKE ?', 'state LIKE ?', 'slug LIKE ?'];
        $searchValues = 4;

        if (isset($locationColumns['country'])) {
            $searchConditions[] = 'country LIKE ?';
            $searchValues++;
        }

        if (isset($locationColumns['service_type'])) {
            $searchConditions[] = 'service_type LIKE ?';
            $searchValues++;
        }

        $where[] = '(' . implode(' OR ', $searchConditions) . ')';
        $searchTerm = '%' . $search . '%';
        $types .= str_repeat('s', $searchValues);

        for ($index = 0; $index < $searchValues; $index++) {
            $params[] = $searchTerm;
        }
    }

    $whereSql = count($where) > 0 ? ' WHERE ' . implode(' AND ', $where) : '';

    $countSql = 'SELECT COUNT(*) AS total FROM ' . $tableSql . $whereSql;
    $countStmt = $conn->prepare($countSql);
    if ($countStmt === false) {
        logError('Locations count prepare error: ' . $conn->error);
        sendJSONResponse(false, 'Unable to load locations. Please try again.');
    }

    if (count($params) > 0) {
        $countStmt->bind_param($types, ...$params);
    }

    if (!$countStmt->execute()) {
        logError('Locations count execute error: ' . $countStmt->error);
        $countStmt->close();
        sendJSONResponse(false, 'Unable to load locations. Please try again.');
    }

    $countResult = $countStmt->get_result()->fetch_assoc();
    $total = isset($countResult['total']) ? intval($countResult['total']) : 0;
    $countStmt->close();

    $totalPages = $total > 0 ? (int) ceil($total / $limit) : 1;
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $limit;

    $selectSql = implode(', ', [
        'id',
        'location_name',
        'city_name',
        'state',
        isset($locationColumns['country']) ? 'country' : "'' AS country",
        'slug',
        isset($locationColumns['meta_title']) ? 'meta_title' : 'NULL AS meta_title',
        isset($locationColumns['meta_description']) ? 'meta_description' : 'NULL AS meta_description',
        isset($locationColumns['service_type']) ? 'service_type' : "'' AS service_type",
        isset($locationColumns['status']) ? 'status' : '1 AS status',
        isset($locationColumns['created_at']) ? 'created_at' : 'NULL AS created_at',
        isset($locationColumns['updated_at']) ? 'updated_at' : 'NULL AS updated_at',
    ]);

    $sql = 'SELECT ' . $selectSql . ' FROM ' . $tableSql . $whereSql . ' ORDER BY id DESC LIMIT ? OFFSET ?';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        logError('Locations list prepare error: ' . $conn->error);
        sendJSONResponse(false, 'Unable to load locations. Please try again.');
    }

    $listTypes = $types . 'ii';
    $listParams = $params;
    $listParams[] = $limit;
    $listParams[] = $offset;
    $stmt->bind_param($listTypes, ...$listParams);

    if (!$stmt->execute()) {
        logError('Locations list execute error: ' . $stmt->error);
        $stmt->close();
        sendJSONResponse(false, 'Unable to load locations. Please try again.');
    }

    $result = $stmt->get_result();
    $locations = [];

    while ($row = $result->fetch_assoc()) {
        $locations[] = $row;
    }

    $stmt->close();

    $from = $total === 0 ? 0 : $offset + 1;
    $to = $total === 0 ? 0 : min($offset + $limit, $total);

    sendJSONResponse(true, 'Locations retrieved successfully', [
        'locations' => $locations,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => $totalPages,
            'from' => $from,
            'to' => $to,
        ],
    ]);
}

function getLocationFilters($conn, $table) {
    $tableSql = quoteLocationTable($table);
    $selectedState = isset($_GET['state']) ? trim($_GET['state']) : '';
    $includeSummary = !isset($_GET['include_summary']) || $_GET['include_summary'] !== '0';

    $states = [];
    $stateQuery = 'SELECT DISTINCT state FROM ' . $tableSql . " WHERE state IS NOT NULL AND TRIM(state) <> '' ORDER BY state ASC";
    $stateResult = $conn->query($stateQuery);
    if ($stateResult === false) {
        logError('Location states query error: ' . $conn->error);
        sendJSONResponse(false, 'Unable to load filters. Please try again.');
    }

    while ($row = $stateResult->fetch_assoc()) {
        $states[] = $row['state'];
    }

    $cities = [];
    if ($selectedState !== '') {
        $cityStmt = $conn->prepare(
            'SELECT DISTINCT city_name FROM ' . $tableSql . "
             WHERE state = ? AND city_name IS NOT NULL AND TRIM(city_name) <> ''
             ORDER BY city_name ASC"
        );

        if ($cityStmt === false) {
            logError('Location cities prepare error: ' . $conn->error);
            sendJSONResponse(false, 'Unable to load filters. Please try again.');
        }

        $cityStmt->bind_param('s', $selectedState);

        if (!$cityStmt->execute()) {
            logError('Location cities execute error: ' . $cityStmt->error);
            $cityStmt->close();
            sendJSONResponse(false, 'Unable to load filters. Please try again.');
        }

        $cityResult = $cityStmt->get_result();
        while ($row = $cityResult->fetch_assoc()) {
            $cities[] = $row['city_name'];
        }
        $cityStmt->close();
    }

    $summary = null;
    if ($includeSummary) {
        $summarySql = '
            SELECT
                COUNT(*) AS total_locations,
                COUNT(DISTINCT CASE
                    WHEN TRIM(COALESCE(state, \'\')) = \'\' THEN NULL
                    ELSE TRIM(state)
                END) AS total_states,
                COUNT(DISTINCT CASE
                    WHEN TRIM(COALESCE(city_name, \'\')) = \'\' THEN NULL
                    ELSE CONCAT(TRIM(COALESCE(state, \'\')), \'||\', TRIM(city_name))
                END) AS total_cities
            FROM ' . $tableSql;
        $summaryResult = $conn->query($summarySql);
        if ($summaryResult === false) {
            logError('Location summary query error: ' . $conn->error);
            sendJSONResponse(false, 'Unable to load filters. Please try again.');
        }

        $summary = $summaryResult->fetch_assoc();
        $summary = [
            'total_locations' => isset($summary['total_locations']) ? intval($summary['total_locations']) : 0,
            'total_states' => isset($summary['total_states']) ? intval($summary['total_states']) : 0,
            'total_cities' => isset($summary['total_cities']) ? intval($summary['total_cities']) : 0,
        ];
    }

    sendJSONResponse(true, 'Location filters retrieved successfully', [
        'states' => $states,
        'cities' => $cities,
        'summary' => $summary,
    ]);
}

function getOneLocation($conn, $id, $table) {
    $tableSql = quoteLocationTable($table);
    $id = intval($id);
    $stmt = $conn->prepare('SELECT * FROM ' . $tableSql . ' WHERE id = ?');
    if ($stmt === false) {
        logError('Location getOne prepare error: ' . $conn->error);
        sendJSONResponse(false, 'Unable to load location. Please try again.');
    }

    $stmt->bind_param('i', $id);

    if (!$stmt->execute()) {
        logError('Location getOne execute error: ' . $stmt->error);
        $stmt->close();
        sendJSONResponse(false, 'Unable to load location. Please try again.');
    }

    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $location = $result->fetch_assoc();
        $stmt->close();
        sendJSONResponse(true, 'Location retrieved successfully', ['location' => $location]);
    }

    $stmt->close();
    sendJSONResponse(false, 'Location not found');
}

function getLocationBySlug($conn, $slug, $table) {
    $tableSql = quoteLocationTable($table);
    $stmt = $conn->prepare('SELECT * FROM ' . $tableSql . ' WHERE slug = ? AND status = 1');
    if ($stmt === false) {
        logError('Location getBySlug prepare error: ' . $conn->error);
        sendJSONResponse(false, 'Unable to load location. Please try again.');
    }

    $stmt->bind_param('s', $slug);

    if (!$stmt->execute()) {
        logError('Location getBySlug execute error: ' . $stmt->error);
        $stmt->close();
        sendJSONResponse(false, 'Unable to load location. Please try again.');
    }

    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $location = $result->fetch_assoc();
        $stmt->close();
        sendJSONResponse(true, 'Location retrieved successfully', ['location' => $location]);
    }

    $stmt->close();
    sendJSONResponse(false, 'Location not found');
}

function createLocation($conn, $data, $fields, $table) {
    $tableSql = quoteLocationTable($table);

    foreach ($fields as $name => $definition) {
        if (!empty($definition['required']) && $name !== 'slug' && empty($data[$name])) {
            sendJSONResponse(false, "Field '$name' is required");
        }
    }

    $rawSlug = !empty($data['slug']) ? $data['slug'] : (isset($data['location_name']) ? $data['location_name'] : '');
    $slug = generateLocationSlug($rawSlug);
    if ($slug === '') {
        sendJSONResponse(false, 'Unable to generate slug for this location.');
    }

    $slugCheckStmt = $conn->prepare('SELECT id FROM ' . $tableSql . ' WHERE slug = ? LIMIT 1');
    if ($slugCheckStmt === false) {
        logError('Create location slug check prepare error: ' . $conn->error);
        sendJSONResponse(false, 'Failed to create location');
    }

    $slugCheckStmt->bind_param('s', $slug);

    if (!$slugCheckStmt->execute()) {
        logError('Create location slug check execute error: ' . $slugCheckStmt->error);
        $slugCheckStmt->close();
        sendJSONResponse(false, 'Failed to create location');
    }

    if ($slugCheckStmt->get_result()->num_rows > 0) {
        $slugCheckStmt->close();
        sendJSONResponse(false, 'This location slug already exists.');
    }
    $slugCheckStmt->close();

    $values = buildFieldValues($fields, $data, $slug);
    $columns = array_keys($values);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $types = implode('', array_map(function ($name) use ($fields) {
        return $fields[$name]['type'];
    }, $columns));

    $sql = 'INSERT INTO ' . $tableSql . ' (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        logError('Create location prepare error: ' . $conn->error);
        sendJSONResponse(false, 'Failed to create location');
    }

    $stmt->bind_param($types, ...array_values($values));

    if ($stmt->execute()) {
        $insertId = $stmt->insert_id;
        $stmt->close();
        sendJSONResponse(true, 'Location created successfully', ['id' => $insertId, 'slug' => $slug]);
    }

    logError('Create location execute error: ' . $stmt->error);
    $stmt->close();
    sendJSONResponse(false, 'Failed to create location');
}

function updateLocation($conn, $data, $fields, $table, $locationColumns) {
    $tableSql = quoteLocationTable($table);

    if (empty($data['id'])) {
        sendJSONResponse(false, 'Location ID is required');
    }

    $id = intval($data['id']);

    $existingStmt = $conn->prepare('SELECT * FROM ' . $tableSql . ' WHERE id = ?');
    if ($existingStmt === false) {
        logError('Update location existing prepare error: ' . $conn->error);
        sendJSONResponse(false, 'Failed to update location');
    }

    $existingStmt->bind_param('i', $id);

    if (!$existingStmt->execute()) {
        logError('Update location existing execute error: ' . $existingStmt->error);
        $existingStmt->close();
        sendJSONResponse(false, 'Failed to update location');
    }

    $existingResult = $existingStmt->get_result();
    if ($existingResult->num_rows === 0) {
        $existingStmt->close();
        sendJSONResponse(false, 'Location not found');
    }

    $existing = $existingResult->fetch_assoc();
    $existingStmt->close();

    if (array_key_exists('location_name', $data) && trim((string) $data['location_name']) === '') {
        sendJSONResponse(false, "Field 'location_name' is required");
    }

    foreach (['city_name', 'state'] as $requiredField) {
        if (array_key_exists($requiredField, $data) && trim((string) $data[$requiredField]) === '') {
            sendJSONResponse(false, "Field '$requiredField' is required");
        }
    }

    if (array_key_exists('slug', $data) && trim((string) $data['slug']) !== '') {
        $slug = generateLocationSlug($data['slug']);
    } elseif (array_key_exists('location_name', $data) && trim((string) $data['location_name']) !== '') {
        $slug = generateLocationSlug($data['location_name']);
    } else {
        $slug = isset($existing['slug']) ? $existing['slug'] : '';
    }

    if ($slug === '') {
        sendJSONResponse(false, 'Unable to generate slug for this location.');
    }

    if ($slug !== $existing['slug']) {
        $slugCheckStmt = $conn->prepare('SELECT id FROM ' . $tableSql . ' WHERE slug = ? AND id != ? LIMIT 1');
        if ($slugCheckStmt === false) {
            logError('Update location slug check prepare error: ' . $conn->error);
            sendJSONResponse(false, 'Failed to update location');
        }

        $slugCheckStmt->bind_param('si', $slug, $id);

        if (!$slugCheckStmt->execute()) {
            logError('Update location slug check execute error: ' . $slugCheckStmt->error);
            $slugCheckStmt->close();
            sendJSONResponse(false, 'Failed to update location');
        }

        if ($slugCheckStmt->get_result()->num_rows > 0) {
            $slugCheckStmt->close();
            sendJSONResponse(false, 'This location slug already exists.');
        }
        $slugCheckStmt->close();
    }

    $merged = array_merge($existing, $data);
    $values = buildFieldValues($fields, $merged, $slug);
    $columns = array_keys($values);
    $setSql = implode(', ', array_map(function ($column) {
        return $column . ' = ?';
    }, $columns));
    $types = implode('', array_map(function ($name) use ($fields) {
        return $fields[$name]['type'];
    }, $columns)) . 'i';

    $updateTimestampSql = isset($locationColumns['updated_at']) ? ', updated_at = CURRENT_TIMESTAMP' : '';
    $sql = 'UPDATE ' . $tableSql . ' SET ' . $setSql . $updateTimestampSql . ' WHERE id = ?';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        logError('Update location prepare error: ' . $conn->error);
        sendJSONResponse(false, 'Failed to update location');
    }

    $bindValues = array_values($values);
    $bindValues[] = $id;
    $stmt->bind_param($types, ...$bindValues);

    if ($stmt->execute()) {
        $stmt->close();
        sendJSONResponse(true, 'Location updated successfully');
    }

    logError('Update location execute error: ' . $stmt->error);
    $stmt->close();
    sendJSONResponse(false, 'Failed to update location');
}

function deleteLocation($conn, $id, $table) {
    $tableSql = quoteLocationTable($table);

    if (empty($id)) {
        sendJSONResponse(false, 'Location ID is required');
    }

    $id = intval($id);
    $stmt = $conn->prepare('DELETE FROM ' . $tableSql . ' WHERE id = ?');
    if ($stmt === false) {
        logError('Delete location prepare error: ' . $conn->error);
        sendJSONResponse(false, 'Failed to delete location');
    }

    $stmt->bind_param('i', $id);

    if (!$stmt->execute()) {
        logError('Delete location execute error: ' . $stmt->error);
        $stmt->close();
        sendJSONResponse(false, 'Failed to delete location');
    }

    if ($stmt->affected_rows > 0) {
        $stmt->close();
        sendJSONResponse(true, 'Location deleted successfully');
    }

    $stmt->close();
    sendJSONResponse(false, 'Location not found');
}

function ensureLocationTableExists($conn, $table, $createTableLike = '') {
    if (locationTableExists($conn, $table)) {
        return;
    }

    if ($createTableLike === '') {
        throw new RuntimeException('Required locations table is missing.');
    }

    if (!locationTableExists($conn, $createTableLike)) {
        throw new RuntimeException('Template locations table is missing.');
    }

    $tableSql = quoteLocationTable($table);
    $templateTableSql = quoteLocationTable($createTableLike);

    // Bootstrap the dataset from an existing locations table when migrations have not run yet.
    if ($conn->query('CREATE TABLE IF NOT EXISTS ' . $tableSql . ' LIKE ' . $templateTableSql) === false) {
        logError('Create missing locations table error: ' . $conn->error);
        throw new RuntimeException('Unable to create missing locations table.');
    }
}

function getLocationColumns($conn, $table) {
    $tableSql = quoteLocationTable($table);
    $result = $conn->query('SHOW COLUMNS FROM ' . $tableSql);
    if ($result === false) {
        logError('Show columns query error: ' . $conn->error);
        throw new RuntimeException('Unable to inspect locations table columns.');
    }

    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    return $columns;
}

function filterSupportedLocationFields($fields, $locationColumns) {
    $supportedFields = [];
    foreach ($fields as $name => $definition) {
        if (isset($locationColumns[$name])) {
            $supportedFields[$name] = $definition;
        }
    }
    return $supportedFields;
}

function buildFieldValues($fields, $data, $slug) {
    $values = [];

    foreach ($fields as $name => $definition) {
        if ($name === 'slug') {
            $values[$name] = $slug;
            continue;
        }

        $hasValue = array_key_exists($name, $data) && $data[$name] !== '' && $data[$name] !== null;
        if (!$hasValue) {
            $values[$name] = array_key_exists('default', $definition) ? $definition['default'] : null;
            continue;
        }

        $value = $data[$name];

        if (!empty($definition['json']) && is_array($value)) {
            $value = json_encode($value);
        }

        if ($definition['type'] === 'i') {
            $value = intval($value);
        } elseif ($definition['type'] === 'd') {
            $value = floatval($value);
        } else {
            $value = trim((string) $value);
        }

        $values[$name] = $value;
    }

    return $values;
}

function generateLocationSlug($text) {
    $slug = strtolower(trim((string) $text));
    $slug = preg_replace('/[^a-z0-9\s-]/', '', $slug);
    $slug = preg_replace('/[\s-]+/', '-', $slug);
    return trim($slug, '-');
}

function quoteLocationTable($table) {
    $table = trim((string) $table);
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        throw new InvalidArgumentException('Invalid table name.');
    }

    return '`' . $table . '`';
}

function locationTableExists($conn, $table) {
    $table = trim((string) $table);
    quoteLocationTable($table);

    $result = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if ($result === false) {
        logError('Show tables query error: ' . $conn->error);
        throw new RuntimeException('Unable to inspect locations tables.');
    }

    return $result->num_rows > 0;
}
