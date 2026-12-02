<?php
declare(strict_types=1);
// No server-side fetching of externally hosted photos.
function saveProductPhoto(PDO $db,int $admin,array $in): void {
 $kind=$in['kind']??null;$id=managementText($in['id']??null,32);$url=managementText($in['photo_url']??'',1000,false);
 if(!in_array($kind,['room','offer'],true))throw new InvalidArgumentException('Jenis produk tidak valid.');
 if($url!==''&&(!filter_var($url,FILTER_VALIDATE_URL)||parse_url($url,PHP_URL_SCHEME)!=='https'||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null))throw new InvalidArgumentException('Gunakan URL foto HTTPS publik tanpa kredensial.');
 $table=$kind==='room'?'room_types':'offers';
 transaction($db,function()use($db,$admin,$kind,$id,$url,$table){if(!query($db,"SELECT id FROM $table WHERE id=? FOR UPDATE",[$id])->fetch())throw new InvalidArgumentException('Produk tidak ditemukan.');query($db,'INSERT INTO product_media(kind,product_id,photo_url) VALUES(?,?,?) ON DUPLICATE KEY UPDATE photo_url=VALUES(photo_url)',[$kind,$id,$url]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'product_photo:'.$kind.':'.$id]);});
}
function createPhysicalRoom(PDO $db,int $admin,array $in): int {
 $type=managementText($in['room_type_id']??null,24);$number=managementText($in['room_number']??null,30);$floor=managementText($in['floor_label']??'',30,false);
 if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.-]{0,29}$/D',$number))throw new InvalidArgumentException('Nomor kamar tidak valid.');
 return transaction($db,function()use($db,$admin,$type,$number,$floor){
  $r=lockedRoom($db,$type);if((int)query($db,'SELECT COUNT(*) FROM physical_rooms WHERE room_type_id=?',[$type])->fetchColumn()>=(int)$r['stock'])throw new DomainException('Jumlah nomor kamar sudah mencapai stok tipe kamar.');
  if(query($db,'SELECT id FROM physical_rooms WHERE room_number=?',[$number])->fetch())throw new DomainException('Nomor kamar sudah terdaftar.');
  try{query($db,'INSERT INTO physical_rooms(room_type_id,room_number,floor_label) VALUES(?,?,?)',[$type,$number,$floor]);}catch(PDOException $e){if($e->getCode()==='23000')throw new DomainException('Nomor kamar sudah terdaftar.');throw $e;}
  $id=(int)$db->lastInsertId();query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'physical_room_create:'.$id]);return $id;
 });
}
function physicalRoomBoard(PDO $db,string $date): array {
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);if(!$d||$d->format('Y-m-d')!==$date)throw new InvalidArgumentException('Tanggal tidak valid.');
 $rooms=query($db,'SELECT p.id,p.room_type_id,p.room_number,p.floor_label,COALESCE(h.status,\'inspection\') AS housekeeping FROM physical_rooms p LEFT JOIN housekeeping_status h ON h.physical_room_id=p.id ORDER BY p.floor_label,p.room_number')->fetchAll();
 $assignments=query($db,"SELECT a.physical_room_id,b.ref,b.room_id,b.guest_name,b.checkin,b.checkout,b.status FROM room_assignments a JOIN bookings b ON b.id=a.booking_id WHERE b.status IN ('confirmed','checkedin') AND b.checkin<=? AND (b.checkout>? OR (b.status='checkedin' AND b.checkout<=CURDATE() AND ?>=CURDATE()))",[$date,$date,$date])->fetchAll();
 return ['rooms'=>$rooms,'assignments'=>$assignments,'blocks'=>maintenanceList($db)];
}
function assignmentOptions(PDO $db,string $ref): array {
 $b=query($db,'SELECT id,ref,room_id,qty,status,checkin,checkout FROM bookings WHERE ref=?',[$ref])->fetch();if(!$b)throw new InvalidArgumentException('Reservasi tidak ditemukan.');
 $rooms=query($db,'SELECT id,room_number,floor_label FROM physical_rooms WHERE room_type_id=? ORDER BY room_number',[$b['room_id']])->fetchAll();
 $chosen=array_map('intval',query($db,'SELECT physical_room_id FROM room_assignments WHERE booking_id=?',[$b['id']])->fetchAll(PDO::FETCH_COLUMN));
 $blocked=array_map('intval',query($db,"SELECT DISTINCT a.physical_room_id FROM room_assignments a JOIN bookings other ON other.id=a.booking_id WHERE other.room_id=? AND other.id<>? AND other.status IN ('confirmed','checkedin') AND ((other.checkin<? AND other.checkout>?) OR (other.status='checkedin' AND other.checkout<=CURDATE()))",[$b['room_id'],$b['id'],$b['checkout'],$b['checkin']])->fetchAll(PDO::FETCH_COLUMN));
 foreach($rooms as &$r){$r['selected']=in_array((int)$r['id'],$chosen,true);$r['blocked']=in_array((int)$r['id'],$blocked,true)||unitHasBlock($db,(int)$r['id'],$b['checkin'],$b['checkout']);}unset($r);
 return ['booking'=>$b,'rooms'=>$rooms];
}
function assignPhysicalRooms(PDO $db,int $admin,array $in): void {
 $ref=managementText($in['ref']??null,32);$ids=$in['room_ids']??null;
 if(!is_array($ids)||!array_is_list($ids)||count($ids)>100)throw new InvalidArgumentException('Daftar kamar tidak valid.');
 $ids=array_map(fn($v)=>managementInt($v,1,PHP_INT_MAX),$ids);if(count($ids)!==count(array_unique($ids)))throw new InvalidArgumentException('Nomor kamar duplikat.');
 transaction($db,function()use($db,$admin,$ref,$ids){
  $r=query($db,'SELECT room_id FROM bookings WHERE ref=?',[$ref])->fetch();if(!$r)throw new InvalidArgumentException('Reservasi tidak ditemukan.');lockedRoom($db,$r['room_id']);
  $b=query($db,'SELECT * FROM bookings WHERE ref=? FOR UPDATE',[$ref])->fetch();if($b['status']!=='confirmed')throw new DomainException('Penempatan hanya untuk reservasi terkonfirmasi sebelum check-in.');
  if(count($ids)!==0&&count($ids)!==(int)$b['qty'])throw new InvalidArgumentException('Pilih tepat sebanyak kamar yang dipesan, atau kosongkan semua.');
  foreach($ids as $id){
   $p=query($db,'SELECT id FROM physical_rooms WHERE id=? AND room_type_id=?',[$id,$b['room_id']])->fetch();if(!$p)throw new InvalidArgumentException('Nomor kamar tidak sesuai tipe.');
   $taken=query($db,"SELECT 1 FROM room_assignments a JOIN bookings other ON other.id=a.booking_id WHERE a.physical_room_id=? AND other.id<>? AND other.status IN ('confirmed','checkedin') AND ((other.checkin<? AND other.checkout>?) OR (other.status='checkedin' AND other.checkout<=CURDATE())) LIMIT 1",[$id,$b['id'],$b['checkout'],$b['checkin']])->fetchColumn();
   if(unitHasBlock($db,$id,$b['checkin'],$b['checkout']))throw new DomainException('Nomor kamar dalam periode maintenance.');if($taken)throw new DomainException('Salah satu nomor kamar sudah terpakai. Muat ulang pilihan.');
  }
  query($db,'DELETE FROM room_assignments WHERE booking_id=?',[$b['id']]);foreach($ids as $id)query($db,'INSERT INTO room_assignments(booking_id,physical_room_id) VALUES(?,?)',[$b['id'],$id]);
  query($db,'INSERT INTO audit_log(admin_id,booking_id,event) VALUES(?,?,?)',[$admin,$b['id'],'physical_room_assignment']);
 });
}
