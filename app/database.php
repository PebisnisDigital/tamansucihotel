<?php
declare(strict_types=1);
require_once __DIR__.'/domain.php';
require_once __DIR__.'/housekeeping.php';
require_once __DIR__.'/cash-ledger.php';
function db(): PDO {
 static $db=null;if($db)return $db;
 $p=__DIR__.'/config.php';if(is_file($p)){$c=require $p;}else{$c=['host'=>getenv('DB_HOST'),'port'=>getenv('DB_PORT')?:'3306','database'=>getenv('DB_NAME'),'user'=>getenv('DB_USER'),'password'=>getenv('DB_PASSWORD')];foreach(['host','database','user','password'] as $key){if($c[$key]===false||$c[$key]==='')throw new RuntimeException('Database belum dikonfigurasi.');}}
 $db=new PDO('mysql:host='.$c['host'].';port='.($c['port']??3306).';dbname='.$c['database'].';charset=utf8mb4',$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $db->exec("SET time_zone = '+08:00'");return $db;
}
function query(PDO $db,string $sql,array $args=[]): PDOStatement {$s=$db->prepare($sql);$s->execute($args);return $s;}
function occupied(PDO $db,string $id,string $a,string $b): int {
 $rows=query($db,"SELECT checkin,checkout,qty FROM bookings WHERE room_id=? AND checkin<? AND checkout>? AND (status IN ('confirmed','checkedin') OR (status='pending' AND expires_at>NOW()))",[$id,$b,$a])->fetchAll();return peakOccupancy(array_merge($rows,maintenanceRows($db,$id,$a,$b)),$a,$b);
}
function lockedRoom(PDO $db,string $id): array {
 $r=query($db,'SELECT * FROM room_types WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)throw new InvalidArgumentException('Kamar tidak ditemukan.');return $r;
}
function transaction(PDO $db, callable $fn): mixed {
 // Each inventory-changing operation locks the room type before reading booking rows.
 $db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$db->beginTransaction();try{$r=$fn();$db->commit();return $r;}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function createBooking(PDO $db,array $in,?int $admin=null): array {
 $id=(string)($in['room']??'');$a=(string)($in['checkin']??'');$b=(string)($in['checkout']??'');$n=stay($a,$b);
 $qty=filter_var($in['qty']??null,FILTER_VALIDATE_INT);$guests=filter_var($in['guests']??null,FILTER_VALIDATE_INT);$name=trim((string)($in['name']??''));$email=trim((string)($in['email']??''));$phone=trim((string)($in['phone']??''));$code=strtoupper(trim((string)($in['voucher']??'')));
 if(!$qty||$qty<1||$qty>100||!$guests||$guests<1||strlen($name)<2||strlen($name)>120||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^[+0-9() .-]{7,40}$/D',$phone)||($code!==''&&!preg_match('/^[A-Z0-9_-]{1,32}$/D',$code)))throw new InvalidArgumentException('Data tamu atau jumlah tidak valid.');
 return transaction($db,function()use($db,$id,$a,$b,$n,$qty,$guests,$name,$email,$phone,$code,$in,$admin){
  $r=lockedRoom($db,$id);if(!$r['active']||$guests>$qty*(int)$r['max_guests'])throw new InvalidArgumentException('Kapasitas tamu tidak sesuai.');
  if($qty>(int)$r['stock']-occupied($db,$id,$a,$b))throw new DomainException('Kamar tidak tersedia untuk tanggal tersebut.');
  $percent=0;if($code!==''){$v=query($db,'SELECT percent FROM vouchers WHERE code=? AND active=1',[$code])->fetch();if(!$v)throw new InvalidArgumentException('Voucher tidak aktif.');$percent=(int)$v['percent'];}
  $m=amount($r,$n,$qty,$percent);if(!isset($in['expected_total'])||filter_var($in['expected_total'],FILTER_VALIDATE_INT)!==$m['total'])throw new DomainException('Tarif berubah. Periksa total terbaru sebelum booking.');$ref='TSA-'.strtoupper(bin2hex(random_bytes(8)));$token=bin2hex(random_bytes(24));
  query($db,"INSERT INTO bookings(ref,lookup_hash,room_id,checkin,checkout,qty,guests,guest_name,email,phone,subtotal,discount,total,voucher,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))",[$ref,hash('sha256',$token),$id,$a,$b,$qty,$guests,$name,$email,$phone,$m['subtotal'],$m['discount'],$m['total'],$code?:null]);
  if($admin!==null){$bid=(int)$db->lastInsertId();query($db,'INSERT INTO audit_log(admin_id,booking_id,event) VALUES(?,?,?)',[$admin,$bid,'manual_booking']);}return $m+['ref'=>$ref,'lookup_token'=>$token,'status'=>'pending','payment'=>'unpaid','hold_minutes'=>30];
 });
}
function adminUpdate(PDO $db,int $admin,string $ref,string $action,string $method='unspecified'): void {
 transaction($db,function()use($db,$admin,$ref,$action,$method){
  $r=query($db,'SELECT room_id FROM bookings WHERE ref=?',[$ref])->fetch();if(!$r)throw new InvalidArgumentException('Reservasi tidak ditemukan.');lockedRoom($db,$r['room_id']);
  $b=query($db,'SELECT *, expires_at>NOW() AS hold_valid FROM bookings WHERE ref=? FOR UPDATE',[$ref])->fetch();$s=$b['status'];$p=$b['payment'];
  switch($action){case 'confirm_manual_payment':if($s!=='pending'||!$b['hold_valid']||$p!=='unpaid')throw new DomainException('Hold sudah habis atau status tidak cocok. Buat reservasi baru.');$s='confirmed';$p='paid';break;
   case 'checkin':$today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Makassar')))->format('Y-m-d');if($s!=='confirmed'||$p!=='paid'||$today<$b['checkin']||$today>=$b['checkout'])throw new DomainException('Check-in tidak valid.');foreach(query($db,'SELECT physical_room_id FROM room_assignments WHERE booking_id=?',[$b['id']])->fetchAll(PDO::FETCH_COLUMN) as $unit){if(housekeepingState($db,(int)$unit)!=='ready')throw new DomainException('Kamar belum ditandai siap oleh housekeeping.');if(unitHasBlock($db,(int)$unit,$today,$b['checkout']))throw new DomainException('Kamar dalam periode maintenance.');if(query($db,"SELECT 1 FROM room_assignments other JOIN bookings ob ON ob.id=other.booking_id WHERE other.physical_room_id=? AND other.booking_id<>? AND ob.status='checkedin' LIMIT 1",[$unit,$b['id']])->fetchColumn())throw new DomainException('Nomor kamar masih ditempati tamu lain.');}$s='checkedin';break;
   case 'checkout':if($s!=='checkedin')throw new DomainException('Check-out tidak valid.');foreach(query($db,'SELECT physical_room_id FROM room_assignments WHERE booking_id=?',[$b['id']])->fetchAll(PDO::FETCH_COLUMN) as $unit)writeHousekeeping($db,(int)$unit,'dirty');$s='checkedout';break;
   case 'cancel':if(!in_array($s,['pending','confirmed'],true))throw new DomainException('Pembatalan tidak valid.');$s='cancelled';break;
   case 'record_refund':if($s!=='cancelled'||$p!=='paid')throw new DomainException('Refund tidak valid.');$p='refunded';break;
   default:throw new InvalidArgumentException('Aksi tidak tersedia.');}
  recordBookingCash($db,$admin,$b,$action,$method);
  query($db,'UPDATE bookings SET status=?,payment=? WHERE id=?',[$s,$p,$b['id']]);query($db,'INSERT INTO audit_log(admin_id,booking_id,event) VALUES(?,?,?)',[$admin,$b['id'],$action]);
 });
}

function getQuote(PDO $db,array $in): array {
 $id=(string)($in['room']??'');$a=(string)($in['checkin']??'');$b=(string)($in['checkout']??'');$n=stay($a,$b);
 $qty=filter_var($in['qty']??null,FILTER_VALIDATE_INT);$g=filter_var($in['guests']??null,FILTER_VALIDATE_INT);
 if(!$qty||$qty<1||$qty>100||!$g||$g<1)throw new InvalidArgumentException('Jumlah tamu/kamar tidak valid.');
 $r=query($db,'SELECT * FROM room_types WHERE id=? AND active=1',[$id])->fetch();if(!$r||$g>$qty*(int)$r['max_guests'])throw new InvalidArgumentException('Kapasitas tamu tidak sesuai.');
 if($qty>(int)$r['stock']-occupied($db,$id,$a,$b))throw new DomainException('Kamar tidak tersedia.');
 $code=strtoupper(trim((string)($in['voucher']??'')));$percent=0;
 if($code!==''){$v=query($db,'SELECT percent FROM vouchers WHERE code=? AND active=1',[$code])->fetch();if(!$v)throw new InvalidArgumentException('Voucher tidak aktif.');$percent=(int)$v['percent'];}
 return amount($r,$n,$qty,$percent)+['nights'=>$n];
}
function saveRoomDb(PDO $db,int $admin,array $in): void {
 $id=(string)($in['id']??'');$vals=[];foreach(['stock','nightly','weekly','monthly','quarterly','annual'] as $key){$v=filter_var($in[$key]??null,FILTER_VALIDATE_INT);$min=$key==='stock'?0:1;$max=$key==='stock'?500:1000000000;if($v===false||$v<$min||$v>$max)throw new InvalidArgumentException('Tarif atau stok tidak valid.');$vals[]=$v;} $approved=$in['longstay_approved']??null;if(!is_bool($approved))throw new InvalidArgumentException('Status persetujuan tidak valid.');$vals[]=(int)$approved;
 transaction($db,function()use($db,$admin,$id,$vals){lockedRoom($db,$id);$d=(new DateTimeImmutable('today',new DateTimeZone('Asia/Makassar')))->format('Y-m-d');$rows=query($db,"SELECT checkin,checkout,qty FROM bookings WHERE room_id=? AND checkout>? AND (status IN ('confirmed','checkedin') OR (status='pending' AND expires_at>NOW()))",[$id,$d])->fetchAll();if($vals[0]<(int)query($db,'SELECT COUNT(*) FROM physical_rooms WHERE room_type_id=?',[$id])->fetchColumn())throw new DomainException('Stok tidak boleh di bawah jumlah nomor kamar terdaftar.');if($vals[0]<peakOccupancy(array_merge($rows,maintenanceRows($db,$id,$d,'9999-12-31')),$d,'9999-12-31'))throw new DomainException('Stok tidak boleh di bawah reservasi aktif.');query($db,'UPDATE room_types SET stock=?,nightly=?,weekly=?,monthly=?,quarterly=?,annual=?,longstay_approved=? WHERE id=?',[...$vals,$id]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'room_update:'.$id]);});
}
function saveVoucherDb(PDO $db,int $admin,array $in): void {
 $code=strtoupper(trim((string)($in['code']??'')));$p=filter_var($in['percent']??null,FILTER_VALIDATE_INT);$active=$in['active']??null;if(!preg_match('/^[A-Z0-9_]{3,24}$/D',$code)||!$p||$p<1||$p>90||!is_bool($active))throw new InvalidArgumentException('Voucher tidak valid.');
 transaction($db,function()use($db,$admin,$code,$p,$active){query($db,'INSERT INTO vouchers(code,percent,active) VALUES(?,?,?) ON DUPLICATE KEY UPDATE percent=VALUES(percent),active=VALUES(active)',[$code,$p,(int)$active]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'voucher_update:'.$code]);});
}

function saveOffer(PDO $db,int $admin,array $in): void {
 $id=(string)($in['id']??''); $r=query($db,'SELECT * FROM offers WHERE id=?',[$id])->fetch();if(!$r)throw new InvalidArgumentException('Produk tidak ditemukan.');
 $keys=$r['kind']==='package'?($id==='ex-newyear'?['deluxe_price']:['standard_price','deluxe_price','suite_price']):['standard_price'];$vals=[];foreach($keys as $k){$v=filter_var($in[$k]??null,FILTER_VALIDATE_INT);if($v===false||$v<1||$v>1000000000)throw new InvalidArgumentException('Harga tidak valid.');$vals[$k]=$v;}
 if($r['kind']==='addon'&&isset($in['price_max'])&&$in['price_max']!==''){$v=filter_var($in['price_max'],FILTER_VALIDATE_INT);if($v===false||$v<$vals['standard_price']||$v>1000000000)throw new InvalidArgumentException('Harga maksimum tidak valid.');$vals['price_max']=$v;} elseif($r['kind']==='addon'){$vals['price_max']=null;}
 $visible=$in['visible']??null;if(!is_bool($visible))throw new InvalidArgumentException('Status tidak valid.');$vals['visible']=(int)$visible;
 transaction($db,function()use($db,$admin,$id,$vals){query($db,'UPDATE offers SET '.implode(',',array_map(fn($k)=>$k.'=?',array_keys($vals))).' WHERE id=?',[...array_values($vals),$id]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'offer_update:'.$id]);});
}
