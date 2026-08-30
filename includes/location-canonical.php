<?php

if (!function_exists('eeLocationNormalizeValue')) {
  function eeLocationNormalizeValue($value)
  {
    return strtolower(trim((string) $value));
  }
}

if (!function_exists('eeLocationGroupKey')) {
  function eeLocationGroupKey(array $row)
  {
    return eeLocationNormalizeValue($row['location_name'] ?? '')
      . '||' . eeLocationNormalizeValue($row['city_name'] ?? '')
      . '||' . eeLocationNormalizeValue($row['state'] ?? '');
  }
}

if (!function_exists('eeLocationIntentFromSlug')) {
  function eeLocationIntentFromSlug($slug)
  {
    $slug = eeLocationNormalizeValue($slug);

    if ($slug === '') {
      return 'other';
    }

    foreach (['wordpress', 'laravel', 'php'] as $term) {
      if (strpos($slug, $term) !== false) {
        return 'platform';
      }
    }

    foreach (['ecommerce', 'e-commerce'] as $term) {
      if (strpos($slug, $term) !== false) {
        return 'commerce';
      }
    }

    foreach ([
      'web-development',
      'website-development',
      'website-design',
      'website-designer',
      'website-developer',
      'web-developer',
      'website-company',
      'website-company',
    ] as $term) {
      if (strpos($slug, $term) !== false) {
        return 'general';
      }
    }

    return 'other';
  }
}

if (!function_exists('eeLocationSlugRank')) {
  function eeLocationSlugRank(array $row)
  {
    $slug = trim((string) ($row['slug'] ?? ''));
    $slugLower = strtolower($slug);
    $intent = eeLocationIntentFromSlug($slugLower);

    $score = 200;
    $patterns = [
      '/^web-development-company-in-[a-z0-9-]+$/' => 0,
      '/^website-development-company-in-[a-z0-9-]+$/' => 2,
      '/^web-development-[a-z0-9-]+$/' => 4,
      '/^website-development-in-[a-z0-9-]+$/' => 6,
      '/^website-design-company-in-[a-z0-9-]+$/' => 8,
      '/^website-designer-in-[a-z0-9-]+$/' => 10,
      '/^website-developer-in-[a-z0-9-]+$/' => 12,
      '/^web-developer-in-[a-z0-9-]+$/' => 14,
    ];

    foreach ($patterns as $pattern => $rank) {
      if (preg_match($pattern, $slugLower)) {
        $score = $rank;
        break;
      }
    }

    if ($intent === 'commerce') {
      $score += 60;
    } elseif ($intent === 'platform') {
      $score += 80;
    } elseif ($intent === 'other') {
      $score += 40;
    }

    $modifierPenalties = [
      'affordable' => 20,
      'cheap' => 20,
      'best' => 18,
      'freelance' => 18,
      'near-me' => 18,
      'near-area' => 18,
      'in-area' => 16,
      'low-cost' => 16,
      'corporate' => 8,
      'custom' => 8,
      'dynamic' => 8,
      'professional' => 8,
      'responsive' => 8,
      'small-business' => 8,
      'startup' => 8,
      'hire' => 8,
    ];

    foreach ($modifierPenalties as $term => $penalty) {
      if (strpos($slugLower, $term) !== false) {
        $score += $penalty;
      }
    }

    if ($slug !== $slugLower) {
      $score += 10;
    }

    $metaTitle = trim((string) ($row['meta_title'] ?? ''));
    $h1Title = trim((string) ($row['h1_title'] ?? ''));

    if ($metaTitle === '') {
      $score += 5;
    }

    if ($h1Title === '') {
      $score += 5;
    }

    $score += substr_count($slugLower, '-');

    return $score;
  }
}

if (!function_exists('eeChooseCanonicalLocationRow')) {
  function eeChooseCanonicalLocationRow(array $rows)
  {
    if (empty($rows)) {
      return null;
    }

    usort($rows, function ($left, $right) {
      $leftRank = eeLocationSlugRank($left);
      $rightRank = eeLocationSlugRank($right);

      if ($leftRank !== $rightRank) {
        return $leftRank <=> $rightRank;
      }

      $leftUpdated = strtotime((string) ($left['updated_at'] ?? '')) ?: 0;
      $rightUpdated = strtotime((string) ($right['updated_at'] ?? '')) ?: 0;

      if ($leftUpdated !== $rightUpdated) {
        return $rightUpdated <=> $leftUpdated;
      }

      return (int) ($left['id'] ?? 0) <=> (int) ($right['id'] ?? 0);
    });

    return $rows[0];
  }
}

if (!function_exists('eeLocationCanRedirectToCanonical')) {
  function eeLocationCanRedirectToCanonical(array $currentRow, array $canonicalRow)
  {
    $currentSlug = eeLocationNormalizeValue($currentRow['slug'] ?? '');
    $canonicalSlug = eeLocationNormalizeValue($canonicalRow['slug'] ?? '');

    if ($currentSlug === '' || $currentSlug === $canonicalSlug) {
      return false;
    }

    return eeLocationIntentFromSlug($currentSlug) === 'general'
      && eeLocationIntentFromSlug($canonicalSlug) === 'general';
  }
}

if (!function_exists('eeFetchLocationGroupRows')) {
  function eeFetchLocationGroupRows($conn, $tableSql, array $currentRow)
  {
    $locationName = eeLocationNormalizeValue($currentRow['location_name'] ?? '');
    $cityName = eeLocationNormalizeValue($currentRow['city_name'] ?? '');
    $state = eeLocationNormalizeValue($currentRow['state'] ?? '');

    if ($locationName === '' || $cityName === '' || $state === '') {
      return [];
    }

    $stmt = $conn->prepare(
      'SELECT id, slug, location_name, city_name, state, meta_title, h1_title, robots, updated_at
       FROM ' . $tableSql . '
       WHERE status = 1
         AND LOWER(TRIM(location_name)) = ?
         AND LOWER(TRIM(city_name)) = ?
         AND LOWER(TRIM(state)) = ?
       ORDER BY id ASC'
    );

    if ($stmt === false) {
      return [];
    }

    $stmt->bind_param('sss', $locationName, $cityName, $state);

    if (!$stmt->execute()) {
      $stmt->close();
      return [];
    }

    $result = $stmt->get_result();
    $rows = [];

    while ($row = $result->fetch_assoc()) {
      $rows[] = $row;
    }

    $stmt->close();

    return $rows;
  }
}

if (!function_exists('eeFetchCanonicalLocationRow')) {
  function eeFetchCanonicalLocationRow($conn, $tableSql, array $currentRow)
  {
    $rows = eeFetchLocationGroupRows($conn, $tableSql, $currentRow);
    return eeChooseCanonicalLocationRow($rows);
  }
}

if (!function_exists('eeFetchCanonicalLocationRows')) {
  function eeFetchCanonicalLocationRows($conn, $tableName)
  {
    $stmt = $conn->prepare(
      'SELECT id, slug, location_name, city_name, state, meta_title, h1_title, robots, updated_at
       FROM `' . trim((string) $tableName) . '`
       WHERE status = 1
       ORDER BY id ASC'
    );

    if ($stmt === false) {
      return [];
    }

    if (!$stmt->execute()) {
      $stmt->close();
      return [];
    }

    $result = $stmt->get_result();
    $grouped = [];

    while ($row = $result->fetch_assoc()) {
      $groupKey = eeLocationGroupKey($row);
      if ($groupKey === '||||') {
        continue;
      }

      if (!isset($grouped[$groupKey])) {
        $grouped[$groupKey] = [];
      }

      $grouped[$groupKey][] = $row;
    }

    $stmt->close();

    $canonicalRows = [];

    foreach ($grouped as $rows) {
      $canonicalRow = eeChooseCanonicalLocationRow($rows);
      if ($canonicalRow !== null) {
        $canonicalRows[] = $canonicalRow;
      }
    }

    return $canonicalRows;
  }
}
