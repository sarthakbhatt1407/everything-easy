<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../backend/config.php';

header('X-Robots-Tag: noindex, nofollow, noarchive', true);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

const GS_TABLE_NAME = 'guru_shishya_addresses';
const GS_SESSION_AUTH_KEY = 'gs_authenticated';
const GS_SESSION_FLASH_KEY = 'gs_flash_message';
const GS_SESSION_CSRF_KEY = 'gs_csrf_token';

$gsMasterStates = gsGetIndianStates();
$gsAccessCode = getenv('GURU_SHISHYA_ACCESS_CODE') ?: 'guru-shishya-2026';

if (empty($_SESSION[GS_SESSION_CSRF_KEY])) {
    $_SESSION[GS_SESSION_CSRF_KEY] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gs_access_action'])) {
    $accessAction = trim((string) ($_POST['gs_access_action'] ?? ''));

    if ($accessAction === 'unlock') {
        $submittedCode = trim((string) ($_POST['access_code'] ?? ''));

        if ($submittedCode !== '' && hash_equals($gsAccessCode, $submittedCode)) {
            session_regenerate_id(true);
            $_SESSION[GS_SESSION_AUTH_KEY] = true;
            gsSetFlash('Secure access granted. You can now manage Raksha Bandhan addresses.', 'success');
        } else {
            gsSetFlash('The access code is incorrect. Please try again.', 'danger');
        }

        header('Location: index.php');
        exit;
    }

    if ($accessAction === 'logout') {
        unset($_SESSION[GS_SESSION_AUTH_KEY]);
        gsSetFlash('You have been logged out from the address collection page.', 'info');
        header('Location: index.php');
        exit;
    }
}

$action = isset($_GET['action']) ? trim((string) $_GET['action']) : '';
$view = isset($_GET['view']) ? trim((string) $_GET['view']) : '';

if ($action !== '') {
    gsHandleAjaxRequest($action, $gsMasterStates);
}

if ($view === 'print') {
    gsHandlePrintView();
}

$flash = gsPullFlash();
$bootError = '';

if (gsIsAuthenticated()) {
    $connection = gsOpenConnection();
    if ($connection === null) {
        $bootError = 'The address collection system is temporarily unavailable. Please try again later.';
    } else {
        if (!gsEnsureAddressTable($connection)) {
            $bootError = 'The address collection system could not be initialized right now.';
        }
        gsCloseConnection($connection);
    }
}

$appConfig = [
    'isAuthenticated' => gsIsAuthenticated(),
    'csrfToken' => $_SESSION[GS_SESSION_CSRF_KEY],
    'states' => $gsMasterStates,
    'bootError' => $bootError,
];

function gsHandleAjaxRequest(string $action, array $masterStates): void
{
    if (!gsIsAuthenticated()) {
        gsJsonResponse(false, 'Authentication required.', null, 401);
    }

    $connection = gsOpenConnection();
    if ($connection === null) {
        gsJsonResponse(false, 'The address system is temporarily unavailable.', null, 500);
    }

    if (!gsEnsureAddressTable($connection)) {
        gsCloseConnection($connection);
        gsJsonResponse(false, 'The address system could not be initialized.', null, 500);
    }

    try {
        switch ($action) {
            case 'list':
                gsHandleListAction($connection);
                break;

            case 'filters':
                gsHandleFiltersAction($connection);
                break;

            case 'getOne':
                gsHandleGetOneAction($connection);
                break;

            case 'save':
                gsHandleSaveAction($connection, $masterStates);
                break;

            case 'update':
                gsHandleUpdateAction($connection, $masterStates);
                break;

            case 'delete':
                gsHandleDeleteAction($connection);
                break;

            default:
                gsJsonResponse(false, 'Invalid action.', null, 400);
        }
    } finally {
        gsCloseConnection($connection);
    }
}

function gsHandlePrintView(): void
{
    if (!gsIsAuthenticated()) {
        header('Location: index.php');
        exit;
    }

    $connection = gsOpenConnection();
    if ($connection === null) {
        gsRenderPrintError('The print view is temporarily unavailable.');
    }

    if (!gsEnsureAddressTable($connection)) {
        gsCloseConnection($connection);
        gsRenderPrintError('The print view could not be initialized.');
    }

    $mode = isset($_GET['mode']) ? trim((string) $_GET['mode']) : 'all';
    $filters = gsExtractFilters($_GET);
    $selectedIds = gsExtractSelectedIds((string) ($_GET['ids'] ?? ''));
    $autoPrint = isset($_GET['autoprint']) && $_GET['autoprint'] === '1';
    $addresses = gsFetchPrintAddresses($connection, $mode, $filters, $selectedIds);
    gsCloseConnection($connection);

    $pageTitle = $mode === 'selected' ? 'Print Selected Addresses' : 'Print All Addresses';
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex, nofollow, noarchive">
        <title><?php echo gsEscape($pageTitle); ?></title>
        <link rel="stylesheet" href="style.css">
    </head>
    <body class="gs-print-page">
        <div class="gs-print-toolbar">
            <div>
                <p class="gs-print-toolbar-eyebrow">Guru–Shishya Parivaar</p>
                <h1 class="gs-print-toolbar-title"><?php echo gsEscape($pageTitle); ?></h1>
                <p class="gs-print-toolbar-subtitle"><?php echo count($addresses); ?> address card(s) ready for A4 portrait printing.</p>
            </div>
            <div class="gs-print-toolbar-actions">
                <button type="button" class="gs-btn gs-btn-outline" onclick="window.close()">Close</button>
                <button type="button" class="gs-btn gs-btn-primary" onclick="window.print()">Print Now</button>
            </div>
        </div>

        <main class="gs-print-sheet">
            <div class="gs-print-heading">Guru–Shishya Parivaar</div>

            <?php if (count($addresses) === 0): ?>
                <div class="gs-print-empty">
                    <h2>No addresses available</h2>
                    <p>There were no matching address records for this print request.</p>
                </div>
            <?php else: ?>
                <div class="gs-print-grid">
                    <?php foreach ($addresses as $address): ?>
                        <?php $printLines = gsBuildPrintLines($address); ?>
                        <article class="gs-print-card">
                            <div class="gs-print-card-header">TO</div>
                            <div class="gs-print-card-body">
                                <?php foreach ($printLines as $line): ?>
                                    <div class="gs-print-line <?php echo !empty($line['class']) ? gsEscape($line['class']) : ''; ?>">
                                        <?php echo gsEscape($line['text']); ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="gs-print-cutline"></div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </main>

        <?php if ($autoPrint): ?>
            <script>
                window.addEventListener('load', function () {
                    window.print();
                });
            </script>
        <?php endif; ?>
    </body>
    </html>
    <?php
    exit;
}

function gsHandleListAction(mysqli $connection): void
{
    $page = max(1, intval($_GET['page'] ?? 1));
    $limit = intval($_GET['limit'] ?? 10);
    if (!in_array($limit, [10, 25, 50], true)) {
        $limit = 10;
    }

    $filters = gsExtractFilters($_GET);
    $queryParts = gsBuildListWhereClause($filters);
    $offset = ($page - 1) * $limit;

    $countSql = 'SELECT COUNT(*) AS total FROM ' . GS_TABLE_NAME . $queryParts['sql'];
    $countStmt = $connection->prepare($countSql);
    if ($countStmt === false) {
        logError('Guru-Shishya list count prepare error: ' . $connection->error);
        gsJsonResponse(false, 'Unable to load saved addresses right now.', null, 500);
    }

    if ($queryParts['types'] !== '') {
        $countStmt->bind_param($queryParts['types'], ...$queryParts['params']);
    }

    if (!$countStmt->execute()) {
        logError('Guru-Shishya list count execute error: ' . $countStmt->error);
        $countStmt->close();
        gsJsonResponse(false, 'Unable to load saved addresses right now.', null, 500);
    }

    $countResult = $countStmt->get_result()->fetch_assoc();
    $total = isset($countResult['total']) ? intval($countResult['total']) : 0;
    $countStmt->close();

    $totalPages = max(1, (int) ceil($total / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
    }

    $selectSql = 'SELECT id, full_name, house_flat_no, address, district, state, pincode, mobile_1, mobile_2, special_note, created_at, updated_at
        FROM ' . GS_TABLE_NAME . $queryParts['sql'] . ' ORDER BY id DESC LIMIT ? OFFSET ?';
    $listStmt = $connection->prepare($selectSql);
    if ($listStmt === false) {
        logError('Guru-Shishya list prepare error: ' . $connection->error);
        gsJsonResponse(false, 'Unable to load saved addresses right now.', null, 500);
    }

    $listTypes = $queryParts['types'] . 'ii';
    $listParams = $queryParts['params'];
    $listParams[] = $limit;
    $listParams[] = $offset;
    $listStmt->bind_param($listTypes, ...$listParams);

    if (!$listStmt->execute()) {
        logError('Guru-Shishya list execute error: ' . $listStmt->error);
        $listStmt->close();
        gsJsonResponse(false, 'Unable to load saved addresses right now.', null, 500);
    }

    $rows = [];
    $listResult = $listStmt->get_result();
    while ($row = $listResult->fetch_assoc()) {
        $rows[] = $row;
    }
    $listStmt->close();

    gsJsonResponse(true, 'Saved addresses loaded successfully.', [
        'addresses' => $rows,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => $totalPages,
            'from' => $total === 0 ? 0 : $offset + 1,
            'to' => $total === 0 ? 0 : min($offset + $limit, $total),
        ],
    ]);
}

function gsHandleFiltersAction(mysqli $connection): void
{
    $selectedState = trim((string) ($_GET['state'] ?? ''));

    $summaryResult = $connection->query('SELECT COUNT(*) AS total_addresses FROM ' . GS_TABLE_NAME);
    if ($summaryResult === false) {
        logError('Guru-Shishya summary query error: ' . $connection->error);
        gsJsonResponse(false, 'Unable to load filters right now.', null, 500);
    }

    $summaryRow = $summaryResult->fetch_assoc();
    $summary = [
        'total_addresses' => isset($summaryRow['total_addresses']) ? intval($summaryRow['total_addresses']) : 0,
    ];

    $states = [];
    $statesQuery = 'SELECT DISTINCT state FROM ' . GS_TABLE_NAME . " WHERE state IS NOT NULL AND TRIM(state) <> '' ORDER BY state ASC";
    $statesResult = $connection->query($statesQuery);
    if ($statesResult === false) {
        logError('Guru-Shishya states query error: ' . $connection->error);
        gsJsonResponse(false, 'Unable to load filters right now.', null, 500);
    }

    while ($stateRow = $statesResult->fetch_assoc()) {
        $states[] = $stateRow['state'];
    }

    $districts = [];
    if ($selectedState !== '') {
        $districtStmt = $connection->prepare(
            'SELECT DISTINCT district FROM ' . GS_TABLE_NAME . " WHERE state = ? AND district IS NOT NULL AND TRIM(district) <> '' ORDER BY district ASC"
        );
        if ($districtStmt === false) {
            logError('Guru-Shishya districts prepare error: ' . $connection->error);
            gsJsonResponse(false, 'Unable to load filters right now.', null, 500);
        }

        $districtStmt->bind_param('s', $selectedState);
        if (!$districtStmt->execute()) {
            logError('Guru-Shishya districts execute error: ' . $districtStmt->error);
            $districtStmt->close();
            gsJsonResponse(false, 'Unable to load filters right now.', null, 500);
        }

        $districtResult = $districtStmt->get_result();
        while ($districtRow = $districtResult->fetch_assoc()) {
            $districts[] = $districtRow['district'];
        }
        $districtStmt->close();
    }

    gsJsonResponse(true, 'Filters loaded successfully.', [
        'states' => $states,
        'districts' => $districts,
        'summary' => $summary,
    ]);
}

function gsHandleGetOneAction(mysqli $connection): void
{
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        gsJsonResponse(false, 'A valid address ID is required.', null, 400);
    }

    $stmt = $connection->prepare('SELECT * FROM ' . GS_TABLE_NAME . ' WHERE id = ? LIMIT 1');
    if ($stmt === false) {
        logError('Guru-Shishya getOne prepare error: ' . $connection->error);
        gsJsonResponse(false, 'Unable to load this address right now.', null, 500);
    }

    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        logError('Guru-Shishya getOne execute error: ' . $stmt->error);
        $stmt->close();
        gsJsonResponse(false, 'Unable to load this address right now.', null, 500);
    }

    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        gsJsonResponse(false, 'Address record not found.', null, 404);
    }

    $address = $result->fetch_assoc();
    $stmt->close();

    gsJsonResponse(true, 'Address loaded successfully.', ['address' => $address]);
}

function gsHandleSaveAction(mysqli $connection, array $masterStates): void
{
    $payload = gsGetRequestPayload();
    gsRequireValidCsrf($payload);

    $validation = gsValidateAddressPayload($payload, $masterStates);
    if (count($validation['errors']) > 0) {
        gsJsonResponse(false, $validation['errors'][0], ['errors' => $validation['errors']], 422);
    }

    $record = $validation['record'];
    $stmt = $connection->prepare(
        'INSERT INTO ' . GS_TABLE_NAME . ' (
            full_name, house_flat_no, address, district, state, pincode, mobile_1, mobile_2, special_note
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    if ($stmt === false) {
        logError('Guru-Shishya save prepare error: ' . $connection->error);
        gsJsonResponse(false, 'Unable to save this address right now.', null, 500);
    }

    $stmt->bind_param(
        'sssssssss',
        $record['full_name'],
        $record['house_flat_no'],
        $record['address'],
        $record['district'],
        $record['state'],
        $record['pincode'],
        $record['mobile_1'],
        $record['mobile_2'],
        $record['special_note']
    );

    if (!$stmt->execute()) {
        logError('Guru-Shishya save execute error: ' . $stmt->error);
        $stmt->close();
        gsJsonResponse(false, 'Unable to save this address right now.', null, 500);
    }

    $newId = $stmt->insert_id;
    $stmt->close();

    gsJsonResponse(true, 'Address Saved Successfully ❤️', ['id' => $newId], 201);
}

function gsHandleUpdateAction(mysqli $connection, array $masterStates): void
{
    $payload = gsGetRequestPayload();
    gsRequireValidCsrf($payload);

    $id = intval($payload['id'] ?? 0);
    if ($id <= 0) {
        gsJsonResponse(false, 'A valid address ID is required.', null, 400);
    }

    $existingStmt = $connection->prepare('SELECT id FROM ' . GS_TABLE_NAME . ' WHERE id = ? LIMIT 1');
    if ($existingStmt === false) {
        logError('Guru-Shishya update existing prepare error: ' . $connection->error);
        gsJsonResponse(false, 'Unable to update this address right now.', null, 500);
    }

    $existingStmt->bind_param('i', $id);
    if (!$existingStmt->execute()) {
        logError('Guru-Shishya update existing execute error: ' . $existingStmt->error);
        $existingStmt->close();
        gsJsonResponse(false, 'Unable to update this address right now.', null, 500);
    }

    $existingResult = $existingStmt->get_result();
    if ($existingResult->num_rows === 0) {
        $existingStmt->close();
        gsJsonResponse(false, 'Address record not found.', null, 404);
    }
    $existingStmt->close();

    $validation = gsValidateAddressPayload($payload, $masterStates);
    if (count($validation['errors']) > 0) {
        gsJsonResponse(false, $validation['errors'][0], ['errors' => $validation['errors']], 422);
    }

    $record = $validation['record'];
    $stmt = $connection->prepare(
        'UPDATE ' . GS_TABLE_NAME . ' SET
            full_name = ?,
            house_flat_no = ?,
            address = ?,
            district = ?,
            state = ?,
            pincode = ?,
            mobile_1 = ?,
            mobile_2 = ?,
            special_note = ?,
            updated_at = CURRENT_TIMESTAMP
         WHERE id = ?'
    );

    if ($stmt === false) {
        logError('Guru-Shishya update prepare error: ' . $connection->error);
        gsJsonResponse(false, 'Unable to update this address right now.', null, 500);
    }

    $stmt->bind_param(
        'sssssssssi',
        $record['full_name'],
        $record['house_flat_no'],
        $record['address'],
        $record['district'],
        $record['state'],
        $record['pincode'],
        $record['mobile_1'],
        $record['mobile_2'],
        $record['special_note'],
        $id
    );

    if (!$stmt->execute()) {
        logError('Guru-Shishya update execute error: ' . $stmt->error);
        $stmt->close();
        gsJsonResponse(false, 'Unable to update this address right now.', null, 500);
    }

    $stmt->close();

    gsJsonResponse(true, 'Address updated successfully ❤️');
}

function gsHandleDeleteAction(mysqli $connection): void
{
    $payload = gsGetRequestPayload();
    gsRequireValidCsrf($payload);

    $id = intval($payload['id'] ?? 0);
    if ($id <= 0) {
        gsJsonResponse(false, 'A valid address ID is required.', null, 400);
    }

    $stmt = $connection->prepare('DELETE FROM ' . GS_TABLE_NAME . ' WHERE id = ?');
    if ($stmt === false) {
        logError('Guru-Shishya delete prepare error: ' . $connection->error);
        gsJsonResponse(false, 'Unable to delete this address right now.', null, 500);
    }

    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        logError('Guru-Shishya delete execute error: ' . $stmt->error);
        $stmt->close();
        gsJsonResponse(false, 'Unable to delete this address right now.', null, 500);
    }

    if ($stmt->affected_rows === 0) {
        $stmt->close();
        gsJsonResponse(false, 'Address record not found.', null, 404);
    }

    $stmt->close();
    gsJsonResponse(true, 'Address deleted successfully.');
}

function gsBuildListWhereClause(array $filters): array
{
    $where = [];
    $types = '';
    $params = [];

    if ($filters['state'] !== '') {
        $where[] = 'state = ?';
        $types .= 's';
        $params[] = $filters['state'];
    }

    if ($filters['district'] !== '') {
        $where[] = 'district = ?';
        $types .= 's';
        $params[] = $filters['district'];
    }

    if ($filters['search'] !== '') {
        $where[] = '(full_name LIKE ? OR address LIKE ? OR pincode LIKE ? OR mobile_1 LIKE ? OR mobile_2 LIKE ?)';
        $types .= 'sssss';
        $searchTerm = '%' . $filters['search'] . '%';
        for ($index = 0; $index < 5; $index++) {
            $params[] = $searchTerm;
        }
    }

    return [
        'sql' => count($where) > 0 ? ' WHERE ' . implode(' AND ', $where) : '',
        'types' => $types,
        'params' => $params,
    ];
}

function gsFetchPrintAddresses(mysqli $connection, string $mode, array $filters, array $selectedIds): array
{
    $rows = [];

    if ($mode === 'selected') {
        if (count($selectedIds) === 0) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($selectedIds), '?'));
        $types = str_repeat('i', count($selectedIds));
        $sql = 'SELECT * FROM ' . GS_TABLE_NAME . ' WHERE id IN (' . $placeholders . ') ORDER BY state ASC, district ASC, full_name ASC';
        $stmt = $connection->prepare($sql);
        if ($stmt === false) {
            logError('Guru-Shishya print selected prepare error: ' . $connection->error);
            return [];
        }

        $stmt->bind_param($types, ...$selectedIds);
        if (!$stmt->execute()) {
            logError('Guru-Shishya print selected execute error: ' . $stmt->error);
            $stmt->close();
            return [];
        }

        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $stmt->close();
        return $rows;
    }

    $queryParts = gsBuildListWhereClause($filters);
    $sql = 'SELECT * FROM ' . GS_TABLE_NAME . $queryParts['sql'] . ' ORDER BY state ASC, district ASC, full_name ASC';
    $stmt = $connection->prepare($sql);
    if ($stmt === false) {
        logError('Guru-Shishya print all prepare error: ' . $connection->error);
        return [];
    }

    if ($queryParts['types'] !== '') {
        $stmt->bind_param($queryParts['types'], ...$queryParts['params']);
    }

    if (!$stmt->execute()) {
        logError('Guru-Shishya print all execute error: ' . $stmt->error);
        $stmt->close();
        return [];
    }

    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function gsBuildPrintLines(array $address): array
{
    $lines = [];
    $fullName = trim((string) ($address['full_name'] ?? ''));
    if ($fullName !== '') {
        $lines[] = ['text' => $fullName, 'class' => 'gs-print-name'];
    }

    $houseFlatNo = trim((string) ($address['house_flat_no'] ?? ''));
    if ($houseFlatNo !== '') {
        $lines[] = ['text' => $houseFlatNo, 'class' => ''];
    }

    $addressBody = trim((string) ($address['address'] ?? ''));
    if ($addressBody !== '') {
        foreach (preg_split("/\r\n|\n|\r/", $addressBody) as $addressLine) {
            $cleanLine = trim((string) $addressLine);
            if ($cleanLine !== '') {
                $lines[] = ['text' => $cleanLine, 'class' => ''];
            }
        }
    }

    $district = trim((string) ($address['district'] ?? ''));
    $state = trim((string) ($address['state'] ?? ''));
    $pincode = trim((string) ($address['pincode'] ?? ''));
    $locationLine = trim(implode(', ', array_filter([$district, $state], static function ($item) {
        return trim((string) $item) !== '';
    })));

    if ($locationLine !== '' && $pincode !== '') {
        $locationLine .= ' - ' . $pincode;
    } elseif ($locationLine === '' && $pincode !== '') {
        $locationLine = $pincode;
    }

    if ($locationLine !== '') {
        $lines[] = ['text' => $locationLine, 'class' => 'gs-print-location'];
    }

    $mobiles = array_values(array_filter([
        trim((string) ($address['mobile_1'] ?? '')),
        trim((string) ($address['mobile_2'] ?? '')),
    ], static function ($item) {
        return $item !== '';
    }));

    if (count($mobiles) > 0) {
        $lines[] = ['text' => 'Mobile: ' . implode(', ', $mobiles), 'class' => 'gs-print-mobile'];
    }

    $specialNote = trim((string) ($address['special_note'] ?? ''));
    if ($specialNote !== '') {
        $lines[] = ['text' => 'Note: ' . $specialNote, 'class' => 'gs-print-note'];
    }

    return $lines;
}

function gsExtractFilters(array $source): array
{
    return [
        'search' => gsSanitizeSingleLine((string) ($source['search'] ?? ''), 100),
        'state' => gsSanitizeSingleLine((string) ($source['state'] ?? ''), 100),
        'district' => gsSanitizeSingleLine((string) ($source['district'] ?? ''), 120),
    ];
}

function gsExtractSelectedIds(string $idsValue): array
{
    $ids = [];
    foreach (explode(',', $idsValue) as $idPart) {
        $id = intval(trim($idPart));
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    return array_values(array_unique($ids));
}

function gsGetRequestPayload(): array
{
    $contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower((string) $_SERVER['CONTENT_TYPE']) : '';
    if (strpos($contentType, 'application/json') !== false) {
        $rawInput = file_get_contents('php://input');
        $decoded = json_decode($rawInput ?: '', true);
        return is_array($decoded) ? $decoded : [];
    }

    return $_POST;
}

function gsRequireValidCsrf(array $payload): void
{
    $submittedToken = isset($payload['csrf_token']) ? (string) $payload['csrf_token'] : '';
    $sessionToken = isset($_SESSION[GS_SESSION_CSRF_KEY]) ? (string) $_SESSION[GS_SESSION_CSRF_KEY] : '';

    if ($submittedToken === '' || $sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
        gsJsonResponse(false, 'Your session token is invalid. Please refresh the page and try again.', null, 419);
    }
}

function gsValidateAddressPayload(array $payload, array $masterStates): array
{
    $record = [
        'full_name' => gsSanitizeSingleLine((string) ($payload['full_name'] ?? ''), 150),
        'house_flat_no' => gsSanitizeSingleLine((string) ($payload['house_flat_no'] ?? ''), 120),
        'address' => gsSanitizeMultiline((string) ($payload['address'] ?? ''), 1200),
        'district' => gsSanitizeSingleLine((string) ($payload['district'] ?? ''), 120),
        'state' => gsSanitizeSingleLine((string) ($payload['state'] ?? ''), 100),
        'pincode' => preg_replace('/\D+/', '', (string) ($payload['pincode'] ?? '')),
        'mobile_1' => preg_replace('/\D+/', '', (string) ($payload['mobile_1'] ?? '')),
        'mobile_2' => preg_replace('/\D+/', '', (string) ($payload['mobile_2'] ?? '')),
        'special_note' => gsSanitizeMultiline((string) ($payload['special_note'] ?? ''), 500),
    ];

    $errors = [];

    if ($record['full_name'] === '') {
        $errors[] = 'Full Name is required.';
    }

    if ($record['address'] === '') {
        $errors[] = 'Complete Address is required.';
    }

    if ($record['district'] === '') {
        $errors[] = 'District is required.';
    }

    if ($record['state'] === '') {
        $errors[] = 'State is required.';
    } elseif (!in_array($record['state'], $masterStates, true)) {
        $errors[] = 'Please choose a valid Indian state or union territory.';
    }

    if (!preg_match('/^\d{6}$/', $record['pincode'])) {
        $errors[] = 'PIN Code must contain exactly 6 digits.';
    }

    foreach (['mobile_1' => 'Mobile Number 1', 'mobile_2' => 'Mobile Number 2'] as $fieldName => $label) {
        if ($record[$fieldName] !== '' && !preg_match('/^\d{10}$/', $record[$fieldName])) {
            $errors[] = $label . ' must contain exactly 10 digits.';
        }
    }

    return [
        'record' => $record,
        'errors' => $errors,
    ];
}

function gsSanitizeSingleLine(string $value, int $maxLength): string
{
    $clean = preg_replace('/\s+/', ' ', trim($value)) ?: '';
    return gsLimitString($clean, $maxLength);
}

function gsSanitizeMultiline(string $value, int $maxLength): string
{
    $normalized = preg_replace("/\r\n|\r/", "\n", trim($value)) ?: '';
    $lines = array_map(static function ($line) {
        return trim((string) $line);
    }, explode("\n", $normalized));
    $lines = array_values(array_filter($lines, static function ($line) {
        return $line !== '';
    }));
    return gsLimitString(implode("\n", $lines), $maxLength);
}

function gsLimitString(string $value, int $maxLength): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength);
    }
    return substr($value, 0, $maxLength);
}

function gsOpenConnection(): ?mysqli
{
    mysqli_report(MYSQLI_REPORT_OFF);
    $connection = mysqli_init();
    if ($connection === false) {
        logError('Guru-Shishya mysqli_init failed.');
        return null;
    }

    $connected = @mysqli_real_connect($connection, DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if (!$connected) {
        logError('Guru-Shishya DB connect error: ' . mysqli_connect_error());
        return null;
    }

    $connection->set_charset('utf8mb4');
    return $connection;
}

function gsCloseConnection(?mysqli $connection): void
{
    if ($connection instanceof mysqli) {
        $connection->close();
    }
}

function gsEnsureAddressTable(mysqli $connection): bool
{
    $sql = 'CREATE TABLE IF NOT EXISTS ' . GS_TABLE_NAME . " (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        full_name VARCHAR(150) NOT NULL,
        house_flat_no VARCHAR(120) DEFAULT NULL,
        address TEXT NOT NULL,
        district VARCHAR(120) NOT NULL,
        state VARCHAR(100) NOT NULL,
        pincode CHAR(6) NOT NULL,
        mobile_1 VARCHAR(15) DEFAULT NULL,
        mobile_2 VARCHAR(15) DEFAULT NULL,
        special_note TEXT DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_state (state),
        KEY idx_state_district (state, district),
        KEY idx_pincode (pincode),
        KEY idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    $result = $connection->query($sql);
    if ($result === false) {
        logError('Guru-Shishya table ensure error: ' . $connection->error);
        return false;
    }

    return true;
}

function gsJsonResponse(bool $success, string $message, $data = null, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json');

    $response = [
        'success' => $success,
        'message' => $message,
    ];

    if ($data !== null) {
        $response['data'] = $data;
    }

    echo json_encode($response);
    exit;
}

function gsEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function gsIsAuthenticated(): bool
{
    return !empty($_SESSION[GS_SESSION_AUTH_KEY]);
}

function gsSetFlash(string $message, string $type): void
{
    $_SESSION[GS_SESSION_FLASH_KEY] = [
        'message' => $message,
        'type' => $type,
    ];
}

function gsPullFlash(): array
{
    if (!isset($_SESSION[GS_SESSION_FLASH_KEY]) || !is_array($_SESSION[GS_SESSION_FLASH_KEY])) {
        return [];
    }

    $flash = $_SESSION[GS_SESSION_FLASH_KEY];
    unset($_SESSION[GS_SESSION_FLASH_KEY]);
    return $flash;
}

function gsRenderPrintError(string $message): void
{
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex, nofollow, noarchive">
        <title>Print Unavailable</title>
        <link rel="stylesheet" href="style.css">
    </head>
    <body class="gs-print-page">
        <main class="gs-print-sheet">
            <div class="gs-print-empty">
                <h2>Print view unavailable</h2>
                <p><?php echo gsEscape($message); ?></p>
            </div>
        </main>
    </body>
    </html>
    <?php
    exit;
}

function gsGetIndianStates(): array
{
    return [
        'Andhra Pradesh',
        'Arunachal Pradesh',
        'Assam',
        'Bihar',
        'Chhattisgarh',
        'Goa',
        'Gujarat',
        'Haryana',
        'Himachal Pradesh',
        'Jharkhand',
        'Karnataka',
        'Kerala',
        'Madhya Pradesh',
        'Maharashtra',
        'Manipur',
        'Meghalaya',
        'Mizoram',
        'Nagaland',
        'Odisha',
        'Punjab',
        'Rajasthan',
        'Sikkim',
        'Tamil Nadu',
        'Telangana',
        'Tripura',
        'Uttar Pradesh',
        'Uttarakhand',
        'West Bengal',
        'Andaman and Nicobar Islands',
        'Chandigarh',
        'Dadra and Nagar Haveli and Daman and Diu',
        'Delhi',
        'Jammu and Kashmir',
        'Ladakh',
        'Lakshadweep',
        'Puducherry',
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Guru–Shishya Raksha Bandhan Address Collection</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="<?php echo gsIsAuthenticated() ? 'gs-app-page' : 'gs-lock-page'; ?>">
    <?php if (!gsIsAuthenticated()): ?>
        <main class="gs-lock-shell">
            <section class="gs-lock-card">
                <div class="gs-lock-emblem">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
                <p class="gs-lock-eyebrow">Protected Internal Page</p>
                <h1 class="gs-lock-title">Guru–Shishya Parivaar</h1>
                <h2 class="gs-lock-subtitle">Raksha Bandhan 2026 Address Collection</h2>
                <p class="gs-lock-copy">A small gift, wrapped with love, blessings and the beautiful bond of Guru–Shishya.</p>

                <?php if (!empty($flash)): ?>
                    <div class="gs-inline-alert gs-inline-alert-<?php echo gsEscape((string) ($flash['type'] ?? 'info')); ?>">
                        <?php echo gsEscape((string) ($flash['message'] ?? '')); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="gs-lock-form">
                    <input type="hidden" name="gs_access_action" value="unlock">
                    <label class="gs-field-label" for="gsAccessCode">Access Code</label>
                    <input
                        id="gsAccessCode"
                        class="gs-field-input"
                        type="password"
                        name="access_code"
                        placeholder="Enter the secure code"
                        autocomplete="current-password"
                        required
                    >
                    <button class="gs-btn gs-btn-primary gs-btn-full" type="submit">Unlock Address Collection</button>
                </form>

                <p class="gs-lock-footnote">
                    This page is private, `noindex`, and intentionally kept outside the public EverythingEasy navigation.
                </p>
            </section>
        </main>
    <?php else: ?>
        <div class="gs-page-shell">
            <header class="gs-hero">
                <div class="gs-hero-copy">
                    <p class="gs-hero-eyebrow">Guru–Shishya Parivaar</p>
                    <h1 class="gs-hero-title">Raksha Bandhan 2026 Address Collection</h1>
                    <p class="gs-hero-message">A small gift, wrapped with love, blessings and the beautiful bond of Guru–Shishya.</p>
                    <div class="gs-hero-tags">
                        <span class="gs-hero-tag">Single-page system</span>
                        <span class="gs-hero-tag">Secure internal use</span>
                        <span class="gs-hero-tag">A4 print ready</span>
                    </div>
                </div>
                <form method="POST" class="gs-logout-form">
                    <input type="hidden" name="gs_access_action" value="logout">
                    <button class="gs-btn gs-btn-outline" type="submit">Logout</button>
                </form>
            </header>

            <?php if (!empty($flash)): ?>
                <div class="gs-inline-alert gs-inline-alert-<?php echo gsEscape((string) ($flash['type'] ?? 'info')); ?>">
                    <?php echo gsEscape((string) ($flash['message'] ?? '')); ?>
                </div>
            <?php endif; ?>

            <div id="gsNotice" class="gs-notice" hidden></div>

            <nav class="gs-tabbar" aria-label="Address collection sections">
                <button class="gs-tab-button is-active" type="button" data-gs-tab-target="add-address">Add Address</button>
                <button class="gs-tab-button" type="button" data-gs-tab-target="saved-addresses">
                    Saved Addresses
                    <span class="gs-tab-count" id="gsTabCount">0</span>
                </button>
            </nav>

            <section class="gs-tab-panel is-active" id="gsTabAddAddress" data-gs-tab-panel="add-address">
                <div class="gs-panel-grid">
                    <article class="gs-panel-card gs-panel-intro">
                        <div class="gs-panel-intro-badge">Seva Collection</div>
                        <h2 class="gs-panel-title">Add a new parcel address</h2>
                        <p class="gs-panel-copy">
                            Enter one address at a time, save it instantly, and keep collecting smoothly on mobile or desktop.
                        </p>
                        <div class="gs-stats-row">
                            <div class="gs-stat-card">
                                <span class="gs-stat-label">Total Addresses</span>
                                <strong class="gs-stat-value" id="gsTotalCollected">0</strong>
                            </div>
                            <div class="gs-stat-card">
                                <span class="gs-stat-label">Selected for Print</span>
                                <strong class="gs-stat-value" id="gsSelectedCount">0</strong>
                            </div>
                        </div>
                    </article>

                    <article class="gs-panel-card">
                        <h2 class="gs-section-heading">Address Form</h2>
                        <form id="gsAddForm" class="gs-address-form" novalidate>
                            <div class="gs-form-grid">
                                <div class="gs-field-group gs-field-full">
                                    <label class="gs-field-label" for="gsFullName">Full Name <span>*</span></label>
                                    <input class="gs-field-input" id="gsFullName" name="full_name" type="text" required>
                                </div>
                                <div class="gs-field-group">
                                    <label class="gs-field-label" for="gsHouseFlatNo">House / Flat No.</label>
                                    <input class="gs-field-input" id="gsHouseFlatNo" name="house_flat_no" type="text">
                                </div>
                                <div class="gs-field-group">
                                    <label class="gs-field-label" for="gsDistrict">District <span>*</span></label>
                                    <input class="gs-field-input" id="gsDistrict" name="district" type="text" required>
                                </div>
                                <div class="gs-field-group gs-field-full">
                                    <label class="gs-field-label" for="gsAddress">Complete Address <span>*</span></label>
                                    <textarea class="gs-field-input gs-field-textarea" id="gsAddress" name="address" rows="4" required></textarea>
                                </div>
                                <div class="gs-field-group">
                                    <label class="gs-field-label" for="gsState">State <span>*</span></label>
                                    <select class="gs-field-input" id="gsState" name="state" required>
                                        <option value="">Select State</option>
                                    </select>
                                </div>
                                <div class="gs-field-group">
                                    <label class="gs-field-label" for="gsPincode">PIN Code <span>*</span></label>
                                    <input class="gs-field-input" id="gsPincode" name="pincode" type="text" inputmode="numeric" maxlength="6" pattern="\d{6}" required>
                                </div>
                                <div class="gs-field-group">
                                    <label class="gs-field-label" for="gsMobile1">Mobile Number 1</label>
                                    <input class="gs-field-input" id="gsMobile1" name="mobile_1" type="text" inputmode="numeric" maxlength="10" pattern="\d{10}">
                                </div>
                                <div class="gs-field-group">
                                    <label class="gs-field-label" for="gsMobile2">Mobile Number 2</label>
                                    <input class="gs-field-input" id="gsMobile2" name="mobile_2" type="text" inputmode="numeric" maxlength="10" pattern="\d{10}">
                                </div>
                                <div class="gs-field-group gs-field-full">
                                    <label class="gs-field-label" for="gsSpecialNote">Special Note</label>
                                    <textarea class="gs-field-input gs-field-textarea" id="gsSpecialNote" name="special_note" rows="3"></textarea>
                                </div>
                            </div>

                            <div class="gs-form-actions">
                                <button class="gs-btn gs-btn-primary" type="submit" id="gsSaveButton">
                                    Save Address ❤️
                                </button>
                            </div>
                        </form>
                    </article>
                </div>
            </section>

            <section class="gs-tab-panel" id="gsTabSavedAddresses" data-gs-tab-panel="saved-addresses">
                <article class="gs-panel-card">
                    <div class="gs-manage-header">
                        <div>
                            <p class="gs-manage-eyebrow">Saved Addresses</p>
                            <h2 class="gs-section-heading">Address Management</h2>
                            <p class="gs-manage-summary" id="gsManageSummary">0 Addresses Collected</p>
                        </div>
                        <div class="gs-manage-actions">
                            <button class="gs-btn gs-btn-outline" type="button" id="gsRefreshButton">Refresh</button>
                            <button class="gs-btn gs-btn-outline" type="button" id="gsPrintAllButton">Print All</button>
                            <button class="gs-btn gs-btn-primary" type="button" id="gsPrintSelectedButton" disabled>Print Selected</button>
                        </div>
                    </div>

                    <div class="gs-filter-bar">
                        <div class="gs-filter-field">
                            <label class="gs-field-label" for="gsSearchInput">Search</label>
                            <input class="gs-field-input" id="gsSearchInput" type="search" placeholder="Search name, address, PIN or mobile">
                        </div>
                        <div class="gs-filter-field">
                            <label class="gs-field-label" for="gsFilterState">State</label>
                            <select class="gs-field-input" id="gsFilterState">
                                <option value="">All States</option>
                            </select>
                        </div>
                        <div class="gs-filter-field">
                            <label class="gs-field-label" for="gsFilterDistrict">District</label>
                            <select class="gs-field-input" id="gsFilterDistrict" disabled>
                                <option value="">All Districts</option>
                            </select>
                        </div>
                        <div class="gs-filter-field">
                            <label class="gs-field-label" for="gsPageSize">Per Page</label>
                            <select class="gs-field-input" id="gsPageSize">
                                <option value="10" selected>10</option>
                                <option value="25">25</option>
                                <option value="50">50</option>
                            </select>
                        </div>
                    </div>

                    <div class="gs-selection-bar">
                        <span id="gsSelectionSummary">No addresses selected</span>
                        <button class="gs-selection-clear" type="button" id="gsClearSelectionButton">Clear Selection</button>
                    </div>

                    <div class="gs-table-wrap">
                        <table class="gs-address-table">
                            <thead>
                                <tr>
                                    <th>
                                        <label class="gs-checkbox-wrap gs-checkbox-head">
                                            <input type="checkbox" id="gsSelectAllVisible">
                                            <span>Select</span>
                                        </label>
                                    </th>
                                    <th>Name</th>
                                    <th>Address</th>
                                    <th>District</th>
                                    <th>State</th>
                                    <th>PIN</th>
                                    <th>Mobile</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="gsTableBody">
                                <tr>
                                    <td colspan="8" class="gs-table-empty">Loading saved addresses...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="gs-table-footer">
                        <div class="gs-table-meta" id="gsTableMeta">Loading saved addresses...</div>
                        <div class="gs-pagination" id="gsPagination"></div>
                    </div>
                </article>
            </section>
        </div>

        <div class="gs-modal" id="gsEditModal" hidden>
            <div class="gs-modal-backdrop" data-gs-close-edit-modal></div>
            <div class="gs-modal-dialog">
                <div class="gs-modal-header">
                    <div>
                        <p class="gs-modal-eyebrow">Edit Address</p>
                        <h2 class="gs-modal-title">Update saved details</h2>
                    </div>
                    <button class="gs-modal-close" type="button" data-gs-close-edit-modal aria-label="Close edit modal">×</button>
                </div>

                <form id="gsEditForm" class="gs-address-form gs-edit-form" novalidate>
                    <input type="hidden" id="gsEditId" name="id">
                    <div class="gs-form-grid">
                        <div class="gs-field-group gs-field-full">
                            <label class="gs-field-label" for="gsEditFullName">Full Name <span>*</span></label>
                            <input class="gs-field-input" id="gsEditFullName" name="full_name" type="text" required>
                        </div>
                        <div class="gs-field-group">
                            <label class="gs-field-label" for="gsEditHouseFlatNo">House / Flat No.</label>
                            <input class="gs-field-input" id="gsEditHouseFlatNo" name="house_flat_no" type="text">
                        </div>
                        <div class="gs-field-group">
                            <label class="gs-field-label" for="gsEditDistrict">District <span>*</span></label>
                            <input class="gs-field-input" id="gsEditDistrict" name="district" type="text" required>
                        </div>
                        <div class="gs-field-group gs-field-full">
                            <label class="gs-field-label" for="gsEditAddress">Complete Address <span>*</span></label>
                            <textarea class="gs-field-input gs-field-textarea" id="gsEditAddress" name="address" rows="4" required></textarea>
                        </div>
                        <div class="gs-field-group">
                            <label class="gs-field-label" for="gsEditState">State <span>*</span></label>
                            <select class="gs-field-input" id="gsEditState" name="state" required>
                                <option value="">Select State</option>
                            </select>
                        </div>
                        <div class="gs-field-group">
                            <label class="gs-field-label" for="gsEditPincode">PIN Code <span>*</span></label>
                            <input class="gs-field-input" id="gsEditPincode" name="pincode" type="text" inputmode="numeric" maxlength="6" pattern="\d{6}" required>
                        </div>
                        <div class="gs-field-group">
                            <label class="gs-field-label" for="gsEditMobile1">Mobile Number 1</label>
                            <input class="gs-field-input" id="gsEditMobile1" name="mobile_1" type="text" inputmode="numeric" maxlength="10" pattern="\d{10}">
                        </div>
                        <div class="gs-field-group">
                            <label class="gs-field-label" for="gsEditMobile2">Mobile Number 2</label>
                            <input class="gs-field-input" id="gsEditMobile2" name="mobile_2" type="text" inputmode="numeric" maxlength="10" pattern="\d{10}">
                        </div>
                        <div class="gs-field-group gs-field-full">
                            <label class="gs-field-label" for="gsEditSpecialNote">Special Note</label>
                            <textarea class="gs-field-input gs-field-textarea" id="gsEditSpecialNote" name="special_note" rows="3"></textarea>
                        </div>
                    </div>

                    <div class="gs-form-actions">
                        <button class="gs-btn gs-btn-outline" type="button" data-gs-close-edit-modal>Cancel</button>
                        <button class="gs-btn gs-btn-primary" type="submit" id="gsUpdateButton">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="gs-modal" id="gsDeleteModal" hidden>
            <div class="gs-modal-backdrop" data-gs-close-delete-modal></div>
            <div class="gs-modal-dialog gs-modal-dialog-sm">
                <div class="gs-modal-header">
                    <div>
                        <p class="gs-modal-eyebrow">Delete Address</p>
                        <h2 class="gs-modal-title">Delete this address?</h2>
                    </div>
                    <button class="gs-modal-close" type="button" data-gs-close-delete-modal aria-label="Close delete modal">×</button>
                </div>
                <div class="gs-delete-copy">
                    <p>This address will be permanently removed.</p>
                    <p class="gs-delete-target" id="gsDeleteTarget">Selected address</p>
                </div>
                <div class="gs-form-actions">
                    <button class="gs-btn gs-btn-outline" type="button" data-gs-close-delete-modal>Cancel</button>
                    <button class="gs-btn gs-btn-danger" type="button" id="gsConfirmDeleteButton">Delete</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script>
        window.GS_APP_CONFIG = <?php echo json_encode($appConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="script.js"></script>
</body>
</html>
