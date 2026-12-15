<?php
/**
 * zenX Printable Catalog — query + formatting helpers.
 * Replaces Printable Price List on staging. Admin-only; all input is
 * whitelisted / cast before it reaches SQL, all output is escaped by callers.
 */
class JnsPrintableCatalog
{
    public const CHUNK_SIZES = [50, 100, 250, 500];
    public const DEFAULT_CHUNK = 250;
    public const MAX_CHUNK = 500;

    /** Parse + whitelist request parameters. */
    public static function params(array $src): array
    {
        $sorts = ['name', 'model', 'price_low', 'price_high', 'stock_low', 'stock_high'];
        $chunk = (int)($src['chunk_size'] ?? self::DEFAULT_CHUNK);
        if (!in_array($chunk, self::CHUNK_SIZES, true)) {
            $chunk = self::DEFAULT_CHUNK;
        }
        return [
            'cid' => max(0, (int)($src['cid'] ?? 0)),
            'mid' => max(0, (int)($src['mid'] ?? 0)),
            'subcats' => !isset($src['subcats']) || (string)$src['subcats'] === '1',
            'active_only' => !isset($src['active_only']) || (string)$src['active_only'] === '1',
            'search' => trim(substr((string)($src['search'] ?? ''), 0, 80)),
            'sort' => in_array((string)($src['sort'] ?? ''), $sorts, true) ? (string)$src['sort'] : 'name',
            'layout' => (($src['layout'] ?? '') === 'list') ? 'list' : 'grid',
            'chunk_size' => $chunk,
            'chunk' => max(1, (int)($src['chunk'] ?? 1)),
            'show_pictures' => !isset($src['show_pictures']) || (string)$src['show_pictures'] === '1',
            'show_prices' => !isset($src['show_prices']) || (string)$src['show_prices'] === '1',
            'show_model' => !isset($src['show_model']) || (string)$src['show_model'] === '1',
            'show_stock' => !isset($src['show_stock']) || (string)$src['show_stock'] === '1',
        ];
    }

    /** Query-string parameters (without action/chunk) for links/forms. */
    public static function queryParams(array $p): array
    {
        return [
            'cid' => $p['cid'],
            'mid' => $p['mid'],
            'subcats' => $p['subcats'] ? '1' : '0',
            'active_only' => $p['active_only'] ? '1' : '0',
            'search' => $p['search'],
            'sort' => $p['sort'],
            'layout' => $p['layout'],
            'chunk_size' => $p['chunk_size'],
            'show_pictures' => $p['show_pictures'] ? '1' : '0',
            'show_prices' => $p['show_prices'] ? '1' : '0',
            'show_model' => $p['show_model'] ? '1' : '0',
            'show_stock' => $p['show_stock'] ? '1' : '0',
        ];
    }

    /** Category id + all descendant ids (ints only). */
    public static function categoryIds(int $cid, bool $includeSubcats): array
    {
        global $db;
        if ($cid <= 0) {
            return [];
        }
        if (!$includeSubcats) {
            return [$cid];
        }
        $children = [];
        $rows = $db->Execute(
            'SELECT categories_id, parent_id FROM ' . TABLE_CATEGORIES
        );
        while (!$rows->EOF) {
            $children[(int)$rows->fields['parent_id']][] = (int)$rows->fields['categories_id'];
            $rows->MoveNext();
        }
        $ids = [];
        $stack = [$cid];
        while ($stack) {
            $id = array_pop($stack);
            if (isset($ids[$id])) {
                continue;
            }
            $ids[$id] = true;
            foreach ($children[$id] ?? [] as $child) {
                $stack[] = $child;
            }
        }
        return array_keys($ids);
    }

    private static function applyBinds(string $sql, array $binds): string
    {
        global $db;
        foreach ($binds as $name => $bind) {
            $sql = $db->bindVars($sql, $name . ':', $bind['value'], $bind['type']);
        }
        return $sql;
    }

    private static function where(array $p, array &$binds): string
    {
        $where = ['pd.language_id = :languageId:'];
        $binds[':languageId'] = [
            'value' => (int)($_SESSION['languages_id'] ?? 1),
            'type' => 'integer',
        ];
        if ($p['active_only']) {
            $where[] = 'p.products_status = 1';
        }
        if ($p['mid'] > 0) {
            $where[] = 'p.manufacturers_id = :mid:';
            $binds[':mid'] = ['value' => $p['mid'], 'type' => 'integer'];
        }
        if ($p['search'] !== '') {
            $where[] = '(pd.products_name LIKE :search: OR p.products_model LIKE :search:)';
            $binds[':search'] = [
                'value' => '%' . str_replace(['%', '_'], ['\\%', '\\_'], $p['search']) . '%',
                'type' => 'string',
            ];
        }
        return implode(' AND ', $where);
    }

    private static function from(array $p): string
    {
        $from = TABLE_PRODUCTS . ' p'
            . ' JOIN ' . TABLE_PRODUCTS_DESCRIPTION . ' pd ON pd.products_id = p.products_id'
            . ' LEFT JOIN ' . TABLE_MANUFACTURERS . ' m ON m.manufacturers_id = p.manufacturers_id'
            . ' LEFT JOIN ' . TABLE_SPECIALS . ' s ON s.products_id = p.products_id'
            . " AND s.status = 1"
            . " AND (s.specials_date_added IS NULL OR s.specials_date_added <= NOW())"
            . " AND (s.expires_date IS NULL OR s.expires_date = '0001-01-01' OR s.expires_date > NOW())";
        if ($p['cid'] > 0) {
            $ids = self::categoryIds($p['cid'], $p['subcats']);
            // Ints only (cast in categoryIds), safe to inline.
            $from .= ' JOIN ' . TABLE_PRODUCTS_TO_CATEGORIES . ' p2c'
                . ' ON p2c.products_id = p.products_id'
                . ' AND p2c.categories_id IN (' . implode(',', $ids) . ')';
        }
        return $from;
    }

    public static function count(array $p): int
    {
        global $db;
        $binds = [];
        $sql = 'SELECT COUNT(DISTINCT p.products_id) AS total FROM '
            . self::from($p) . ' WHERE ' . self::where($p, $binds);
        $result = $db->Execute(self::applyBinds($sql, $binds));
        return (int)$result->fields['total'];
    }

    /** One chunk of products. Caller clamps $p['chunk'] against count(). */
    public static function products(array $p): array
    {
        global $db;
        $order = [
            'name' => 'pd.products_name, p.products_model',
            'model' => 'p.products_model, pd.products_name',
            'price_low' => 'p.products_price_sorter, pd.products_name',
            'price_high' => 'p.products_price_sorter DESC, pd.products_name',
            'stock_low' => 'p.products_quantity, pd.products_name',
            'stock_high' => 'p.products_quantity DESC, pd.products_name',
        ][$p['sort']];
        $offset = ($p['chunk'] - 1) * $p['chunk_size'];
        $binds = [];
        // products_mpn is not a column on every Zen Cart build.
        global $db;
        $mpn = $db->Execute("SHOW COLUMNS FROM " . TABLE_PRODUCTS . " LIKE 'products_mpn'")->EOF
            ? "'' AS products_mpn" : 'p.products_mpn';
        $sql = 'SELECT p.products_id, p.products_model, ' . $mpn . ', p.products_image,'
            . ' p.products_price, p.products_quantity, p.products_status,'
            . ' p.product_is_call, p.product_is_free, p.products_priced_by_attribute,'
            . ' pd.products_name, m.manufacturers_name,'
            . ' s.specials_new_products_price'
            . ' FROM ' . self::from($p)
            . ' WHERE ' . self::where($p, $binds)
            . ' GROUP BY p.products_id'
            . ' ORDER BY ' . $order
            . ' LIMIT ' . (int)$p['chunk_size'] . ' OFFSET ' . (int)$offset;
        $rows = $db->Execute(self::applyBinds($sql, $binds));
        $products = [];
        while (!$rows->EOF) {
            $products[] = $rows->fields;
            $rows->MoveNext();
        }
        return $products;
    }

    public static function categoryName(int $cid): string
    {
        global $db;
        if ($cid <= 0) {
            return '';
        }
        $sql = 'SELECT cd.categories_name FROM ' . TABLE_CATEGORIES_DESCRIPTION . ' cd'
            . ' WHERE cd.categories_id = :cid: AND cd.language_id = :languageId: LIMIT 1';
        $result = $db->Execute(self::applyBinds($sql, [
            ':cid' => ['value' => $cid, 'type' => 'integer'],
            ':languageId' => ['value' => (int)($_SESSION['languages_id'] ?? 1), 'type' => 'integer'],
        ]));
        return $result->EOF ? ('#' . $cid) : (string)$result->fields['categories_name'];
    }

    public static function brandName(int $mid): string
    {
        global $db;
        if ($mid <= 0) {
            return '';
        }
        $sql = 'SELECT manufacturers_name FROM ' . TABLE_MANUFACTURERS
            . ' WHERE manufacturers_id = :mid: LIMIT 1';
        $result = $db->Execute(self::applyBinds($sql, [
            ':mid' => ['value' => $mid, 'type' => 'integer'],
        ]));
        return $result->EOF ? ('#' . $mid) : (string)$result->fields['manufacturers_name'];
    }

    /** Brands that have products, with active counts, for the selector. */
    public static function brands(): array
    {
        global $db;
        $rows = $db->Execute(
            'SELECT m.manufacturers_id, m.manufacturers_name,'
            . ' SUM(p.products_status = 1) AS active_count'
            . ' FROM ' . TABLE_MANUFACTURERS . ' m'
            . ' JOIN ' . TABLE_PRODUCTS . ' p ON p.manufacturers_id = m.manufacturers_id'
            . ' GROUP BY m.manufacturers_id, m.manufacturers_name'
            . ' ORDER BY m.manufacturers_name'
        );
        $brands = [];
        while (!$rows->EOF) {
            $brands[] = $rows->fields;
            $rows->MoveNext();
        }
        return $brands;
    }

    /** Effective display price info: [label, wasLabel|null]. */
    public static function priceLabels(array $product): array
    {
        if ((int)$product['product_is_call'] === 1) {
            return [JNS_CATALOG_CALL_PRICE, null];
        }
        if ((int)$product['product_is_free'] === 1) {
            return [JNS_CATALOG_FREE, null];
        }
        $price = (float)$product['products_price'];
        $special = $product['specials_new_products_price'];
        if ($special !== null && (float)$special > 0 && (float)$special < $price) {
            return [self::money((float)$special), sprintf(JNS_CATALOG_WAS, self::money($price))];
        }
        if ($price <= 0) {
            return [JNS_CATALOG_CALL_PRICE, null];
        }
        $label = self::money($price);
        if ((int)$product['products_priced_by_attribute'] === 1) {
            $label .= ' + options';
        }
        return [$label, null];
    }

    public static function money(float $amount): string
    {
        return '$' . number_format($amount, 2);
    }

    /** Catalog-relative image URL, or '' when there is no usable picture. */
    public static function imageUrl(array $product): string
    {
        $image = trim((string)($product['products_image'] ?? ''));
        if ($image === '') {
            return '';
        }
        $path = DIR_FS_CATALOG . 'images/' . $image;
        if (!is_file($path)) {
            return '';
        }
        $base = defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG : '/';
        return $base . 'images/' . str_replace('%2F', '/', rawurlencode($image));
    }

    public static function imagePath(array $product): string
    {
        $image = trim((string)($product['products_image'] ?? ''));
        if ($image === '' || str_contains($image, '..')) {
            return '';
        }
        $path = DIR_FS_CATALOG . 'images/' . $image;
        return is_file($path) ? $path : '';
    }

    public static function title(array $p): string
    {
        $parts = [];
        if ($p['cid'] > 0) {
            $parts[] = self::categoryName($p['cid']);
        }
        if ($p['mid'] > 0) {
            $parts[] = self::brandName($p['mid']);
        }
        if ($p['search'] !== '') {
            $parts[] = '"' . $p['search'] . '"';
        }
        return $parts ? implode(' — ', $parts) : 'Full catalog';
    }
}
