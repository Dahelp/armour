<?php
declare(strict_types=1);
namespace app\services;

/** Caller owns backup, locking and rollback. Never change products or other filter groups. */
final class TireSizeBindingMerger
{
    public static function merge(\PDO $db,int $source,int $target): array
    {
        if($source<=0||$target<=0||$source===$target)throw new \InvalidArgumentException('Distinct size values are required.');
        $read=$db->prepare('SELECT * FROM attribute_product WHERE attr_id=?');$read->execute([$source]);
        $moved=0;$deduplicated=0;
        foreach($read->fetchAll(\PDO::FETCH_ASSOC) as $binding){
            $check=$db->prepare('SELECT COUNT(*) FROM attribute_product WHERE product_id=? AND attr_id=?');$check->execute([$binding['product_id'],$target]);
            if($check->fetchColumn()){$db->prepare('DELETE FROM attribute_product WHERE id=?')->execute([$binding['id']]);$deduplicated++;}
            else{$db->prepare('UPDATE attribute_product SET attr_id=? WHERE id=?')->execute([$target,$binding['id']]);$moved++;}
        }
        return ['moved'=>$moved,'deduplicated'=>$deduplicated];
    }
}
