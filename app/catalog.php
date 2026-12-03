<?php
declare(strict_types=1);
function catalogLinks(PDO $db,bool $all=false): array {
 return query($db,"SELECT c.product_kind,c.product_id,c.variant,c.checkout_url FROM catalog_checkout c LEFT JOIN room_types r ON c.product_kind='room' AND r.id=c.product_id LEFT JOIN offers o ON c.product_kind='offer' AND o.id=c.product_id".($all?'':" WHERE (r.active=1 OR o.visible=1) AND c.checkout_url<>''"))->fetchAll();
}
function catalogSaveLink(PDO $db,int $admin,array $in): void {
 $kind=$in['kind']??null;$id=managementText($in['id']??null,32);$variant=managementText($in['variant']??null,16);$url=managementText($in['url']??'',2000,false);
 if(!in_array($kind,['room','offer'],true))throw new InvalidArgumentException('Jenis produk tidak valid.');
 if($url!==''&&(!filter_var($url,FILTER_VALIDATE_URL)||parse_url($url,PHP_URL_SCHEME)!=='https'||!parse_url($url,PHP_URL_HOST)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null))throw new InvalidArgumentException('Gunakan URL checkout HTTPS publik tanpa kredensial.');
 transaction($db,function()use($db,$admin,$kind,$id,$variant,$url){
  $r=$kind==='room'?query($db,'SELECT id FROM room_types WHERE id=? FOR UPDATE',[$id])->fetch():query($db,'SELECT id,kind FROM offers WHERE id=? FOR UPDATE',[$id])->fetch();
  if(!$r)throw new InvalidArgumentException('Produk tidak ditemukan.');
  $allowed=$kind==='room'?['1','7','30','90','365']:($r['kind']==='package'?($id==='ex-newyear'?['deluxe']:['standard','deluxe','suite']):['default']);
  if(!in_array($variant,$allowed,true))throw new InvalidArgumentException('Varian tidak valid.');
  query($db,'INSERT INTO catalog_checkout(product_kind,product_id,variant,checkout_url) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE checkout_url=VALUES(checkout_url)',[$kind,$id,$variant,$url]);
  query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'catalog_link:'.$kind.':'.$id.':'.$variant]);
 });
}
