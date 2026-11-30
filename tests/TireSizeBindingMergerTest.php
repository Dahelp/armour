<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/services/TireSizeBindingMerger.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE attribute_product (id INTEGER PRIMARY KEY,product_id INTEGER,attr_id INTEGER)');
$db->exec('INSERT INTO attribute_product VALUES (1,100,10),(2,101,10),(3,101,20),(4,100,30)');
$result=\app\services\TireSizeBindingMerger::merge($db,10,20);
if($result!==['moved'=>1,'deduplicated'=>1])throw new RuntimeException('Merge must move missing bindings and remove only duplicates.');
if((int)$db->query('SELECT COUNT(*) FROM attribute_product WHERE attr_id=20')->fetchColumn()!==2)throw new RuntimeException('Both products must remain in the canonical size.');
if((int)$db->query('SELECT COUNT(*) FROM attribute_product WHERE id=4 AND attr_id=30')->fetchColumn()!==1)throw new RuntimeException('Other filters must remain unchanged.');
if(\app\services\TireSizeBindingMerger::merge($db,10,20)!==['moved'=>0,'deduplicated'=>0])throw new RuntimeException('Merge must be idempotent.');
echo "Size binding merge, duplicate removal and unrelated filter preservation passed.\n";
