<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

const BNF_TABLE = 'bnf_code_current_202605_version_90';

try {
    $action = $_GET['action'] ?? 'stats';

    if ($action === 'stats') {
        json_response(['status' => true, 'data' => stats()]);
    }

    if ($action === 'tree') {
        json_response(['status' => true, 'data' => tree()]);
    }

    if ($action === 'items') {
        json_response(['status' => true, 'data' => items()]);
    }

    if ($action === 'suggest') {
        json_response(['status' => true, 'data' => suggest()]);
    }

    if ($action === 'detail') {
        json_response(['status' => true, 'data' => detail()]);
    }

    if ($action === 'brand_links') {
        json_response(['status' => true, 'data' => brand_links()]);
    }

    if ($action === 'brand_suggest') {
        json_response(['status' => true, 'data' => brand_suggest()]);
    }

    if ($action === 'brand_link_save') {
        json_response(['status' => true, 'data' => brand_link_save()]);
    }

    if ($action === 'brand_link_delete') {
        json_response(['status' => true, 'data' => brand_link_delete()]);
    }

    json_response(['status' => false, 'message' => 'Unknown action'], 404);
} catch (Throwable $error) {
    json_response([
        'status' => false,
        'message' => $error->getMessage(),
    ], 500);
}

function stats(): array
{
    $pdo = bnf_db();
    $sql = '
        SELECT
            COUNT(*) AS presentations,
            COUNT(DISTINCT `BNF_CHAPTER_CODE`) AS chapters,
            COUNT(DISTINCT `BNF_SECTION_CODE`) AS sections,
            COUNT(DISTINCT `BNF_PARAGRAPH_CODE`) AS paragraphs,
            COUNT(DISTINCT `BNF_SUBPARAGRAPH_CODE`) AS subparagraphs,
            COUNT(DISTINCT `BNF_CHEMICAL_SUBSTANCE_CODE`) AS substances,
            COUNT(DISTINCT `BNF_PRODUCT_CODE`) AS products,
            MIN(`YEAR_MONTH`) AS first_month,
            MAX(`YEAR_MONTH`) AS latest_month
        FROM `' . BNF_TABLE . '`
    ';

    return $pdo->query($sql)->fetch() ?: [];
}

function tree(): array
{
    $pdo = bnf_db();
    $sql = '
        SELECT
            `BNF_CHAPTER_CODE`, `BNF_CHAPTER`,
            `BNF_SECTION_CODE`, `BNF_SECTION`,
            `BNF_PARAGRAPH_CODE`, `BNF_PARAGRAPH`,
            `BNF_SUBPARAGRAPH_CODE`, `BNF_SUBPARAGRAPH`,
            `BNF_CHEMICAL_SUBSTANCE_CODE`, `BNF_CHEMICAL_SUBSTANCE`,
            COUNT(*) AS item_count
        FROM `' . BNF_TABLE . '`
        GROUP BY
            `BNF_CHAPTER_CODE`, `BNF_CHAPTER`,
            `BNF_SECTION_CODE`, `BNF_SECTION`,
            `BNF_PARAGRAPH_CODE`, `BNF_PARAGRAPH`,
            `BNF_SUBPARAGRAPH_CODE`, `BNF_SUBPARAGRAPH`,
            `BNF_CHEMICAL_SUBSTANCE_CODE`, `BNF_CHEMICAL_SUBSTANCE`
        ORDER BY
            `BNF_CHAPTER_CODE`, `BNF_SECTION_CODE`, `BNF_PARAGRAPH_CODE`,
            `BNF_SUBPARAGRAPH_CODE`, `BNF_CHEMICAL_SUBSTANCE`
    ';

    $chapters = [];

    foreach ($pdo->query($sql) as $row) {
        $chapterCode = (string) $row['BNF_CHAPTER_CODE'];
        $sectionCode = (string) $row['BNF_SECTION_CODE'];
        $paragraphCode = (string) $row['BNF_PARAGRAPH_CODE'];
        $subparagraphCode = (string) $row['BNF_SUBPARAGRAPH_CODE'];
        $substanceCode = (string) $row['BNF_CHEMICAL_SUBSTANCE_CODE'];
        $count = (int) $row['item_count'];

        if (!isset($chapters[$chapterCode])) {
            $chapters[$chapterCode] = node('chapter', $chapterCode, $row['BNF_CHAPTER']);
        }
        add_count($chapters[$chapterCode], $count);

        if (!isset($chapters[$chapterCode]['children'][$sectionCode])) {
            $chapters[$chapterCode]['children'][$sectionCode] = node('section', $sectionCode, $row['BNF_SECTION']);
        }
        add_count($chapters[$chapterCode]['children'][$sectionCode], $count);

        if (!isset($chapters[$chapterCode]['children'][$sectionCode]['children'][$paragraphCode])) {
            $chapters[$chapterCode]['children'][$sectionCode]['children'][$paragraphCode] = node('paragraph', $paragraphCode, $row['BNF_PARAGRAPH']);
        }
        add_count($chapters[$chapterCode]['children'][$sectionCode]['children'][$paragraphCode], $count);

        if (!isset($chapters[$chapterCode]['children'][$sectionCode]['children'][$paragraphCode]['children'][$subparagraphCode])) {
            $chapters[$chapterCode]['children'][$sectionCode]['children'][$paragraphCode]['children'][$subparagraphCode] = node('subparagraph', $subparagraphCode, $row['BNF_SUBPARAGRAPH']);
        }
        add_count($chapters[$chapterCode]['children'][$sectionCode]['children'][$paragraphCode]['children'][$subparagraphCode], $count);

        if (!isset($chapters[$chapterCode]['children'][$sectionCode]['children'][$paragraphCode]['children'][$subparagraphCode]['children'][$substanceCode])) {
            $chapters[$chapterCode]['children'][$sectionCode]['children'][$paragraphCode]['children'][$subparagraphCode]['children'][$substanceCode] = node('substance', $substanceCode, $row['BNF_CHEMICAL_SUBSTANCE']);
        }
        add_count($chapters[$chapterCode]['children'][$sectionCode]['children'][$paragraphCode]['children'][$subparagraphCode]['children'][$substanceCode], $count);
    }

    return normalize_children(array_values($chapters));
}

function node(string $type, string $code, string $name): array
{
    return [
        'type' => $type,
        'code' => $code,
        'name' => $name,
        'count' => 0,
        'children' => [],
    ];
}

function add_count(array &$node, int $count): void
{
    $node['count'] += $count;
}

function normalize_children(array $nodes): array
{
    foreach ($nodes as &$node) {
        $node['children'] = normalize_children(array_values($node['children']));
    }
    unset($node);

    return $nodes;
}

function items(): array
{
    $pdo = bnf_db();
    $type = $_GET['type'] ?? '';
    $code = trim((string) ($_GET['code'] ?? ''));
    $query = trim((string) ($_GET['q'] ?? ''));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = min(100, max(10, (int) ($_GET['limit'] ?? 40)));
    $offset = ($page - 1) * $limit;

    [$whereSql, $params] = filter_sql($type, $code, $query);

    $countSql = 'SELECT COUNT(*) FROM `' . BNF_TABLE . '` ' . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $orderSql = '`BNF_PRODUCT`, `BNF_PRESENTATION`';
    if ($query !== '') {
        $orderSql = '
            CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM `bnf_brand_links` rl
                    INNER JOIN `brands` rb ON rb.`id` = rl.`brand_id`
                    WHERE rl.`bnf_presentation_code` = `' . BNF_TABLE . '`.`BNF_PRESENTATION_CODE`
                      AND rb.`brand_name` = :rank_brand_exact
                ) THEN 0
                WHEN EXISTS (
                    SELECT 1
                    FROM `bnf_brand_links` rl
                    INNER JOIN `brands` rb ON rb.`id` = rl.`brand_id`
                    WHERE rl.`bnf_presentation_code` = `' . BNF_TABLE . '`.`BNF_PRESENTATION_CODE`
                      AND rb.`brand_name` LIKE :rank_brand_prefix
                ) THEN 1
                WHEN `BNF_PRODUCT` = :rank_product_exact THEN 2
                WHEN `BNF_PRODUCT` LIKE :rank_product_prefix THEN 3
                WHEN `BNF_PRESENTATION` LIKE :rank_presentation_prefix THEN 4
                WHEN `BNF_CHEMICAL_SUBSTANCE` = :rank_substance_exact THEN 5
                WHEN `BNF_CHEMICAL_SUBSTANCE` LIKE :rank_substance_prefix THEN 6
                ELSE 7
            END,
            `BNF_PRODUCT`,
            `BNF_PRESENTATION`
        ';
        $params[':rank_brand_exact'] = $query;
        $params[':rank_brand_prefix'] = $query . '%';
        $params[':rank_substance_exact'] = $query;
        $params[':rank_product_exact'] = $query;
        $params[':rank_product_prefix'] = $query . '%';
        $params[':rank_substance_prefix'] = $query . '%';
        $params[':rank_presentation_prefix'] = $query . '%';
    }

    $sql = '
        SELECT
            `YEAR_MONTH`, `BNF_CHAPTER`, `BNF_CHAPTER_CODE`,
            `BNF_SECTION`, `BNF_SECTION_CODE`,
            `BNF_PARAGRAPH`, `BNF_PARAGRAPH_CODE`,
            `BNF_SUBPARAGRAPH`, `BNF_SUBPARAGRAPH_CODE`,
            `BNF_CHEMICAL_SUBSTANCE`, `BNF_CHEMICAL_SUBSTANCE_CODE`,
            `BNF_PRODUCT`, `BNF_PRODUCT_CODE`,
            `BNF_PRESENTATION`, `BNF_PRESENTATION_CODE`,
            (
                SELECT GROUP_CONCAT(DISTINCT b.`brand_name` ORDER BY b.`brand_name` SEPARATOR \', \')
                FROM `bnf_brand_links` l
                INNER JOIN `brands` b ON b.`id` = l.`brand_id`
                WHERE l.`bnf_presentation_code` = `' . BNF_TABLE . '`.`BNF_PRESENTATION_CODE`
            ) AS `BRAND_NAMES`
        FROM `' . BNF_TABLE . '`
        ' . $whereSql . '
        ORDER BY ' . $orderSql . '
        LIMIT :limit OFFSET :offset
    ';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'items' => $stmt->fetchAll(),
        'total' => $total,
        'page' => $page,
        'limit' => $limit,
        'pages' => (int) ceil($total / $limit),
    ];
}

function detail(): ?array
{
    $code = trim((string) ($_GET['code'] ?? ''));

    if ($code === '') {
        throw new InvalidArgumentException('Presentation code is required.');
    }

    $pdo = bnf_db();
    $stmt = $pdo->prepare('
        SELECT *
        FROM `' . BNF_TABLE . '`
        WHERE `BNF_PRESENTATION_CODE` = :code
        LIMIT 1
    ');
    $stmt->execute([':code' => $code]);
    $row = $stmt->fetch();

    return $row ?: null;
}

function suggest(): array
{
    $query = trim((string) ($_GET['q'] ?? ''));
    $limit = min(20, max(5, (int) ($_GET['limit'] ?? 12)));

    if (strlen($query) < 2) {
        return [];
    }

    $contains = '%' . $query . '%';
    $prefix = $query . '%';
    $pdo = bnf_db();
    $sql = '
        SELECT
            `BNF_PRESENTATION`, `BNF_PRESENTATION_CODE`,
            `BNF_PRODUCT`, `BNF_PRODUCT_CODE`,
            `BNF_CHEMICAL_SUBSTANCE`, `BNF_CHEMICAL_SUBSTANCE_CODE`,
            `BNF_CHAPTER`, `BNF_CHAPTER_CODE`,
            `BNF_SECTION`, `BNF_SECTION_CODE`,
            (
                SELECT GROUP_CONCAT(DISTINCT b.`brand_name` ORDER BY b.`brand_name` SEPARATOR \', \')
                FROM `bnf_brand_links` l
                INNER JOIN `brands` b ON b.`id` = l.`brand_id`
                WHERE l.`bnf_presentation_code` = `' . BNF_TABLE . '`.`BNF_PRESENTATION_CODE`
            ) AS `BRAND_NAMES`
        FROM `' . BNF_TABLE . '`
        WHERE
            `BNF_PRESENTATION` LIKE :contains_presentation OR
            `BNF_PRESENTATION_CODE` LIKE :contains_presentation_code OR
            `BNF_PRODUCT` LIKE :contains_product OR
            `BNF_PRODUCT_CODE` LIKE :contains_product_code OR
            `BNF_CHEMICAL_SUBSTANCE` LIKE :contains_substance OR
            `BNF_CHEMICAL_SUBSTANCE_CODE` LIKE :contains_substance_code OR
            EXISTS (
                SELECT 1
                FROM `bnf_brand_links` sl
                INNER JOIN `brands` sb ON sb.`id` = sl.`brand_id`
                WHERE sl.`bnf_presentation_code` = `' . BNF_TABLE . '`.`BNF_PRESENTATION_CODE`
                  AND (
                    sb.`brand_name` LIKE :contains_brand OR
                    sb.`manufacturer` LIKE :contains_manufacturer OR
                    sb.`country` LIKE :contains_country
                  )
            )
        ORDER BY
            CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM `bnf_brand_links` rl
                    INNER JOIN `brands` rb ON rb.`id` = rl.`brand_id`
                    WHERE rl.`bnf_presentation_code` = `' . BNF_TABLE . '`.`BNF_PRESENTATION_CODE`
                      AND rb.`brand_name` = :exact_brand
                ) THEN 0
                WHEN EXISTS (
                    SELECT 1
                    FROM `bnf_brand_links` rl
                    INNER JOIN `brands` rb ON rb.`id` = rl.`brand_id`
                    WHERE rl.`bnf_presentation_code` = `' . BNF_TABLE . '`.`BNF_PRESENTATION_CODE`
                      AND rb.`brand_name` LIKE :prefix_brand
                ) THEN 1
                WHEN `BNF_PRODUCT` = :exact_product THEN 2
                WHEN `BNF_PRODUCT` LIKE :prefix_product THEN 3
                WHEN `BNF_PRESENTATION` LIKE :prefix_presentation THEN 4
                WHEN `BNF_CHEMICAL_SUBSTANCE` = :exact_substance THEN 5
                WHEN `BNF_CHEMICAL_SUBSTANCE` LIKE :prefix_substance THEN 6
                WHEN `BNF_PRESENTATION_CODE` LIKE :prefix_presentation_code THEN 7
                ELSE 8
            END,
            `BNF_PRODUCT`,
            `BNF_PRESENTATION`
        LIMIT :limit
    ';

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':contains_presentation', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_presentation_code', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_product', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_product_code', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_substance', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_substance_code', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_brand', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_manufacturer', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_country', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':exact_brand', $query, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_brand', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':exact_substance', $query, PDO::PARAM_STR);
    $stmt->bindValue(':exact_product', $query, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_presentation', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_product', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_substance', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_presentation_code', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

function brand_links(): array
{
    $code = trim((string) ($_GET['code'] ?? ''));

    if ($code === '') {
        throw new InvalidArgumentException('Presentation code is required.');
    }

    $pdo = bnf_db();
    $stmt = $pdo->prepare('
        SELECT
            l.`id`, l.`bnf_presentation_code`, l.`brand_id`,
            l.`pack_size`, l.`registration_no`, l.`remark`, l.`is_active`,
            b.`brand_name`, b.`manufacturer`, b.`country`
        FROM `bnf_brand_links` l
        INNER JOIN `brands` b ON b.`id` = l.`brand_id`
        WHERE l.`bnf_presentation_code` = :code
        ORDER BY l.`is_active` DESC, b.`brand_name`, b.`manufacturer`
    ');
    $stmt->execute([':code' => $code]);

    return $stmt->fetchAll();
}

function brand_suggest(): array
{
    $query = trim((string) ($_GET['q'] ?? ''));
    $limit = min(20, max(5, (int) ($_GET['limit'] ?? 10)));

    if (strlen($query) < 2) {
        return [];
    }

    $pdo = bnf_db();
    $contains = '%' . $query . '%';
    $prefix = $query . '%';
    $stmt = $pdo->prepare('
        SELECT `id`, `brand_name`, `manufacturer`, `country`
        FROM `brands`
        WHERE
            `brand_name` LIKE :contains_brand OR
            `manufacturer` LIKE :contains_manufacturer OR
            `country` LIKE :contains_country
        ORDER BY
            CASE
                WHEN `brand_name` = :exact_brand THEN 0
                WHEN `brand_name` LIKE :prefix_brand THEN 1
                ELSE 2
            END,
            `brand_name`, `manufacturer`
        LIMIT :limit
    ');
    $stmt->bindValue(':contains_brand', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_manufacturer', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':contains_country', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':exact_brand', $query, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_brand', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

function brand_link_save(): array
{
    $payload = read_json_payload();
    $code = trim((string) ($payload['bnf_presentation_code'] ?? ''));
    $linkId = (int) ($payload['id'] ?? 0);
    $brandId = (int) ($payload['brand_id'] ?? 0);
    $brandName = clean_nullable($payload['brand_name'] ?? '');
    $manufacturer = clean_nullable($payload['manufacturer'] ?? '');
    $country = clean_nullable($payload['country'] ?? '');
    $packSize = clean_nullable($payload['pack_size'] ?? '');
    $registrationNo = clean_nullable($payload['registration_no'] ?? '');
    $remark = clean_nullable($payload['remark'] ?? '');
    $isActive = array_key_exists('is_active', $payload) ? (int) (bool) $payload['is_active'] : 1;

    if ($code === '') {
        throw new InvalidArgumentException('Presentation code is required.');
    }

    if (!presentation_exists($code)) {
        throw new InvalidArgumentException('BNF presentation code does not exist.');
    }

    $pdo = bnf_db();
    $pdo->beginTransaction();

    try {
        if ($brandId <= 0) {
            if ($brandName === null) {
                throw new InvalidArgumentException('Brand name is required.');
            }
            $brandId = find_or_create_brand($brandName, $manufacturer, $country);
        } elseif (!brand_exists($brandId)) {
            throw new InvalidArgumentException('Selected brand does not exist.');
        }

        if ($linkId > 0) {
            $stmt = $pdo->prepare('
                UPDATE `bnf_brand_links`
                SET
                    `bnf_presentation_code` = :code,
                    `brand_id` = :brand_id,
                    `pack_size` = :pack_size,
                    `registration_no` = :registration_no,
                    `remark` = :remark,
                    `is_active` = :is_active
                WHERE `id` = :id
            ');
            $stmt->execute([
                ':code' => $code,
                ':brand_id' => $brandId,
                ':pack_size' => $packSize,
                ':registration_no' => $registrationNo,
                ':remark' => $remark,
                ':is_active' => $isActive,
                ':id' => $linkId,
            ]);
        } else {
            $linkId = find_existing_link($code, $brandId, $packSize, $registrationNo);
            if ($linkId > 0) {
                $stmt = $pdo->prepare('
                    UPDATE `bnf_brand_links`
                    SET `remark` = :remark, `is_active` = :is_active
                    WHERE `id` = :id
                ');
                $stmt->execute([
                    ':remark' => $remark,
                    ':is_active' => $isActive,
                    ':id' => $linkId,
                ]);
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO `bnf_brand_links`
                        (`bnf_presentation_code`, `brand_id`, `pack_size`, `registration_no`, `remark`, `is_active`)
                    VALUES
                        (:code, :brand_id, :pack_size, :registration_no, :remark, :is_active)
                ');
                $stmt->execute([
                    ':code' => $code,
                    ':brand_id' => $brandId,
                    ':pack_size' => $packSize,
                    ':registration_no' => $registrationNo,
                    ':remark' => $remark,
                    ':is_active' => $isActive,
                ]);
                $linkId = (int) $pdo->lastInsertId();
            }
        }

        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }

    return [
        'id' => $linkId,
        'links' => brand_links_for_code($code),
    ];
}

function brand_link_delete(): array
{
    $payload = read_json_payload();
    $id = (int) ($payload['id'] ?? 0);

    if ($id <= 0) {
        throw new InvalidArgumentException('Brand link ID is required.');
    }

    $pdo = bnf_db();
    $lookup = $pdo->prepare('SELECT `bnf_presentation_code` FROM `bnf_brand_links` WHERE `id` = :id');
    $lookup->execute([':id' => $id]);
    $code = (string) $lookup->fetchColumn();

    if ($code === '') {
        throw new InvalidArgumentException('Brand link was not found.');
    }

    $stmt = $pdo->prepare('DELETE FROM `bnf_brand_links` WHERE `id` = :id');
    $stmt->execute([':id' => $id]);

    return [
        'deleted' => true,
        'links' => brand_links_for_code($code),
    ];
}

function brand_links_for_code(string $code): array
{
    $_GET['code'] = $code;
    return brand_links();
}

function find_or_create_brand(string $brandName, ?string $manufacturer, ?string $country): int
{
    $pdo = bnf_db();
    $stmt = $pdo->prepare('
        SELECT `id`
        FROM `brands`
        WHERE
            `brand_name` = :brand_name AND
            COALESCE(`manufacturer`, \'\') = :manufacturer AND
            COALESCE(`country`, \'\') = :country
        LIMIT 1
    ');
    $stmt->execute([
        ':brand_name' => $brandName,
        ':manufacturer' => $manufacturer ?? '',
        ':country' => $country ?? '',
    ]);
    $id = (int) $stmt->fetchColumn();

    if ($id > 0) {
        return $id;
    }

    $insert = $pdo->prepare('
        INSERT INTO `brands` (`brand_name`, `manufacturer`, `country`)
        VALUES (:brand_name, :manufacturer, :country)
    ');
    $insert->execute([
        ':brand_name' => $brandName,
        ':manufacturer' => $manufacturer,
        ':country' => $country,
    ]);

    return (int) $pdo->lastInsertId();
}

function find_existing_link(string $code, int $brandId, ?string $packSize, ?string $registrationNo): int
{
    $pdo = bnf_db();
    $stmt = $pdo->prepare('
        SELECT `id`
        FROM `bnf_brand_links`
        WHERE
            `bnf_presentation_code` = :code AND
            `brand_id` = :brand_id AND
            COALESCE(`pack_size`, \'\') = :pack_size AND
            COALESCE(`registration_no`, \'\') = :registration_no
        LIMIT 1
    ');
    $stmt->execute([
        ':code' => $code,
        ':brand_id' => $brandId,
        ':pack_size' => $packSize ?? '',
        ':registration_no' => $registrationNo ?? '',
    ]);

    return (int) $stmt->fetchColumn();
}

function presentation_exists(string $code): bool
{
    $pdo = bnf_db();
    $stmt = $pdo->prepare('SELECT 1 FROM `' . BNF_TABLE . '` WHERE `BNF_PRESENTATION_CODE` = :code LIMIT 1');
    $stmt->execute([':code' => $code]);

    return (bool) $stmt->fetchColumn();
}

function brand_exists(int $brandId): bool
{
    $pdo = bnf_db();
    $stmt = $pdo->prepare('SELECT 1 FROM `brands` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $brandId]);

    return (bool) $stmt->fetchColumn();
}

function clean_nullable(mixed $value): ?string
{
    $value = trim((string) $value);
    return $value === '' ? null : $value;
}

function read_json_payload(): array
{
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '{}', true);

    if (!is_array($payload)) {
        throw new InvalidArgumentException('Invalid JSON payload.');
    }

    return $payload;
}

function filter_sql(string $type, string $code, string $query): array
{
    $conditions = [];
    $params = [];
    $map = [
        'chapter' => 'BNF_CHAPTER_CODE',
        'section' => 'BNF_SECTION_CODE',
        'paragraph' => 'BNF_PARAGRAPH_CODE',
        'subparagraph' => 'BNF_SUBPARAGRAPH_CODE',
        'substance' => 'BNF_CHEMICAL_SUBSTANCE_CODE',
        'product' => 'BNF_PRODUCT_CODE',
    ];

    if ($code !== '' && isset($map[$type])) {
        $column = $map[$type];
        $conditions[] = "`{$column}` = :code";
        $params[':code'] = $code;
    }

    if ($query !== '') {
        $conditions[] = '(
            `BNF_PRESENTATION` LIKE :query_presentation OR
            `BNF_PRESENTATION_CODE` LIKE :query_presentation_code OR
            `BNF_PRODUCT` LIKE :query_product OR
            `BNF_PRODUCT_CODE` LIKE :query_product_code OR
            `BNF_CHEMICAL_SUBSTANCE` LIKE :query_substance OR
            `BNF_CHEMICAL_SUBSTANCE_CODE` LIKE :query_substance_code OR
            EXISTS (
                SELECT 1
                FROM `bnf_brand_links` ql
                INNER JOIN `brands` qb ON qb.`id` = ql.`brand_id`
                WHERE ql.`bnf_presentation_code` = `' . BNF_TABLE . '`.`BNF_PRESENTATION_CODE`
                  AND (
                    qb.`brand_name` LIKE :query_brand OR
                    qb.`manufacturer` LIKE :query_manufacturer OR
                    qb.`country` LIKE :query_country
                  )
            )
        )';
        $likeQuery = '%' . $query . '%';
        $params[':query_presentation'] = $likeQuery;
        $params[':query_presentation_code'] = $likeQuery;
        $params[':query_product'] = $likeQuery;
        $params[':query_product_code'] = $likeQuery;
        $params[':query_substance'] = $likeQuery;
        $params[':query_substance_code'] = $likeQuery;
        $params[':query_brand'] = $likeQuery;
        $params[':query_manufacturer'] = $likeQuery;
        $params[':query_country'] = $likeQuery;
    }

    return [$conditions ? 'WHERE ' . implode(' AND ', $conditions) : '', $params];
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
