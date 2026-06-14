<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

const BNF_TABLE = 'bnf_code_current_202605_version_90';
const CUSTOM_TABLE = 'bnf_custom_presentations';
const CUSTOM_SOURCE_LABEL = 'ခဆလ(၁)';

try {
    $action = $_GET['action'] ?? 'stats';
    ensure_custom_table();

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

    if ($action === 'custom_presentation_save') {
        json_response(['status' => true, 'data' => custom_presentation_save()]);
    }

    if ($action === 'custom_presentation_update') {
        json_response(['status' => true, 'data' => custom_presentation_update()]);
    }

    if ($action === 'custom_presentation_delete') {
        json_response(['status' => true, 'data' => custom_presentation_delete()]);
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
        FROM (' . presentations_union_sql() . ') p
    ';

    return $pdo->query($sql)->fetch() ?: [];
}

function ensure_custom_table(): void
{
    $pdo = bnf_db();
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS `' . CUSTOM_TABLE . '` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `YEAR_MONTH` VARCHAR(7) NOT NULL,
            `BNF_CHAPTER` VARCHAR(64) NOT NULL,
            `BNF_CHAPTER_CODE` VARCHAR(2) NOT NULL,
            `BNF_SECTION` VARCHAR(80) NOT NULL,
            `BNF_SECTION_CODE` VARCHAR(4) NOT NULL,
            `BNF_PARAGRAPH` VARCHAR(80) NOT NULL,
            `BNF_PARAGRAPH_CODE` VARCHAR(6) NOT NULL,
            `BNF_SUBPARAGRAPH` VARCHAR(80) NOT NULL,
            `BNF_SUBPARAGRAPH_CODE` VARCHAR(7) NOT NULL,
            `BNF_CHEMICAL_SUBSTANCE` VARCHAR(80) NOT NULL,
            `BNF_CHEMICAL_SUBSTANCE_CODE` VARCHAR(9) NOT NULL,
            `BNF_PRODUCT` VARCHAR(128) NOT NULL,
            `BNF_PRODUCT_CODE` VARCHAR(11) NOT NULL,
            `BNF_PRESENTATION` VARCHAR(128) NOT NULL,
            `BNF_PRESENTATION_CODE` VARCHAR(15) NOT NULL,
            `Manufacturer` VARCHAR(128) NULL,
            `Country` VARCHAR(80) NULL,
            `source_label` VARCHAR(32) NOT NULL DEFAULT "' . CUSTOM_SOURCE_LABEL . '",
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_custom_presentation_code` (`BNF_PRESENTATION_CODE`),
            KEY `idx_custom_substance` (`BNF_CHEMICAL_SUBSTANCE_CODE`),
            KEY `idx_custom_product` (`BNF_PRODUCT_CODE`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');

    ensure_custom_column('Manufacturer', 'VARCHAR(128) NULL');
    ensure_custom_column('Country', 'VARCHAR(80) NULL');
    $pdo->exec('ALTER TABLE `' . CUSTOM_TABLE . '` MODIFY COLUMN `source_label` VARCHAR(32) NOT NULL DEFAULT "' . CUSTOM_SOURCE_LABEL . '"');
}

function ensure_custom_column(string $column, string $definition): void
{
    $pdo = bnf_db();
    $stmt = $pdo->prepare('
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table
          AND COLUMN_NAME = :column
        LIMIT 1
    ');
    $stmt->execute([
        ':table' => CUSTOM_TABLE,
        ':column' => $column,
    ]);

    if (!$stmt->fetchColumn()) {
        $pdo->exec('ALTER TABLE `' . CUSTOM_TABLE . '` ADD COLUMN `' . $column . '` ' . $definition);
    }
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
        FROM (' . presentations_union_sql() . ') p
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

    $countSql = 'SELECT COUNT(*) FROM (' . presentations_union_sql() . ') p ' . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $orderSql = '`BNF_PRODUCT`, `BNF_PRESENTATION`';
    if ($query !== '') {
        $orderSql = '
            CASE
                WHEN `BNF_PRODUCT` = :rank_product_exact THEN 0
                WHEN `BNF_PRODUCT` LIKE :rank_product_prefix THEN 1
                WHEN `BNF_PRESENTATION` LIKE :rank_presentation_prefix THEN 2
                WHEN `BNF_CHEMICAL_SUBSTANCE` = :rank_substance_exact THEN 3
                WHEN `BNF_CHEMICAL_SUBSTANCE` LIKE :rank_substance_prefix THEN 4
                ELSE 5
            END,
            `BNF_PRODUCT`,
            `BNF_PRESENTATION`
        ';
        $params[':rank_product_exact'] = $query;
        $params[':rank_product_prefix'] = $query . '%';
        $params[':rank_substance_exact'] = $query;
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
            `Manufacturer`, `Country`,
            `SOURCE_LABEL`
        FROM (' . presentations_union_sql() . ') p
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
        FROM (' . presentations_union_sql() . ') p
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
        SELECT *
        FROM (
            SELECT
                "substance" AS `suggestion_type`,
                `BNF_CHEMICAL_SUBSTANCE` AS `suggestion_label`,
                `BNF_CHEMICAL_SUBSTANCE_CODE` AS `suggestion_code`,
                `BNF_CHEMICAL_SUBSTANCE` AS `BNF_CHEMICAL_SUBSTANCE`,
                `BNF_CHEMICAL_SUBSTANCE_CODE` AS `BNF_CHEMICAL_SUBSTANCE_CODE`,
                MIN(`BNF_PRODUCT`) AS `BNF_PRODUCT`,
                MIN(`BNF_PRODUCT_CODE`) AS `BNF_PRODUCT_CODE`,
                MIN(`BNF_PRESENTATION`) AS `BNF_PRESENTATION`,
                MIN(`BNF_PRESENTATION_CODE`) AS `BNF_PRESENTATION_CODE`,
                MIN(`BNF_CHAPTER`) AS `BNF_CHAPTER`,
                MIN(`BNF_CHAPTER_CODE`) AS `BNF_CHAPTER_CODE`,
                MIN(`BNF_SECTION`) AS `BNF_SECTION`,
                MIN(`BNF_SECTION_CODE`) AS `BNF_SECTION_CODE`,
                MIN(`Manufacturer`) AS `Manufacturer`,
                MIN(`Country`) AS `Country`,
                MIN(`SOURCE_LABEL`) AS `SOURCE_LABEL`
            FROM (' . presentations_union_sql() . ') substance_rows
            WHERE
                `BNF_CHEMICAL_SUBSTANCE` LIKE :contains_substance OR
                `BNF_CHEMICAL_SUBSTANCE_CODE` LIKE :contains_substance_code
            GROUP BY `BNF_CHEMICAL_SUBSTANCE`, `BNF_CHEMICAL_SUBSTANCE_CODE`

            UNION ALL

            SELECT
                "product" AS `suggestion_type`,
                `BNF_PRODUCT` AS `suggestion_label`,
                `BNF_PRODUCT_CODE` AS `suggestion_code`,
                MIN(`BNF_CHEMICAL_SUBSTANCE`) AS `BNF_CHEMICAL_SUBSTANCE`,
                MIN(`BNF_CHEMICAL_SUBSTANCE_CODE`) AS `BNF_CHEMICAL_SUBSTANCE_CODE`,
                `BNF_PRODUCT` AS `BNF_PRODUCT`,
                `BNF_PRODUCT_CODE` AS `BNF_PRODUCT_CODE`,
                MIN(`BNF_PRESENTATION`) AS `BNF_PRESENTATION`,
                MIN(`BNF_PRESENTATION_CODE`) AS `BNF_PRESENTATION_CODE`,
                MIN(`BNF_CHAPTER`) AS `BNF_CHAPTER`,
                MIN(`BNF_CHAPTER_CODE`) AS `BNF_CHAPTER_CODE`,
                MIN(`BNF_SECTION`) AS `BNF_SECTION`,
                MIN(`BNF_SECTION_CODE`) AS `BNF_SECTION_CODE`,
                MIN(`Manufacturer`) AS `Manufacturer`,
                MIN(`Country`) AS `Country`,
                MIN(`SOURCE_LABEL`) AS `SOURCE_LABEL`
            FROM (' . presentations_union_sql() . ') product_rows
            WHERE
                `BNF_PRODUCT` LIKE :contains_product OR
                `BNF_PRODUCT_CODE` LIKE :contains_product_code
            GROUP BY `BNF_PRODUCT`, `BNF_PRODUCT_CODE`

            UNION ALL

            SELECT
                "presentation" AS `suggestion_type`,
                `BNF_PRESENTATION` AS `suggestion_label`,
                `BNF_PRESENTATION_CODE` AS `suggestion_code`,
                `BNF_CHEMICAL_SUBSTANCE`, `BNF_CHEMICAL_SUBSTANCE_CODE`,
                `BNF_PRODUCT`, `BNF_PRODUCT_CODE`,
                `BNF_PRESENTATION`, `BNF_PRESENTATION_CODE`,
                `BNF_CHAPTER`, `BNF_CHAPTER_CODE`,
                `BNF_SECTION`, `BNF_SECTION_CODE`,
                `Manufacturer`, `Country`,
                `SOURCE_LABEL`
            FROM (' . presentations_union_sql() . ') presentation_rows
            WHERE
                `BNF_PRESENTATION` LIKE :contains_presentation OR
                `BNF_PRESENTATION_CODE` LIKE :contains_presentation_code
        ) suggestions
        ORDER BY
            CASE
                WHEN `suggestion_type` = "product" AND `suggestion_label` = :exact_product THEN 0
                WHEN `suggestion_type` = "product" AND `suggestion_label` LIKE :prefix_product THEN 1
                WHEN `suggestion_type` = "presentation" AND `suggestion_label` LIKE :prefix_presentation THEN 2
                WHEN `suggestion_type` = "substance" AND `suggestion_label` = :exact_substance THEN 3
                WHEN `suggestion_type` = "substance" AND `suggestion_label` LIKE :prefix_substance THEN 4
                WHEN `suggestion_code` LIKE :prefix_code THEN 5
                ELSE 6
            END,
            `suggestion_type`,
            `suggestion_label`,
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
    $stmt->bindValue(':exact_product', $query, PDO::PARAM_STR);
    $stmt->bindValue(':exact_substance', $query, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_presentation', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_product', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_substance', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_code', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

function custom_presentation_save(): array
{
    $payload = read_json_payload();
    $type = trim((string) ($payload['type'] ?? ''));
    $code = trim((string) ($payload['code'] ?? ''));
    $presentation = trim((string) ($payload['presentation'] ?? ''));
    $suffix = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string) ($payload['suffix'] ?? 'LC01'))));

    if (!in_array($type, ['substance', 'product'], true) || $code === '') {
        throw new InvalidArgumentException('Select a substance or product before adding a custom presentation.');
    }

    if ($presentation === '') {
        throw new InvalidArgumentException('Presentation name is required.');
    }

    if ($suffix === '' || strlen($suffix) > 4) {
        throw new InvalidArgumentException('Code suffix must be 1 to 4 letters or numbers.');
    }

    $base = custom_parent_row($type, $code);
    if (!$base) {
        throw new InvalidArgumentException('Could not find a matching BNF parent row.');
    }

    $presentationCode = $base['BNF_PRODUCT_CODE'] . str_pad($suffix, 4, '0', STR_PAD_LEFT);
    if (strlen($presentationCode) > 15) {
        throw new InvalidArgumentException('Generated presentation code is too long.');
    }

    $pdo = bnf_db();
    if (presentation_exists($presentationCode)) {
        throw new InvalidArgumentException('Presentation code already exists.');
    }

    $stmt = $pdo->prepare('
        INSERT INTO `' . CUSTOM_TABLE . '` (
            `YEAR_MONTH`, `BNF_CHAPTER`, `BNF_CHAPTER_CODE`,
            `BNF_SECTION`, `BNF_SECTION_CODE`,
            `BNF_PARAGRAPH`, `BNF_PARAGRAPH_CODE`,
            `BNF_SUBPARAGRAPH`, `BNF_SUBPARAGRAPH_CODE`,
            `BNF_CHEMICAL_SUBSTANCE`, `BNF_CHEMICAL_SUBSTANCE_CODE`,
            `BNF_PRODUCT`, `BNF_PRODUCT_CODE`,
            `BNF_PRESENTATION`, `BNF_PRESENTATION_CODE`,
            `Manufacturer`, `Country`, `source_label`
        ) VALUES (
            :year_month, :chapter, :chapter_code,
            :section, :section_code,
            :paragraph, :paragraph_code,
            :subparagraph, :subparagraph_code,
            :substance, :substance_code,
            :product, :product_code,
            :presentation, :presentation_code,
            :manufacturer, :country, :source_label
        )
    ');
    $stmt->execute([
        ':year_month' => $base['YEAR_MONTH'],
        ':chapter' => $base['BNF_CHAPTER'],
        ':chapter_code' => $base['BNF_CHAPTER_CODE'],
        ':section' => $base['BNF_SECTION'],
        ':section_code' => $base['BNF_SECTION_CODE'],
        ':paragraph' => $base['BNF_PARAGRAPH'],
        ':paragraph_code' => $base['BNF_PARAGRAPH_CODE'],
        ':subparagraph' => $base['BNF_SUBPARAGRAPH'],
        ':subparagraph_code' => $base['BNF_SUBPARAGRAPH_CODE'],
        ':substance' => $base['BNF_CHEMICAL_SUBSTANCE'],
        ':substance_code' => $base['BNF_CHEMICAL_SUBSTANCE_CODE'],
        ':product' => $base['BNF_PRODUCT'],
        ':product_code' => $base['BNF_PRODUCT_CODE'],
        ':presentation' => $presentation,
        ':presentation_code' => $presentationCode,
        ':manufacturer' => clean_nullable($payload['Manufacturer'] ?? null),
        ':country' => clean_nullable($payload['Country'] ?? null),
        ':source_label' => CUSTOM_SOURCE_LABEL,
    ]);

    return [
        'item' => detail_for_code($presentationCode),
    ];
}

function custom_presentation_update(): array
{
    $payload = read_json_payload();
    $code = trim((string) ($payload['code'] ?? ''));

    if ($code === '') {
        throw new InvalidArgumentException('Presentation code is required.');
    }

    $fields = custom_editable_fields();
    $updates = [];
    $params = [':original_code' => $code];

    foreach ($fields as $field) {
        if (!array_key_exists($field, $payload)) {
            continue;
        }

        $value = trim((string) $payload[$field]);
        if ($field === 'source_label' && $value === '') {
            $value = CUSTOM_SOURCE_LABEL;
        }

        if ($value === '' && !in_array($field, custom_nullable_fields(), true)) {
            throw new InvalidArgumentException($field . ' is required.');
        }

        if ($field === 'BNF_PRESENTATION_CODE' && strlen($value) > 15) {
            throw new InvalidArgumentException('BNF_PRESENTATION_CODE is too long.');
        }

        $updates[] = '`' . $field . '` = :' . $field;
        $params[':' . $field] = $value;
    }

    if (!$updates) {
        throw new InvalidArgumentException('No editable fields were supplied.');
    }

    $newCode = $params[':BNF_PRESENTATION_CODE'] ?? $code;
    if ($newCode !== $code && presentation_exists($newCode)) {
        throw new InvalidArgumentException('Presentation code already exists.');
    }

    $pdo = bnf_db();
    $stmt = $pdo->prepare('
        UPDATE `' . CUSTOM_TABLE . '`
        SET ' . implode(', ', $updates) . '
        WHERE `BNF_PRESENTATION_CODE` = :original_code
        LIMIT 1
    ');
    $stmt->execute($params);

    if ($stmt->rowCount() < 1 && !custom_presentation_exists($code)) {
        throw new InvalidArgumentException('Custom presentation not found.');
    }

    return [
        'item' => detail_for_code($newCode),
    ];
}

function custom_presentation_delete(): array
{
    $payload = read_json_payload();
    $code = trim((string) ($payload['code'] ?? ''));

    if ($code === '') {
        throw new InvalidArgumentException('Presentation code is required.');
    }

    $pdo = bnf_db();
    $stmt = $pdo->prepare('
        DELETE FROM `' . CUSTOM_TABLE . '`
        WHERE `BNF_PRESENTATION_CODE` = :code
        LIMIT 1
    ');
    $stmt->execute([':code' => $code]);

    if ($stmt->rowCount() < 1) {
        throw new InvalidArgumentException('Custom presentation not found.');
    }

    return [
        'deleted_code' => $code,
    ];
}

function custom_parent_row(string $type, string $code): ?array
{
    $pdo = bnf_db();
    if ($type === 'product') {
        $stmt = $pdo->prepare('
            SELECT *
            FROM (' . presentations_union_sql() . ') p
            WHERE `BNF_PRODUCT_CODE` = :code
            ORDER BY `SOURCE_LABEL`, `BNF_PRESENTATION`
            LIMIT 1
        ');
        $stmt->execute([':code' => $code]);
        return $stmt->fetch() ?: null;
    }

    $stmt = $pdo->prepare('
        SELECT *
        FROM (' . presentations_union_sql() . ') p
        WHERE `BNF_CHEMICAL_SUBSTANCE_CODE` = :code
        ORDER BY
            CASE WHEN RIGHT(`BNF_PRODUCT_CODE`, 2) = "AA" THEN 0 ELSE 1 END,
            `BNF_PRODUCT_CODE`, `BNF_PRESENTATION`
        LIMIT 1
    ');
    $stmt->execute([':code' => $code]);

    return $stmt->fetch() ?: null;
}

function presentation_exists(string $code): bool
{
    $pdo = bnf_db();
    $stmt = $pdo->prepare('
        SELECT 1
        FROM (' . presentations_union_sql() . ') p
        WHERE `BNF_PRESENTATION_CODE` = :code
        LIMIT 1
    ');
    $stmt->execute([':code' => $code]);

    return (bool) $stmt->fetchColumn();
}

function custom_presentation_exists(string $code): bool
{
    $pdo = bnf_db();
    $stmt = $pdo->prepare('
        SELECT 1
        FROM `' . CUSTOM_TABLE . '`
        WHERE `BNF_PRESENTATION_CODE` = :code
        LIMIT 1
    ');
    $stmt->execute([':code' => $code]);

    return (bool) $stmt->fetchColumn();
}

function custom_editable_fields(): array
{
    return [
        'YEAR_MONTH',
        'BNF_CHAPTER',
        'BNF_CHAPTER_CODE',
        'BNF_SECTION',
        'BNF_SECTION_CODE',
        'BNF_PARAGRAPH',
        'BNF_PARAGRAPH_CODE',
        'BNF_SUBPARAGRAPH',
        'BNF_SUBPARAGRAPH_CODE',
        'BNF_CHEMICAL_SUBSTANCE',
        'BNF_CHEMICAL_SUBSTANCE_CODE',
        'BNF_PRODUCT',
        'BNF_PRODUCT_CODE',
        'BNF_PRESENTATION',
        'BNF_PRESENTATION_CODE',
        'Manufacturer',
        'Country',
        'source_label',
    ];
}

function custom_nullable_fields(): array
{
    return [
        'Manufacturer',
        'Country',
        'source_label',
    ];
}

function detail_for_code(string $code): ?array
{
    $_GET['code'] = $code;
    return detail();
}

function presentations_union_sql(): string
{
    return '
        SELECT
            `YEAR_MONTH`, `BNF_CHAPTER`, `BNF_CHAPTER_CODE`,
            `BNF_SECTION`, `BNF_SECTION_CODE`,
            `BNF_PARAGRAPH`, `BNF_PARAGRAPH_CODE`,
            `BNF_SUBPARAGRAPH`, `BNF_SUBPARAGRAPH_CODE`,
            `BNF_CHEMICAL_SUBSTANCE`, `BNF_CHEMICAL_SUBSTANCE_CODE`,
            `BNF_PRODUCT`, `BNF_PRODUCT_CODE`,
            `BNF_PRESENTATION`, `BNF_PRESENTATION_CODE`,
            "" AS `Manufacturer`, "" AS `Country`,
            "Official" AS `SOURCE_LABEL`
        FROM `' . BNF_TABLE . '`
        UNION ALL
        SELECT
            `YEAR_MONTH`, `BNF_CHAPTER`, `BNF_CHAPTER_CODE`,
            `BNF_SECTION`, `BNF_SECTION_CODE`,
            `BNF_PARAGRAPH`, `BNF_PARAGRAPH_CODE`,
            `BNF_SUBPARAGRAPH`, `BNF_SUBPARAGRAPH_CODE`,
            `BNF_CHEMICAL_SUBSTANCE`, `BNF_CHEMICAL_SUBSTANCE_CODE`,
            `BNF_PRODUCT`, `BNF_PRODUCT_CODE`,
            `BNF_PRESENTATION`, `BNF_PRESENTATION_CODE`,
            COALESCE(`Manufacturer`, "") AS `Manufacturer`,
            COALESCE(`Country`, "") AS `Country`,
            `source_label` AS `SOURCE_LABEL`
        FROM `' . CUSTOM_TABLE . '`
    ';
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
            `BNF_CHEMICAL_SUBSTANCE_CODE` LIKE :query_substance_code
        )';
        $likeQuery = '%' . $query . '%';
        $params[':query_presentation'] = $likeQuery;
        $params[':query_presentation_code'] = $likeQuery;
        $params[':query_product'] = $likeQuery;
        $params[':query_product_code'] = $likeQuery;
        $params[':query_substance'] = $likeQuery;
        $params[':query_substance_code'] = $likeQuery;
    }

    return [$conditions ? 'WHERE ' . implode(' AND ', $conditions) : '', $params];
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
