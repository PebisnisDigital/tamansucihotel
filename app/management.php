<?php
declare(strict_types=1);
function managementText(mixed $v,int $max,bool $required=true): string {
 if(!is_string($v)||strlen($v)>$max||($required&&trim($v)===''))throw new InvalidArgumentException('Isian teks tidak valid.');
 return trim($v);
}
function managementInt(mixed $v,int $min,int $max): int {
 $n=filter_var($v,FILTER_VALIDATE_INT);if($n===false||$n<$min||$n>$max)throw new InvalidArgumentException('Angka di luar batas.');return $n;
}
function hotelSettings(PDO $db): array {
 $r=query($db,'SELECT hotel_name,location_label,address,phone,email,accent,logo_url FROM hotel_settings WHERE id=1')->fetch();if(!$r)throw new RuntimeException('Hotel settings unavailable');return $r;
}
function saveHotelSettings(PDO $db,int $admin,array $in): void {
 $name=managementText($in['hotel_name']??null,100);$location=managementText($in['location_label']??null,100);$address=managementText($in['address']??null,255);
 $phone=managementText($in['phone']??null,40);$email=managementText($in['email']??null,254);$accent=managementText($in['accent']??null,7);$logo=managementText($in['logo_url']??'',500,false);
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^[+0-9() .-]{7,40}$/D',$phone)||!preg_match('/^#[0-9a-fA-F]{6}$/D',$accent))throw new InvalidArgumentException('Email, telepon atau warna tidak valid.');
 if($logo!==''&&(!filter_var($logo,FILTER_VALIDATE_URL)||parse_url($logo,PHP_URL_SCHEME)!=='https'||parse_url($logo,PHP_URL_USER)!==null||parse_url($logo,PHP_URL_PASS)!==null))throw new InvalidArgumentException('Logo harus berupa URL HTTPS publik tanpa kredensial.');
 transaction($db,function()use($db,$admin,$name,$location,$address,$phone,$email,$accent,$logo){
 query($db,'UPDATE hotel_settings SET hotel_name=?,location_label=?,address=?,phone=?,email=?,accent=?,logo_url=?,updated_at=NOW() WHERE id=1',[$name,$location,$address,$phone,$email,$accent,$logo]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'hotel_settings_update']);});
}
function createRoomType(PDO $db,int $admin,array $in): string {
 $id='room-'.bin2hex(random_bytes(6));$name=managementText($in['name']??null,100);
 $stock=managementInt($in['stock']??null,0,500);$max=managementInt($in['max_guests']??null,1,20);
 $rates=[];foreach(['nightly','weekly','monthly','quarterly','annual'] as $k)$rates[]=managementInt($in[$k]??null,1,1000000000);
 $approved=$in['longstay_approved']??false;if(!is_bool($approved))throw new InvalidArgumentException('Status tidak valid.');
 transaction($db,function()use($db,$admin,$id,$name,$stock,$max,$rates,$approved){query($db,'INSERT INTO room_types(id,name,stock,max_guests,nightly,weekly,monthly,quarterly,annual,longstay_approved,active) VALUES(?,?,?,?,?,?,?,?,?,?,1)',[$id,$name,$stock,$max,...$rates,(int)$approved]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'room_create:'.$id]);});return $id;
}
function createHotelOffer(PDO $db,int $admin,array $in): string {
 $id='offer-'.bin2hex(random_bytes(6));$kind=$in['kind']??null;if(!in_array($kind,['package','addon'],true))throw new InvalidArgumentException('Jenis produk tidak valid.');
 $name=managementText($in['name']??null,120);$unit=managementText($in['unit']??null,80);$desc=managementText($in['description']??'',1800,false);
 $price=managementInt($in['standard_price']??null,1,1000000000);$n=$kind==='package'?managementInt($in['nights']??null,1,730):0;
 $deluxe=$kind==='package'?managementInt($in['deluxe_price']??null,1,1000000000):null;$suite=$kind==='package'?managementInt($in['suite_price']??null,1,1000000000):null;
 $max=null;if($kind==='addon'&&isset($in['price_max'])&&$in['price_max']!=='')$max=managementInt($in['price_max'],$price,1000000000);
 $visible=$in['visible']??false;if(!is_bool($visible))throw new InvalidArgumentException('Status tidak valid.');
 transaction($db,function()use($db,$admin,$id,$kind,$name,$unit,$desc,$price,$n,$deluxe,$suite,$max,$visible){query($db,'INSERT INTO offers(id,kind,name,nights,standard_price,deluxe_price,suite_price,unit,price_max,description,visible) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$id,$kind,$name,$n,$price,$deluxe,$suite,$unit,$max,$desc,(int)$visible]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'offer_create:'.$id]);});return $id;
}
