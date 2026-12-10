<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/app/services/EquipmentCatalog.php';
if (!class_exists('R')) class_alias(\RedBeanPHP\R::class, 'R');
use app\services\EquipmentCatalog;
function equipmentAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$cats = [
    70 => ['alias' => 'catalog-front', 'parent_id' => 10],
    71 => ['alias' => 'radial', 'parent_id' => 70],
    72 => ['alias' => 'other', 'parent_id' => 10],
    10 => ['alias' => 'industrial', 'parent_id' => 0],
    99 => ['alias' => 'cycle', 'parent_id' => 99],
];
equipmentAssert(EquipmentCatalog::root(71, $cats)['id'] === 70, 'The pilot must include descendants without hard-coded database IDs.');
equipmentAssert(EquipmentCatalog::root(72, $cats)['id'] === 72 && EquipmentCatalog::root(99, $cats)['id'] === 99, 'All registered categories must use the shared landing, with cycle-safe ancestry.');
equipmentAssert(EquipmentCatalog::root(404, $cats) === null, 'Unknown category IDs must remain unknown.');
equipmentAssert(EquipmentCatalog::profile(['alias'=>'catalog-disk'])['image'] === 'wheel-rim.webp', 'Parts categories need relevant imagery.');
equipmentAssert(!str_contains(EquipmentCatalog::profile(['alias'=>'filtra'])['heading'], 'шины'), 'Parts selection must not be mislabeled as tires.');
equipmentAssert(EquipmentCatalog::selected('12,13,12,invalid,-1,0') === [12,13], 'CSV values must be unique positive IDs.');
equipmentAssert(EquipmentCatalog::selected('12%2C13') === [12,13], 'Previously supported encoded commas must keep working.');
equipmentAssert(EquipmentCatalog::selected(['12','13',['14']]) === [12,13], 'Native checkbox forms must work without JavaScript and reject nested arrays.');
equipmentAssert(EquipmentCatalog::url('catalog-front', [13], 'price', true) === '/catalog-front?filter=13&stock=1&sort=price', 'Chip URLs must retain stock and sorting without retaining page.');
\R::setup('sqlite::memory:');
\R::exec('CREATE TABLE attribute_group (id INTEGER PRIMARY KEY, title TEXT, position INTEGER)');
\R::exec('CREATE TABLE attribute_value (id INTEGER PRIMARY KEY, attr_group_id INTEGER, value TEXT)');
\R::exec('CREATE TABLE attribute_category (category_id INTEGER, group_id INTEGER)');
\R::exec('CREATE TABLE attribute_product (product_id INTEGER, attr_id INTEGER)');
\R::exec('CREATE TABLE product (id INTEGER PRIMARY KEY, category_id INTEGER, hide TEXT)');
\R::exec("INSERT INTO attribute_group VALUES (40,'Размер шины',2),(50,'Протектор',1),(60,'Не включена',3)");
\R::exec("INSERT INTO attribute_value VALUES (12,40,'17.5-25'),(13,40,'23.5-25'),(14,40,'18*7-8'),(15,50,'L3'),(16,60,'Скрытая группа')");
\R::exec('INSERT INTO attribute_category VALUES (70,40),(70,50)');
\R::exec("INSERT INTO product VALUES (1,70,'show'),(2,71,'show'),(3,70,'lock'),(4,72,'show')");
\R::exec('INSERT INTO attribute_product VALUES (1,12),(2,12),(1,15),(3,13),(4,14),(1,16)');
$facets = EquipmentCatalog::facets([70,71]);
equipmentAssert(array_keys($facets) === [50,40], 'Filter order must follow configured group positions.');
equipmentAssert(array_keys($facets[40]['options']) === [12], 'Hidden products and other categories must not supply options.');
equipmentAssert($facets[40]['options'][12]['total'] === 2, 'Descendant products must be counted once.');
equipmentAssert(!isset($facets[60]), 'Disabled groups must not appear.');
equipmentAssert(EquipmentCatalog::facets([]) === [], 'Empty category scope must not load all catalog filters.');
// Render the empty, filtered landing with real SQL-backed facets and authored HTML.
require dirname(__DIR__) . '/vendor/ishop/core/libs/functions.php';
define('APP', dirname(__DIR__) . '/app');
\ishop\App::$app = \ishop\Registry::instance();
\ishop\App::$app->setProperty('currency', ['value'=>1]);
$cats[70]['name'] = 'Шины для фронтальных погрузчиков';
$cats[71]['name'] = 'Радиальные шины для фронтальных погрузчиков';
\ishop\App::$app->setProperty('cats', $cats);
\R::exec('ALTER TABLE attribute_value ADD COLUMN alias TEXT');
\R::exec('CREATE TABLE url_alias(sef TEXT, view TEXT)');
$category = (object)(['id'=>70] + $cats[70]);
$equipmentRoot = ['id'=>70] + $cats[70];
$alias = 'catalog-front'; $ids = '70,71'; $breadcrumbs = ''; $inseoProd = null;
$selectedFilters = [12]; $catalogFacets = $facets; $stockOnly = true;
$products = []; $total = 0;
$_GET = ['sort'=>'price'];
$pageSeo = ['catalogHtml'=>'<h2>Подбор шин</h2><ul><li>Проверьте размер</li><li>Проверьте нагрузку</li></ul>'];
ob_start(); require APP . '/views/armour/partials/equipment-catalog.php'; $html = ob_get_clean();
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html); $xp = new DOMXPath($dom);
equipmentAssert($xp->query('//h1')->length === 1, 'The landing must have exactly one primary heading.');
equipmentAssert($xp->query('//form[@method="get"]//input[@name="filter[]" and @value="12" and @checked]')->length === 1, 'Native form must retain selected values on render.');
equipmentAssert(str_contains($html, 'По выбранным параметрам товары не найдены') && str_contains($html, 'Сбросить фильтры'), 'Empty selections need an explanation and recovery.');
equipmentAssert(str_contains($html, $pageSeo['catalogHtml']), 'Authored SEO content and list markup must survive the new layout.');
equipmentAssert($xp->query('//nav[@aria-label="Разделы каталога"]/a[@aria-current="page" and @href="/catalog-front"]')->length === 1, 'Category navigation must expose the current category.');
equipmentAssert(!str_contains($html, 'Перейти к подбору') && !str_contains($html, 'size-navigation'), 'Duplicate selection jump and size directory must be removed.');
$cats[80] = ['alias'=>'catalog-disk','name'=>'Диски для погрузчиков','parent_id'=>0];
$cats[81] = ['alias'=>'split-rims','name'=>'Сборные диски','parent_id'=>80];
$cats[82] = ['alias'=>'welded-rims','name'=>'Сварные диски','parent_id'=>80,'hide'=>'lock'];
equipmentAssert(count(EquipmentCatalog::navigation(80, $cats)['items']) === 1, 'Navigation must include real visible subcategories only.');
equipmentAssert(EquipmentCatalog::root(81, $cats)['alias'] === 'catalog-disk', 'Parts descendants must inherit the correct profile.');
\ishop\App::$app->setProperty('cats', $cats);
$category = (object)(['id'=>80] + $cats[80]); $alias='catalog-disk';
$equipmentRoot=EquipmentCatalog::root(80,$cats); $selectedFilters=[]; $catalogFacets=[]; $stockOnly=false;
ob_start(); require APP . '/views/armour/partials/equipment-catalog.php'; $partsHtml=ob_get_clean();
equipmentAssert(str_contains($partsHtml,'wheel-rim.webp') && !str_contains($partsHtml,'wheel-loader.webp'), 'Parts landing must not use a front-loader image.');
equipmentAssert(str_contains($partsHtml,'Подберите нужные товары') && !str_contains($partsHtml,'модель погрузчика'), 'Parts landing must have relevant copy.');
equipmentAssert(!str_contains($partsHtml,'Можно выбрать несколько значений'), 'No misleading facet hint when a category has no facets.');
foreach (['wheel-loader','forklift','skid-steer','backhoe-loader','wheeled-excavator','atv','wheel-rim','tire-tube','filters'] as $asset) {
    $path=dirname(__DIR__).'/public/images/category-hero/'.$asset.'.webp';
    equipmentAssert(is_file($path), 'Category cutout missing: '.$asset);
    $image=imagecreatefromwebp($path);
    equipmentAssert($image!==false, 'Invalid category cutout: '.$asset);
    $width=imagesx($image); $height=imagesy($image);
    foreach ([[0,0],[$width-1,0],[0,$height-1],[$width-1,$height-1]] as [$x,$y]) {
        equipmentAssert(((imagecolorat($image,$x,$y)>>24)&127)===127, 'Category cutouts must have transparent corners: '.$asset);
    }
    $hasSubject=false;
    for($y=0;$y<$height;$y+=16) for($x=0;$x<$width;$x+=16) if(((imagecolorat($image,$x,$y)>>24)&127)<32)$hasSubject=true;
    equipmentAssert($hasSubject, 'Category cutout must contain a visible subject: '.$asset);
    imagedestroy($image);
}
equipmentAssert(str_contains($partsHtml,'/images/category-hero/wheel-rim.webp'), 'Category headers must use their transparent assets, not homepage backdrops.');
\R::close();
echo "Equipment catalog scope, visible facets, native GET filters and chip URLs passed.\n";
