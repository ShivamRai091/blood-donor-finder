<?php
declare(strict_types=1);

/**
 * Milestone 3: bounded, privacy-aware donor directory search.
 * Search results are intentionally public; never return private account fields.
 */
const BDF_DONOR_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
const BDF_DONOR_PAGE_SIZE = 12;
const BDF_DONOR_MAX_PAGE = 100;
const BDF_DONOR_SORTS = ['name', 'city', 'recent'];

/** Invalid input must not silently broaden a filtered search. */
function bdf_donor_search_filters(array $query): array {
    $errors = [];
    $group = $query['blood_group'] ?? '';
    if (!is_string($group) || ($group !== '' && !in_array($group, BDF_DONOR_GROUPS, true))) {
        $errors[] = 'Select a valid blood group.';
        $group = '';
    }
    $city = $query['city'] ?? '';
    if (!is_string($city)) {
        $errors[] = 'Enter a valid city.';
        $city = '';
    } else {
        $city = trim($city);
        if (strlen($city) > 100 || preg_match('/[\x00-\x1F\x7F]/', $city)) {
            $errors[] = 'City must be at most 100 characters and contain no control characters.';
            $city = '';
        }
    }
    $sort = $query['sort'] ?? 'name';
    if (!is_string($sort) || !in_array($sort, BDF_DONOR_SORTS, true)) {
        $errors[] = 'Select a valid sort order.';
        $sort = 'name';
    }
    $rawPage = $query['page'] ?? '1';
    if (!is_string($rawPage) && !is_int($rawPage)) {
        $errors[] = 'Invalid result page.';
        $rawPage = '1';
    }
    $pageString = (string)$rawPage;
    if (!preg_match('/^[1-9][0-9]{0,2}$/D', $pageString)
        || (int)$pageString > BDF_DONOR_MAX_PAGE) {
        $errors[] = 'Invalid result page.';
        $pageString = '1';
    }
    return [
        'blood_group' => $group,
        'city' => $city,
        'page' => (int)$pageString,
        'sort' => $sort,
        'errors' => $errors,
    ];
}

/** Escapes LIKE wildcards so a visitor's city input is treated literally. */
function bdf_donor_city_pattern(string $city): string {
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $city) . '%';
}

/** Returns 12 donors and a has_more marker without calculating private totals. */
function bdf_search_available_donors(PDO $pdo, array $filters): array {
    if (!empty($filters['errors'])) {
        return ['donors' => [], 'has_more' => false];
    }
    $page = $filters['page'];
    if (!is_int($page) || $page < 1 || $page > BDF_DONOR_MAX_PAGE) {
        throw new InvalidArgumentException('Invalid page.');
    }
    $sql = 'SELECT full_name,blood_group,city,phone,share_phone_publicly,availability
            FROM donors WHERE availability = :availability';
    $params = ['availability' => 'Available'];
    if ($filters['blood_group'] !== '') {
        $sql .= ' AND blood_group = :blood_group';
        $params['blood_group'] = $filters['blood_group'];
    }
    if ($filters['city'] !== '') {
        $sql .= ' AND city ILIKE :city';
        $params['city'] = bdf_donor_city_pattern($filters['city']);
    }
    // ORDER BY can only use fixed SQL clauses selected from this whitelist.
    $orders = [
        'name' => 'full_name ASC,city ASC,id ASC',
        'city' => 'city ASC,full_name ASC,id ASC',
        'recent' => 'created_at DESC,id DESC',
    ];
    $sort = $filters['sort'] ?? 'name';
    if (!is_string($sort) || !array_key_exists($sort, $orders)) {
        throw new InvalidArgumentException('Invalid sort.');
    }
    $sql .= ' ORDER BY ' . $orders[$sort] . ' LIMIT :limit OFFSET :offset';
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', BDF_DONOR_PAGE_SIZE + 1, PDO::PARAM_INT);
    $stmt->bindValue(':offset', ($page - 1) * BDF_DONOR_PAGE_SIZE, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return [
        'donors' => array_slice($rows, 0, BDF_DONOR_PAGE_SIZE),
        'has_more' => count($rows) > BDF_DONOR_PAGE_SIZE,
    ];
}

/** Only expose a phone if consent is explicitly true. */
function bdf_donor_public_phone(array $donor): ?string {
    if (!in_array($donor['share_phone_publicly'] ?? null, [true, 't', '1', 1], true)) {
        return null;
    }
    $phone = $donor['phone'] ?? null;
    return is_string($phone) && preg_match('/^\\+?[0-9]{10,15}$/D', $phone) ? $phone : null;
}

/** Canonical query string for pagination links; excludes unexpected user parameters. */
function bdf_donor_page_query(array $filters, int $page): string {
    if ($page < 1 || $page > BDF_DONOR_MAX_PAGE) {
        throw new InvalidArgumentException('Invalid page.');
    }
    return http_build_query([
        'blood_group' => $filters['blood_group'],
        'city' => $filters['city'],
        'sort' => $filters['sort'] ?? 'name',
        'page' => $page,
    ], '', '&', PHP_QUERY_RFC3986);
}
