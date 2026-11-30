<?php
require dirname(__DIR__).'/config/init.php';
require_once ROOT.'/app/services/TireSizeBindingMerger.php';
$config=require ROOT.'/config/config_db.php';
$db=new PDO($config['dsn'],$config['user'],$config['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$groups=$db->query("SELECT id FROM attribute_group WHERE LOWER(url_params)='tiposize'")->fetchAll(PDO::FETCH_COLUMN);if(count($groups)!==1)throw new RuntimeException('Ambiguous size group');
$attributeIds=$db->query("SELECT id FROM attribute WHERE LOWER(attribute_name)='размер шины'")->fetchAll(PDO::FETCH_COLUMN);
$optional=[];foreach(['technics_tiposize','tiposize'] as $table){$s=$db->prepare('SHOW TABLES LIKE ?');$s->execute([$table]);if($s->fetchColumn()&&in_array('value_id',$db->query('SHOW COLUMNS FROM '.$table)->fetchAll(PDO::FETCH_COLUMN)))$optional[]=$table;}
$tables=['attribute_value','attribute_product','url_alias','product_attribute',...$optional];$locks=[];
foreach($tables as $table){$db->exec("CREATE TABLE IF NOT EXISTS {$table}_backup_merge205_20261130 LIKE $table");$locks[]="$table WRITE";$locks[]="{$table}_backup_merge205_20261130 WRITE";}
$snapshots=[];$technical=[];$result=['moved'=>0,'deduplicated'=>0];$copied=0;$linked=0;
$db->exec('LOCK TABLES '.implode(',',$locks));
try{
    $s=$db->prepare('SELECT * FROM attribute_value WHERE attr_group_id=? AND value IN (?,?)');$s->execute([$groups[0],'20.5 70-16','20.5/70-16']);$sizes=array_column($s->fetchAll(),null,'value');
    if(!isset($sizes['20.5/70-16'])||$sizes['20.5/70-16']['hide']!=='show'||$sizes['20.5/70-16']['alias']!=='tiposize-20.5/70-16')throw new RuntimeException('Canonical size missing, hidden or renamed');
    $target=$sizes['20.5/70-16'];$targetId=(int)$target['id'];$source=$sizes['20.5 70-16']??null;
    if($source){
        if($source['alias']!=='tiposize-20.5-70-16')throw new RuntimeException('Duplicate URL changed since review');
        $sourceId=(int)$source['id'];$ids="$sourceId,$targetId";
        $conditions=['attribute_value'=>"id IN ($ids)",'attribute_product'=>"attr_id IN ($ids)",'url_alias'=>"LOWER(view)='tiposize' AND urlid IN ($ids)"];
        foreach($optional as $table)$conditions[$table]="value_id IN ($ids)";
        foreach($conditions as $table=>$condition){$snapshots[$table]=[$condition,$db->query("SELECT * FROM $table WHERE $condition")->fetchAll()];$db->exec("INSERT IGNORE INTO {$table}_backup_merge205_20261130 SELECT * FROM $table WHERE $condition");}
        $expected=array_values(array_unique(array_column($snapshots['attribute_product'][1],'product_id')));sort($expected);
        $result=\app\services\TireSizeBindingMerger::merge($db,$sourceId,$targetId);
        foreach(['title','description','keywords','content'] as $field)if(trim((string)($target[$field]??''))===''&&trim((string)($source[$field]??''))!==''){$db->prepare("UPDATE attribute_value SET `$field`=? WHERE id=?")->execute([str_replace('20.5 70-16','20.5/70-16',$source[$field]),$targetId]);$copied++;}
        foreach($optional as $table){
            $rows=$snapshots[$table][1];$canonical=array_values(array_filter($rows,static fn($r)=>(int)$r['value_id']===$targetId));
            foreach($rows as $row)if((int)$row['value_id']===$sourceId){
                $duplicate=null;foreach($canonical as $candidate)if($table==='tiposize'||($candidate['technics_id']===$row['technics_id']&&$candidate['tip_size']===$row['tip_size'])){$duplicate=$candidate;break;}
                if($duplicate){foreach(['title','description','keywords','content'] as $field)if(array_key_exists($field,$row)&&trim((string)$duplicate[$field])===''&&trim((string)$row[$field])!=='')$db->prepare("UPDATE $table SET `$field`=? WHERE id=?")->execute([$row[$field],$duplicate['id']]);$db->prepare("DELETE FROM $table WHERE id=?")->execute([$row['id']]);}
                else{$db->prepare("UPDATE $table SET value_id=? WHERE id=?")->execute([$targetId,$row['id']]);$row['value_id']=$targetId;$canonical[]=$row;}$linked++;
            }
        }
        if($attributeIds){$condition="attribute_id IN (".implode(',',array_map('intval',$attributeIds)).") AND attribute_text='20.5 70-16'";$technical=$db->query('SELECT * FROM product_attribute WHERE '.$condition)->fetchAll();$db->exec('INSERT IGNORE INTO product_attribute_backup_merge205_20261130 SELECT * FROM product_attribute WHERE '.$condition);$db->exec("UPDATE product_attribute SET attribute_text='20.5/70-16' WHERE $condition");}
        $db->prepare("DELETE FROM url_alias WHERE LOWER(view)='tiposize' AND urlid=?")->execute([$sourceId]);
        $db->prepare('DELETE FROM attribute_value WHERE id=?')->execute([$sourceId]);
        $s=$db->prepare('SELECT DISTINCT product_id FROM attribute_product WHERE attr_id=? ORDER BY product_id');$s->execute([$targetId]);$actual=$s->fetchAll(PDO::FETCH_COLUMN);sort($actual);if($actual!=$expected)throw new RuntimeException('Merged product set differs');
    }
    $s=$db->prepare('SELECT COUNT(DISTINCT product_id) FROM attribute_product WHERE attr_id=?');$s->execute([$targetId]);$products=(int)$s->fetchColumn();
}catch(Throwable $error){
    foreach($snapshots as $table=>[$condition,$rows]){$db->exec("DELETE FROM $table WHERE $condition");foreach($rows as $row){$cols=implode(',',array_map(static fn($k)=>'`'.$k.'`',array_keys($row)));$db->prepare("INSERT INTO $table ($cols) VALUES (".implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));}}
    foreach($technical as $row)$db->prepare('UPDATE product_attribute SET attribute_text=? WHERE id=?')->execute([$row['attribute_text'],$row['id']]);throw $error;
}finally{$db->exec('UNLOCK TABLES');}
if(!\ishop\Cache::instance()->clear())throw new RuntimeException('Cache invalidation failed');
if(!class_exists('R'))class_alias(\RedBeanPHP\R::class,'R');\R::setup($config['dsn'],$config['user'],$config['pass']);$urls=(new \app\services\SitemapGenerator())->generate();
echo json_encode(['ok'=>true,'source_found'=>(bool)$source,'moved'=>$result['moved'],'deduplicated'=>$result['deduplicated'],'canonical_products'=>$products,'technical_sizes_fixed'=>count($technical),'related_references'=>$linked,'seo_fields_preserved'=>$copied,'canonical_alias'=>$target['alias'],'sitemap_urls'=>$urls]);
