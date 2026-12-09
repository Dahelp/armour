<?php
use app\services\EquipmentCatalog;
$curr = \ishop\App::$app->getProperty('currency');
$sort = (string)($_GET['sort'] ?? '');
$resetUrl = EquipmentCatalog::url($alias);
$types = [];
foreach (\ishop\App::$app->getProperty('cats') as $typeId => $type) {
    if ((int)$type['parent_id'] === (int)$equipmentRoot['id'] && ($type['hide'] ?? 'show') === 'show') {
        $type['id'] = (int)$typeId;
        $types[] = $type;
    }
}
$inseo_prod = $inseoProd;
?>
<?=$breadcrumbs?>
<div id="content" class="site-content equipment-catalog" tabindex="-1" data-equipment-catalog>
<div class="col-full"><main id="main" class="site-main">
    <header class="equipment-catalog__hero">
        <div>
            <p class="equipment-catalog__eyebrow">ПОДБОР ПО ТЕХНИКЕ</p>
            <h1><?=h($category->name)?></h1>
            <p class="equipment-catalog__lead">Подберите шины по размеру, конструкции и протектору. Сравните характеристики, цены и наличие.</p>
            <a class="equipment-catalog__hero-link" href="#catalog-selection">Перейти к подбору</a>
        </div>
        <img src="/images/home-selection/wheel-loader.webp" width="480" height="320" alt="" decoding="async">
    </header>
    <nav class="equipment-catalog__types" aria-label="Конструкция шин для фронтальных погрузчиков">
        <a href="/<?=h($equipmentRoot['alias'])?>"<?=((int)$category->id === (int)$equipmentRoot['id']) ? ' aria-current="page"' : ''?>>
            <strong>Все шины</strong><span>Для фронтальных погрузчиков</span>
        </a>
        <?php foreach ($types as $type):
            $shortName = trim((string)preg_replace('/\s+шины\s+для\s+фронтальных\s+погрузчиков/iu', '', $type['name']));
            $caption = str_contains(mb_strtolower($shortName), 'цельнолит') ? 'Без воздушной камеры' : 'Пневматические шины';
        ?>
        <a href="/<?=h($type['alias'])?>"<?=((int)$category->id === $type['id']) ? ' aria-current="page"' : ''?>>
            <strong><?=h($shortName)?></strong><span><?=h($caption)?></span>
        </a>
        <?php endforeach; ?>
    </nav>
    <section class="equipment-catalog__selection" id="catalog-selection" aria-labelledby="catalog-selection-title">
        <div class="equipment-catalog__section-heading">
            <div><h2 id="catalog-selection-title">Подберите нужные шины</h2><p>Можно выбрать несколько значений в каждом параметре.</p></div>
            <button type="button" class="equipment-catalog__mobile-toggle" aria-expanded="true" aria-controls="catalog-filter-form" hidden>Фильтры</button>
        </div>
        <form action="/<?=h($alias)?>#catalog-results" method="get" id="catalog-filter-form" class="equipment-catalog__form">
            <div class="equipment-catalog__facets">
                <?php foreach ($catalogFacets as $groupId => $facet): $chosen = array_intersect($selectedFilters, array_keys($facet['options'])); ?>
                <details class="equipment-catalog__facet">
                    <summary><?=h($facet['title'])?><?php if ($chosen): ?><b><?=count($chosen)?></b><?php endif; ?></summary>
                    <div class="equipment-catalog__options"><fieldset><legend><?=h($facet['title'])?></legend>
                        <?php foreach ($facet['options'] as $optionId => $option): ?>
                        <label><input type="checkbox" name="filter[]" value="<?=$optionId?>"<?=in_array($optionId, $selectedFilters, true) ? ' checked' : ''?>> <span><?=h($option['value'])?></span></label>
                        <?php endforeach; ?>
                    </fieldset></div>
                </details>
                <?php endforeach; ?>
            </div>
            <div class="equipment-catalog__form-bottom">
                <label class="equipment-catalog__stock"><input type="checkbox" name="stock" value="1"<?=$stockOnly ? ' checked' : ''?>> Только в наличии</label>
                <label class="equipment-catalog__sort">Сортировка <select name="sort">
                    <?php foreach (['' => 'Сначала в наличии', 'price' => 'Цена по возрастанию', 'price-desc' => 'Цена по убыванию', 'rate' => 'Сначала хиты'] as $key => $label): ?>
                    <option value="<?=h($key)?>"<?=$sort === $key ? ' selected' : ''?>><?=h($label)?></option>
                    <?php endforeach; ?>
                </select></label>
                <button type="submit" class="equipment-catalog__submit">Показать товары</button>
            </div>
        </form>
        <?php if ($selectedFilters || $stockOnly): ?>
        <nav class="equipment-catalog__selected" aria-label="Выбранные параметры"><span>Выбрано:</span>
            <?php foreach ($selectedFilters as $selectedId):
                $selectedLabel = 'Параметр ' . $selectedId;
                foreach ($catalogFacets as $facet) if (isset($facet['options'][$selectedId])) $selectedLabel = $facet['title'] . ': ' . $facet['options'][$selectedId]['value'];
                $remaining = array_values(array_diff($selectedFilters, [$selectedId]));
            ?>
            <a href="<?=h(EquipmentCatalog::url($alias, $remaining, $sort, $stockOnly))?>" aria-label="<?=h('Убрать: ' . $selectedLabel)?>"><?=h($selectedLabel)?> <span aria-hidden="true">×</span></a>
            <?php endforeach; ?>
            <?php if ($stockOnly): ?><a href="<?=h(EquipmentCatalog::url($alias, $selectedFilters, $sort))?>" aria-label="Убрать: только в наличии">В наличии <span aria-hidden="true">×</span></a><?php endif; ?>
            <a class="equipment-catalog__reset" href="<?=h($resetUrl)?>">Сбросить всё</a>
        </nav>
        <?php endif; ?>
    </section>
    <section id="catalog-results" class="equipment-catalog__results" aria-labelledby="catalog-results-title">
        <div class="equipment-catalog__section-heading"><h2 id="catalog-results-title">Товары <span class="equipment-catalog__count">Найдено: <?=(int)$total?></span></h2></div>
        <?php if (!empty($products)): ?>
            <?php \app\widgets\product\Product::listing($products, $curr, $productAttributes ?? [], $brands ?? []); ?>
            <?php if ($pagination->countPages > 1): ?><nav class="equipment-catalog__pagination" aria-label="Страницы каталога"><?=$pagination?></nav><?php endif; ?>
        <?php else: ?>
            <div class="equipment-catalog__empty">
                <h3><?=$selectedFilters || $stockOnly ? 'По выбранным параметрам шин не найдено' : 'В этом разделе пока нет товаров'?></h3>
                <p>Попробуйте изменить параметры или сообщите нам размер шины и модель погрузчика — поможем с подбором.</p>
                <a class="equipment-catalog__submit" href="<?=h($selectedFilters || $stockOnly ? $resetUrl : EquipmentCatalog::url($equipmentRoot['alias']))?>"><?=$selectedFilters || $stockOnly ? 'Сбросить фильтры' : 'Все шины для фронтальных погрузчиков'?></a>
            </div>
        <?php endif; ?>
    </section>
    <aside class="equipment-catalog__help" aria-label="Помощь с подбором">
        <div><h2>Не уверены, какие шины подойдут?</h2><p>Сообщите маркировку на боковине, модель погрузчика и условия работы.</p></div>
        <a href="tel:+79250707707">+7 (925) 070-77-07</a>
    </aside>
    <?php $sizeCategoryIds = array_map('intval', explode(',', $ids)); require APP . '/views/armour/size-links.php'; ?>
    <?php require APP . '/views/armour/partials/catalog-seo.php'; ?>
</main></div></div>
