<?php
declare(strict_types=1);

namespace app\services;

/** Shared category landing data; category names, navigation and facets stay database-owned. */
final class EquipmentCatalog
{
    public static function root(int $id, array $categories): ?array
    {
        if (!isset($categories[$id])) return null;
        $current = ['id' => $id] + $categories[$id];
        $seen = [];
        while ($id > 0 && isset($categories[$id]) && !isset($seen[$id])) {
            $seen[$id] = true;
            $category = $categories[$id];
            if (isset(self::profiles()[$category['alias'] ?? ''])) {
                return ['id' => $id] + $category;
            }
            $id = (int)($category['parent_id'] ?? 0);
        }
        return $current;
    }

    private static function profiles(): array
    {
        return [
            'catalog-front' => ['wheel-loader.webp', true],
            'catalog-vil' => ['forklift.webp', true],
            'catalog-mini' => ['skid-steer.webp', true],
            'shiny-dlya-ekskavatora-pogruzchika' => ['backhoe-loader.webp', true],
            'shiny-dlya-ekskavatorov' => ['wheeled-excavator.webp', true],
            'catalog-kvadrotciklov' => ['atv.webp', true],
            'industrialnye-shiny' => [null, true],
            'catalog-greyder' => [null, true],
            'catalog-katok' => [null, true],
            'catalog-kran' => [null, true],
            'catalog-shahta' => [null, true],
            'shiny-dlya-karernyh-samosvalov' => [null, true],
            'catalog-disk' => ['wheel-rim.webp', false],
            'kamery-dlya-spectehniki' => ['tire-tube.webp', false],
            'obodnye-lenty-flipper' => [null, false],
            'filtra' => ['filters.webp', false],
        ];
    }

    public static function profile(array $root): array
    {
        [$image, $tires] = self::profiles()[$root['alias'] ?? ''] ?? [null, false];
        return [
            'image' => $image,
            'heading' => $tires ? 'Подберите нужные шины' : 'Подберите нужные товары',
            'lead' => $tires
                ? 'Подберите шины по размеру и характеристикам. Сравните цены и наличие.'
                : 'Сравните характеристики, цены и наличие. Выберите товары для вашей техники.',
            'helpHeading' => $tires ? 'Не уверены, какие шины подойдут?' : 'Нужна помощь с подбором?',
            'helpText' => $tires
                ? 'Сообщите маркировку на боковине, модель техники и условия работы.'
                : 'Сообщите модель техники, артикул или характеристики нужной детали.',
        ];
    }

    /** Show current children or siblings within a branch, never an unrelated equipment family. */
    public static function navigation(int $id, array $categories): array
    {
        $children = static function(int $parent) use ($categories): array {
            $result = [];
            foreach ($categories as $childId => $child) {
                if ((int)$child['parent_id'] === $parent && ($child['hide'] ?? 'show') === 'show') {
                    $result[] = ['id' => (int)$childId] + $child;
                }
            }
            return $result;
        };
        $root = isset($categories[$id]) ? ['id' => $id] + $categories[$id] : null;
        $items = $children($id);
        if (!$items && $root) {
            $parentId = (int)$root['parent_id'];
            $parent = $categories[$parentId] ?? null;
            if ($parent && (int)$parent['parent_id'] > 0 && ($parent['alias'] ?? '') !== 'industrialnye-shiny') {
                $root = ['id' => $parentId] + $parent;
                $items = $children($parentId);
            }
        }
        return ['root' => $root, 'items' => $items];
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
