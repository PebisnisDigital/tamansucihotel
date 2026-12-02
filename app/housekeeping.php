<?php
declare(strict_types=1);
function maintenanceRows(PDO $db,string $type,string $a,string $b): array {
 return query($db,"SELECT m.start_date AS checkin,m.end_date AS checkout,1 AS qty FROM maintenance_blocks m JOIN physical_rooms p ON p.id=m.physical_room_id WHERE m.active=1 AND p.room_type_id=? AND m.start_date<? AND m.end_date>?",[$type,$b,$a])->fetchAll();
}
function maintenanceList(PDO $db): array {
 return query($db,"SELECT m.id,m.physical_room_id,p.room_type_id,p.room_number,m.start_date,m.end_date,m.kind,m.reason,m.active,m.released_at FROM maintenance_blocks m JOIN physical_rooms p ON p.id=m.physical_room_id WHERE m.active=1 ORDER BY m.start_date,m.id")->fetchAll();
}
function unitHasBlock(PDO $db,int $id,string $a,string $b): bool {
 return (bool)query($db,'SELECT 1 FROM maintenance_blocks WHERE physical_room_id=? AND active=1 AND start_date<? AND end_date>? LIMIT 1',[$id,$b,$a])->fetchColumn();
}
function housekeepingState(PDO $db,int $id): string {
 return query($db,'SELECT status FROM housekeeping_status WHERE physical_room_id=?',[$id])->fetchColumn()?:'inspection';
}
function writeHousekeeping(PDO $db,int $id,string $status): void {
 query($db,'INSERT INTO housekeeping_status(physical_room_id,status) VALUES(?,?) ON DUPLICATE KEY UPDATE status=VALUES(status)',[$id,$status]);
}
function lockUnitType(PDO $db,int $id): array {
 $p=query($db,'SELECT id,room_type_id FROM physical_rooms WHERE id=?',[$id])->fetch();
 if(!$p)throw new InvalidArgumentException('Nomor kamar tidak ditemukan.');
 return lockedRoom($db,$p['room_type_id']);
}
function saveHousekeeping(PDO $db,int $admin,array $in): void {
 $id=managementInt($in['id']??null,1,PHP_INT_MAX);$status=$in['status']??null;
 if(!in_array($status,['inspection','ready','dirty','cleaning'],true))throw new InvalidArgumentException('Status kebersihan tidak valid.');
 transaction($db,function()use($db,$admin,$id,$status){
  lockUnitType($db,$id);
  if(query($db,"SELECT 1 FROM room_assignments a JOIN bookings b ON b.id=a.booking_id WHERE a.physical_room_id=? AND b.status='checkedin' LIMIT 1",[$id])->fetchColumn())throw new DomainException('Tamu masih check-in. Ubah kebersihan setelah check-out.');
  writeHousekeeping($db,$id,$status);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'housekeeping:'.$id.':'.$status]);
 });
}
function createMaintenance(PDO $db,int $admin,array $in): int {
 $id=managementInt($in['physical_room_id']??null,1,PHP_INT_MAX);$a=managementText($in['start_date']??null,10);$b=managementText($in['end_date']??null,10);stay($a,$b);
 $kind=$in['kind']??null;if(!in_array($kind,['repair','renovation','out_of_order'],true))throw new InvalidArgumentException('Jenis maintenance tidak valid.');
 $reason=managementText($in['reason']??null,255);
 return transaction($db,function()use($db,$admin,$id,$a,$b,$kind,$reason){
  $r=lockUnitType($db,$id);
  if(unitHasBlock($db,$id,$a,$b))throw new DomainException('Periode maintenance kamar ini sudah ada.');
  if(query($db,"SELECT 1 FROM room_assignments x JOIN bookings z ON z.id=x.booking_id WHERE x.physical_room_id=? AND z.status IN ('confirmed','checkedin') AND ((z.checkin<? AND z.checkout>?) OR (z.status='checkedin' AND z.checkout<=CURDATE())) LIMIT 1",[$id,$b,$a])->fetchColumn())throw new DomainException('Nomor kamar sudah ditempatkan untuk tamu pada periode ini.');
  if(occupied($db,$r['id'],$a,$b)>=(int)$r['stock'])throw new DomainException('Stok tidak cukup untuk memblokir kamar. Selesaikan konflik reservasi dulu.');
  query($db,'INSERT INTO maintenance_blocks(physical_room_id,start_date,end_date,kind,reason) VALUES(?,?,?,?,?)',[$id,$a,$b,$kind,$reason]);$block=(int)$db->lastInsertId();
  query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'maintenance_create:'.$block]);return $block;
 });
}
function releaseMaintenance(PDO $db,int $admin,array $in): void {
 $id=managementInt($in['id']??null,1,PHP_INT_MAX);
 transaction($db,function()use($db,$admin,$id){
  $m=query($db,'SELECT physical_room_id FROM maintenance_blocks WHERE id=?',[$id])->fetch();if(!$m)throw new InvalidArgumentException('Jadwal tidak ditemukan.');
  lockUnitType($db,(int)$m['physical_room_id']);
  $m=query($db,'SELECT * FROM maintenance_blocks WHERE id=? FOR UPDATE',[$id])->fetch();
  if(!$m['active'])throw new DomainException('Jadwal sudah dilepas.');
  query($db,'UPDATE maintenance_blocks SET active=0,released_at=NOW() WHERE id=?',[$id]);
  if($m['start_date']<=dateHotelToday()&&$m['end_date']>dateHotelToday())writeHousekeeping($db,(int)$m['physical_room_id'],'inspection');
  query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'maintenance_release:'.$id]);
 });
}
function dateHotelToday(): string {return (new DateTimeImmutable('today',new DateTimeZone('Asia/Makassar')))->format('Y-m-d');}
