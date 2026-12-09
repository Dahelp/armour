<?php
declare(strict_types=1);

namespace app\services;

/** Category landing data, piloted on the existing front-loader category tree. */
final class EquipmentCatalog
{
    public static function root(int $id, array $categories): ?array
    {
        $seen = [];
        while ($id > 0 && isset($categories[$id]) && !isset($seen[$id])) {
            $seen[$id] = true;
            $category = $categories[$id];
            if (($category['alias'] ?? '') === 'catalog-front') {
                return ['id' => $id] + $category;
            }
            $id = (int)($category['parent_id'] ?? 0);
        }
        return null;
    }

    /** Accept the canonical CSV query and native checkbox form without JavaScript. */
    public static function selected(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', rawurldecode((string)$value));
        $ids = [];
        foreach (array_slice($values, 0, 100) as $item) {
            if (is_scalar($item) && preg_match('/^[1-9][0-9]{0,8}$/D', trim((string)$item))) {
                $ids[] = (int)$item;
            }
        }
        return array_values(array_unique($ids));
    }

    /** Options come from visible products and groups enabled for this category scope. */
    public static function facets(array $categoryIds): array
    {
        if ($categoryIds === []) return [];
        $slots = \R::genSlots($categoryIds);
        $rows = \R::getAll(
            "SELECT ag.id AS group_id, ag.title, av.id, av.value, COUNT(DISTINCT p.id) AS total
             FROM attribute_group ag
             INNER JOIN attribute_value av ON av.attr_group_id = ag.id
             INNER JOIN attribute_product ap ON ap.attr_id = av.id
             INNER JOIN product p ON p.id = ap.product_id
             WHERE p.hide = 'show' AND p.category_id IN ($slots)
               AND EXISTS (SELECT 1 FROM attribute_category ac WHERE ac.group_id = ag.id AND ac.category_id IN ($slots))
             GROUP BY ag.id, ag.title, ag.position, av.id, av.value
             ORDER BY ag.position, av.value",
            array_merge($categoryIds, $categoryIds)
        );
        $groups = [];
        foreach ($rows as $row) {
            $groupId = (int)$row['group_id'];
            $groups[$groupId]['title'] = $row['title'];
            $groups[$groupId]['options'][(int)$row['id']] = [
                'value' => TireSizeNotation::display((string)$row['value']),
                'total' => (int)$row['total'],
            ];
        }
        return $groups;
    }

    /** Preserve other selected values and sorting while removing one chip; reset pagination. */
    public static function url(string $alias, array $selected = [], string $sort = '', bool $stock = false): string
    {
        $params = [];
        if ($selected) $params['filter'] = implode(',', $selected);
        if ($stock) $params['stock'] = '1';
        if (in_array($sort, ['price', 'price-desc', 'rate'], true)) $params['sort'] = $sort;
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return '/' . ltrim($alias, '/') . ($query === '' ? '' : '?' . str_replace('%2C', ',', $query));
    }
}
