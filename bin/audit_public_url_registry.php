<?php
/** Server-side comparison: only results for supplied public URLs leave the server. */
declare(strict_types=1);
require dirname(__DIR__).'/config/init.php';
\ishop\Db::instance();
$paths=$auditPaths??json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$products=array_fill_keys(\R::getCol("SELECT ua.sef FROM product p JOIN url_alias ua ON ua.urlid=p.id AND ua.view='Product' AND ua.sef=p.alias WHERE p.hide!='hide'"),true);
$categories=array_fill_keys(\R::getCol("SELECT ua.sef FROM category c JOIN url_alias ua ON ua.urlid=c.id AND ua.view='Category' AND ua.sef=c.alias"),true);
$contents=[];
foreach(\R::getAll("SELECT ua.sef,LOWER(ct.param_url) AS section FROM contents c JOIN content_type ct ON ct.id=c.type_id JOIN url_alias ua ON ua.urlid=c.id AND LOWER(ua.view)=LOWER(ct.param_url) AND ua.sef=c.alias WHERE c.hide IN ('show','lock') AND ct.hide='show' AND LOWER(ct.param_url) IN ('articles','news','pages')") as $row)$contents[$row['sef']]=$row['section'].'/'.$row['sef'];
$filters=\R::getAll("SELECT ua.sef,av.alias,av.value,ag.url_params FROM attribute_value av JOIN attribute_group ag ON ag.id=av.attr_group_id JOIN url_alias ua ON ua.urlid=av.id AND LOWER(ua.view)=LOWER(ag.url_params) AND ua.sef=av.alias WHERE av.hide='show' AND ag.url_params IN ('tiposize','marka','protect','diameter','disk')");
$crosses=[];
foreach(\R::getAll("SELECT DISTINCT c.cross_abbreviated_name,p.alias AS product_alias FROM plagins_cross c JOIN product p ON p.id=c.product_id WHERE p.hide!='hide' AND c.cross_abbreviated_name!=''") as $row)$crosses[mb_strtolower($row['cross_abbreviated_name'],'UTF-8')]=$row['product_alias'];
$legacy=[];
if(filter_var(config_env('LEGACY_REDIRECTS_ENABLED','0'),FILTER_VALIDATE_BOOL))foreach(\R::getAll('SELECT source_path,target_path FROM legacy_url_redirect WHERE is_active=1') as $row)$legacy[$row['source_path']]=$row['target_path'];
$reviewed=json_decode(file_get_contents(ROOT.'/resources/repairs/legacy-public-urls.json'),true,512,JSON_THROW_ON_ERROR);
$sizes=json_decode(file_get_contents(ROOT.'/resources/repairs/tire-size-redirects.json'),true,512,JSON_THROW_ON_ERROR);
$feedMaps=[];
foreach(['oil-filter-urls','remaining-filter-urls'] as $name)foreach(json_decode(file_get_contents(ROOT.'/resources/repairs/'.$name.'.json'),true,512,JSON_THROW_ON_ERROR) as $row)$feedMaps[$row['old']]=$row['new'];
$canonical=array_fill_keys(array_merge(array_keys($products),array_keys($categories),array_values($contents),array_column($filters,'sef'),['','dostavka','comp','contacts','sitemap','articles','news','action','tiposize','marka','protect','diameter','disk','politika-konfidencialnosti','politika-fajlov-cookie','polzovatelskoe-soglashenie','soglasie-na-obrabotku-personalnyh-dannyh']),true);
foreach($crosses as $alias=>$product){$path=\app\services\CrossUrl::canonicalPath($alias);if($path!=='')$canonical[$path]=true;}
$lookup=static function(string $alias,string $view='Public')use($products,$categories,$contents):bool|string{
    if($view==='Product')return isset($products[$alias]);
    if($view==='Category')return isset($categories[$alias]);
    return isset($products[$alias])||isset($categories[$alias])?$alias:($contents[$alias]??false);
};
$counts=[];$missing=[];$broken=[];
foreach(array_unique($paths) as $source){
    $path=\app\services\LegacyUrlRedirector::normalisePath($source);
    if(isset($canonical[$path])&&!isset($reviewed[$path])&&!isset($legacy[$path])&&!isset($feedMaps[$path])&&ltrim($source,'/')===$path){
        $counts['registered_page']=($counts['registered_page']??0)+1;continue;
    }
    $target=\app\services\LegacyPublicUrlCanonicalizer::resolve($source,$reviewed,$lookup);
    if($target===null&&preg_match('#^(tiposize|marka|protect|diameter|disk)(?:[-/.]|$)#',$path))$target=\app\services\FilterUrlCanonicalizer::resolve($source,$filters,$sizes);
    if($target===null)$target=$feedMaps[$path]??null;
    $cross=\app\services\CrossUrl::legacyAlias($source);
    if($target===null&&$cross!==''&&isset($crosses[$cross]))$target=\app\services\CrossUrl::canonicalPath($cross)?:$crosses[$cross];
    if($target===null)$target=$legacy[$path]??null;
    if($target!==null){
        $seen=[];
        while(isset($feedMaps[$target])&&!isset($seen[$target])){$seen[$target]=true;$target=$feedMaps[$target];}
        $status=isset($canonical[$target])?'redirect_to_registered_page':'redirect_to_missing_page';
        if($status==='redirect_to_missing_page')$broken[]=['source'=>$source,'target'=>$target];
    }elseif(isset($canonical[$path]))$status='registered_page';
    else{$status='no_registered_public_page';$missing[]=$source;}
    $counts[$status]=($counts[$status]??0)+1;
}
echo json_encode(['checked'=>array_sum($counts),'counts'=>$counts,'broken_redirects'=>$broken,'missing_paths'=>$missing],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
