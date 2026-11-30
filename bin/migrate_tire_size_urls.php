<?php
require dirname(__DIR__).'/config/init.php';
foreach(['TireSizeNotation','TireSizeUrl'] as $class)require_once ROOT.'/app/services/'.$class.'.php';
$config=require ROOT.'/config/config_db.php';
$db=new PDO($config['dsn'],$config['user'],$config['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$groups=$db->query("SELECT id FROM attribute_group WHERE LOWER(url_params)='tiposize'")->fetchAll(PDO::FETCH_COLUMN);
if(count($groups)!==1)throw new RuntimeException('Ambiguous size group');
$sizeAttributes=$db->query("SELECT id FROM attribute WHERE LOWER(attribute_name) IN ('размер шины','типоразмер')")->fetchAll(PDO::FETCH_COLUMN);
$tables=['attribute_value','url_alias','product','product_attribute','category','attribute_group','contents'];
$columns=[];$locks=[];
foreach($tables as $table){$columns[$table]=$db->query('SHOW COLUMNS FROM '.$table)->fetchAll(PDO::FETCH_COLUMN);$db->exec("CREATE TABLE IF NOT EXISTS {$table}_backup_sizeurls_20261130 LIKE $table");$locks[]="$table WRITE";$locks[]="{$table}_backup_sizeurls_20261130 WRITE";}
$mapFile=ROOT.'/resources/repairs/tire-size-redirects.json';
$beforeMap=is_file($mapFile)?file_get_contents($mapFile):null;
$map=$beforeMap!==null?json_decode($beforeMap,true,512,JSON_THROW_ON_ERROR):[];
$undo=[];$changedUrls=[];$unicode=['filter_values'=>0,'product_names'=>0,'technical_sizes'=>0,'text_fields'=>0];$links=0;
$latinText=static function(string $text):string {
    $parts=preg_split('~(<(?:script|style)\b[^>]*>.*?</(?:script|style)>|<[^>]+>)~is',$text,-1,PREG_SPLIT_DELIM_CAPTURE);
    foreach($parts as &$part)if(!str_starts_with($part,'<'))$part=\app\services\TireSizeUrl::latinSeparator($part);
    return implode('',$parts);
};
$write=function(string $table,array $row,array $fields)use($db,&$undo){
    if(!$fields)return;
    $db->prepare("INSERT IGNORE INTO {$table}_backup_sizeurls_20261130 SELECT * FROM $table WHERE id=?")->execute([$row['id']]);
    $old=[];foreach($fields as $field=>$value)$old[$field]=$row[$field];$undo[]=[$table,$row['id'],$old];
    $set=implode(',',array_map(static fn($field)=>'`'.$field.'`=?',array_keys($fields)));
    $db->prepare("UPDATE $table SET $set WHERE id=?")->execute([...array_values($fields),$row['id']]);
};
$locks[]='attribute_product READ';
$db->exec('LOCK TABLES '.implode(',',$locks));
try{
    $bindings=hash('sha256',json_encode($db->query('SELECT product_id,attr_id FROM attribute_product ORDER BY product_id,attr_id')->fetchAll()));
}catch(Throwable $e){$db->exec('UNLOCK TABLES');throw $e;}
try{
    $rows=$db->query('SELECT * FROM attribute_value WHERE attr_group_id='.(int)$groups[0])->fetchAll();$targets=[];
    foreach($rows as $row){
        $new=\app\services\TireSizeUrl::canonical($row['value'],$row['alias']);
        if(isset($targets[$new]))throw new RuntimeException('Canonical size URL collision');$targets[$new]=true;
        if($new===$row['alias'])continue;
        $s=$db->prepare('SELECT COUNT(*) FROM attribute_value WHERE alias=? AND id<>?');$s->execute([$new,$row['id']]);if($s->fetchColumn())throw new RuntimeException('Conflicting dictionary URL');
        $s=$db->prepare("SELECT COUNT(*) FROM url_alias WHERE sef=? AND (LOWER(view)<>'tiposize' OR urlid<>?)");$s->execute([$new,$row['id']]);if($s->fetchColumn())throw new RuntimeException('Conflicting registered URL');
        $changedUrls[$row['alias']]=$new;
    }
    foreach($map as $old=>$target)if(isset($changedUrls[$target]))$map[$old]=$changedUrls[$target];
    $map=array_replace($map,$changedUrls);ksort($map);
    $temporary=$mapFile.'.tmp-'.bin2hex(random_bytes(5));
    if(file_put_contents($temporary,json_encode($map,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n",LOCK_EX)===false||!rename($temporary,$mapFile))throw new RuntimeException('Unable to publish redirects');
    foreach($rows as $row){
        $fields=[];$value=\app\services\TireSizeNotation::display($row['value']);
        if(\app\services\TireSizeUrl::latinSeparator($row['value'])!==$row['value'])$unicode['filter_values']++;
        if($value!==$row['value'])$fields['value']=$value;
        if(isset($changedUrls[$row['alias']])){
            $new=$changedUrls[$row['alias']];$fields['alias']=$new;
            $s=$db->prepare("SELECT * FROM url_alias WHERE sef=? AND LOWER(view)='tiposize' AND urlid=?");$s->execute([$row['alias'],$row['id']]);$routes=$s->fetchAll();if(!$routes)throw new RuntimeException('Missing original canonical route');
            foreach($routes as $route)$write('url_alias',$route,['sef'=>$new]);
        }
        $write('attribute_value',$row,$fields);
    }
    foreach(['product','product_attribute','category','attribute_group','attribute_value','contents'] as $table){
        $textFields=array_values(array_intersect($columns[$table],['content','seo_content','description','title','seo_title','seo_description','keywords','seo_keywords','name']));
        if($table==='product_attribute')$textFields=['attribute_text'];
        foreach($db->query('SELECT * FROM '.$table)->fetchAll() as $row){
            $fields=[];
            foreach($textFields as $field){
                $text=(string)$row[$field];$result=$text;
                if($table!=='product_attribute'||in_array($row['attribute_id'],$sizeAttributes)){
                    $result=$latinText($result);
                    if($result!==$text)$unicode[$table==='product_attribute'?'technical_sizes':($table==='product'&&$field==='name'?'product_names':'text_fields')]++;
                }
                if($field!=='name'&&$field!=='attribute_text')foreach($map as $old=>$new){
                    foreach(array_unique([$old,rawurlencode($old)]) as $variant){
                        $pattern='~(["\'])(https?://techtires\.ru)?/'.preg_quote($variant,'~').'(?=["\'?#])~iu';
                        $result=preg_replace_callback($pattern,static fn($m)=>$m[1].($m[2]??'').'/'.$new,$result,-1,$count);$links+=$count;
                    }
                }
                if($result!==$text)$fields[$field]=$result;
            }
            $write($table,$row,$fields);
        }
    }
    if($bindings!==hash('sha256',json_encode($db->query('SELECT product_id,attr_id FROM attribute_product ORDER BY product_id,attr_id')->fetchAll())))throw new RuntimeException('Product bindings changed');
}catch(Throwable $error){
    foreach(array_reverse($undo) as [$table,$id,$fields]){$set=implode(',',array_map(static fn($field)=>'`'.$field.'`=?',array_keys($fields)));$db->prepare("UPDATE $table SET $set WHERE id=?")->execute([...array_values($fields),$id]);}
    if($beforeMap===null){if(is_file($mapFile))unlink($mapFile);}else file_put_contents($mapFile,$beforeMap,LOCK_EX);
    throw $error;
}finally{$db->exec('UNLOCK TABLES');}
if(!\ishop\Cache::instance()->clear())throw new RuntimeException('Cache invalidation failed');
if(!class_exists('R'))class_alias(\RedBeanPHP\R::class,'R');\R::setup($config['dsn'],$config['user'],$config['pass']);
$count=(new \app\services\SitemapGenerator())->generate();
echo json_encode(['ok'=>true,'changed_urls'=>count($changedUrls),'cyrillic_urls_fixed'=>count(array_filter(array_keys($changedUrls),static fn($path)=>preg_match('/[хХ]/u',$path))),'cyrillic_fixed'=>$unicode,'updated_links'=>$links,'bindings_preserved'=>true,'sitemap_urls'=>$count,'redirects'=>$map],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
