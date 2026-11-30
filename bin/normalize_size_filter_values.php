<?php
require dirname(__DIR__).'/config/init.php';
require_once ROOT.'/app/services/TireSizeNotation.php';
$config=require ROOT.'/config/config_db.php';
$db=new PDO($config['dsn'],$config['user'],$config['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$groups=$db->query("SELECT id FROM attribute_group WHERE LOWER(url_params)='tiposize'")->fetchAll(PDO::FETCH_COLUMN);
if(count($groups)!==1)throw new RuntimeException('Ambiguous size group');
$group=(int)$groups[0];
$db->exec('CREATE TABLE IF NOT EXISTS attribute_value_backup_notation_20261130 LIKE attribute_value');
$db->exec('LOCK TABLES attribute_value WRITE,attribute_value_backup_notation_20261130 WRITE,url_alias READ,attribute_product READ');
$changed=[];
try {
    $rows=$db->query('SELECT id,value,alias FROM attribute_value WHERE attr_group_id='.$group)->fetchAll();
    $keys=[];
    foreach($rows as $row){$key=mb_strtolower(\app\services\TireSizeNotation::display(trim($row['value'])),'UTF-8');if(isset($keys[$key]))throw new RuntimeException('Conflicting normalized sizes');$keys[$key]=true;}
    $routes=hash('sha256',json_encode($db->query('SELECT * FROM url_alias ORDER BY id')->fetchAll()));
    $bindings=hash('sha256',json_encode($db->query('SELECT product_id,attr_id FROM attribute_product ORDER BY product_id,attr_id')->fetchAll()));
    $db->exec('INSERT IGNORE INTO attribute_value_backup_notation_20261130 SELECT * FROM attribute_value WHERE attr_group_id='.$group);
    $update=$db->prepare('UPDATE attribute_value SET value=? WHERE id=? AND value=? AND alias=?');
    foreach($rows as $row){$value=\app\services\TireSizeNotation::display($row['value']);if($value===$row['value'])continue;$update->execute([$value,$row['id'],$row['value'],$row['alias']]);if($update->rowCount()!==1)throw new RuntimeException('Concurrent size change');$changed[]=$row;}
    $after=$db->query('SELECT id,value,alias FROM attribute_value WHERE attr_group_id='.$group)->fetchAll();
    foreach($after as $row)if(str_contains($row['value'],'*'))throw new RuntimeException('Unconverted size separator');
    if($routes!==hash('sha256',json_encode($db->query('SELECT * FROM url_alias ORDER BY id')->fetchAll()))||$bindings!==hash('sha256',json_encode($db->query('SELECT product_id,attr_id FROM attribute_product ORDER BY product_id,attr_id')->fetchAll())))throw new RuntimeException('Routes or bindings changed');
} catch(Throwable $error) {
    foreach($changed as $row)$db->prepare('UPDATE attribute_value SET value=? WHERE id=?')->execute([$row['value'],$row['id']]);
    throw $error;
} finally {$db->exec('UNLOCK TABLES');}
if(!\ishop\Cache::instance()->clear())throw new RuntimeException('Cache invalidation failed');
echo json_encode(['ok'=>true,'changed'=>count($changed),'remaining_stars'=>0,'urls_preserved'=>true,'bindings_preserved'=>true]);
