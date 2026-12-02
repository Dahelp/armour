<?php
declare(strict_types=1);
define('PATH', 'https://techtires.ru');
require dirname(__DIR__).'/vendor/autoload.php';
function h($value): string {return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');}
function redirect($url = null): void {}
class R {
    public static array $offer = ['prod_id'=>1,'article'=>'123','quantity'=>2,'price'=>100,
        'category_id'=>10,'img'=>'tire.jpg','name'=>'Test tire','model'=>'Test','vendor'=>'EKKA',
        'alias'=>'unregistered-name','canonical_alias'=>'registered-current-product',
        'cross_abbreviated_name'=>'TEST123','cross_name'=>'TEST123','brand_name'=>'EKKA','category_name'=>'Воздушные фильтры'];
    public static function findOne($table, $query, $params): array {return ['url_download'=>'feed.xml','name'=>'Test feed'];}
    public static function getAll($sql): array {
        if (str_contains($sql, 'product.*,')) return [self::$offer];
        return [];
    }
    public static function exec($sql): void {}
}
$root = dirname(__DIR__);
$sm_category = [['id'=>1,'alias'=>'catalog-front','name'=>'Catalog & tires']];
$categoryChildren = [1=>[['alias'=>'child-category','name'=>'Child']]];
$sm_atgroup = [['url_params'=>'tiposize','title'=>'Размеры']];
ob_start(); require $root.'/app/views/armour/Sitemap/index.php'; $html=ob_get_clean();
foreach (['/catalog-front','/child-category','/tiposize'] as $path) {
    if (!str_contains($html, 'href="'.PATH.$path.'"')) throw new RuntimeException('Canonical sitemap link missing: '.$path);
}
if (str_contains($html, '/category/')) throw new RuntimeException('HTML sitemap emitted an obsolete category prefix');

$directory = sys_get_temp_dir().'/techtires-feed-links-'.bin2hex(random_bytes(6));
mkdir($directory); mkdir($directory.'/cron'); mkdir($directory.'/xml');
$previous = getcwd();
try {
    chdir($directory);
    $_GET['id']=1; $_SESSION=['user'=>['id'=>0]]; $updt=[0]; $cnt=0;
    $files = array_merge(glob($root.'/app/views/armour/Cron/export-yml*.php'), [
        $root.'/app/views/armour/Cron/ymlfid.php', $root.'/app/views/armour/Cron/turbo.php',
    ]);
    foreach ($files as $file) {
        ob_start(); require $file; ob_end_clean();
        $path = basename($file)==='turbo.php' ? 'xml/turbo.xml' : 'cron/feed.xml';
        $xml = new DOMDocument(); $xml->load($path);
        $url = (new DOMXPath($xml))->evaluate('string(//offer/url)');
        if ($url !== PATH.'/registered-current-product') throw new RuntimeException('Feed emitted an unregistered/technical URL: '.basename($file));
    }
    foreach (['TEST123'=>'cross/test123','Invalid cross name'=>'registered-current-product'] as $cross=>$expected) {
        R::$offer['cross_abbreviated_name']=$cross;
        ob_start(); require $root.'/app/views/armour/Cron/crossyml.php'; ob_end_clean();
        $xml=new DOMDocument(); $xml->load('cron/feed.xml');
        if ((new DOMXPath($xml))->evaluate('string(//offer/url)') !== PATH.'/'.$expected) throw new RuntimeException('Invalid cross-feed URL or missing product fallback');
    }
} finally {
    chdir($previous);
    foreach ([$directory.'/cron/feed.xml',$directory.'/xml/turbo.xml'] as $file) if (is_file($file)) unlink($file);
    rmdir($directory.'/cron'); rmdir($directory.'/xml'); rmdir($directory);
}
echo "Rendered public sitemap and feed URL checks passed.\n";
