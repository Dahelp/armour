<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/app/services/LegacyPublicUrlCanonicalizer.php';

use app\services\LegacyPublicUrlCanonicalizer as Canonicalizer;

$map = ['tovar-137.html' => 'shina-6-50-10-ist-std-bez-burta'];
$lookup = static fn(string $alias): bool => in_array($alias, ['current-product', 'tovar-173'], true);
$cases = [
    ['tovar-137.html', 'shina-6-50-10-ist-std-bez-burta'],
    ['/TOVAR-137.HTML/', 'shina-6-50-10-ist-std-bez-burta'],
    ['current-product.html', 'current-product'],
    ['product/current-product', 'current-product'],
    ['product/current-product.html', 'current-product'],
    ['product/unknown-product', null],
    ['TOVAR-173.HTML/', 'tovar-173'],
    ['current-product', null],
    ['tovar-999999999.html', null],
    ['hidden-product.html', null],
    ['../tovar-137.html', null],
    ['tovar-137.html%0d%0aLocation:evil', null],
];
foreach ($cases as [$path, $expected]) {
    if (Canonicalizer::resolve($path, $map, $lookup) !== $expected) throw new RuntimeException('Unexpected resolution: '.$path);
}
$typedLookup = static fn(string $alias, string $view): bool => $alias === 'catalog-front' && $view === 'Category';
if (Canonicalizer::resolve('CATEGORY/catalog-front.html/', [], $typedLookup) !== 'catalog-front') throw new RuntimeException('Legacy category prefix was not redirected');
if (Canonicalizer::resolve('product/catalog-front', [], $typedLookup) !== null) throw new RuntimeException('Category was treated as a product');
$contentLookup = static fn(string $alias, string $view): string|bool => $alias === 'current-article' && $view === 'Public' ? 'articles/current-article' : false;
if (Canonicalizer::resolve('current-article.html', [], $contentLookup) !== 'articles/current-article') throw new RuntimeException('Published content must use its canonical section');
if (Canonicalizer::resolve('product/current-article', [], $contentLookup) !== null) throw new RuntimeException('Content was treated as a product');
if (Canonicalizer::resolve('old.html', ['old.html'=>'https://evil.example/'], $lookup) !== null) throw new RuntimeException('External target accepted');
if (Canonicalizer::resolve('old.html', ['old.html'=>'old.html'], $lookup) !== null) throw new RuntimeException('Redirect loop accepted');
$routes = file_get_contents(dirname(__DIR__).'/config/routes.php');
preg_match("~Router::add\('([^']*alias[^']*)', \[~", $routes, $routeMatch);
if (!isset($routeMatch[1]) || !preg_match('~'.$routeMatch[1].'~', 'tovar_disk-197')) throw new RuntimeException('Registered disk aliases containing underscores must route');
$registered = json_decode(file_get_contents(dirname(__DIR__).'/resources/repairs/legacy-public-urls.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($registered as $source => $target) {
    if ($source === $target || isset($registered[$target])) throw new RuntimeException('Redirect loop or chain: '.$source);
    if (Canonicalizer::resolve('/'.strtoupper($source).'/', $registered, $lookup) !== $target) throw new RuntimeException('Historical case/slash variant failed: '.$source);
}
if (($registered['tovar-137.html'] ?? '') !== 'shina-6-50-10-ist-std-bez-burta') throw new RuntimeException('Historical product was confused with a reused database ID');
$noDatabase = static function(string $alias): bool { throw new RuntimeException('Reviewed redirect must not connect to MySQL'); };
if (Canonicalizer::resolve('tovar-137.html', $registered, $noDatabase) !== $registered['tovar-137.html']) throw new RuntimeException('Reviewed redirect requires MySQL');
if (strpos($routes, '::redirectReviewedIfNeeded(') > strpos($routes, 'new AppModel()')) throw new RuntimeException('Reviewed redirects must precede database initialization');
echo "Legacy public URL canonicalization checks passed.\n";
