<?php
declare(strict_types=1);
// Staging only. Temporary tables are scoped to this single PDO connection.
// Never insert or delete real guest records.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/database.php';
require __DIR__.'/../app/management.php';
require __DIR__.'/../app/room-operations.php';
require __DIR__.'/../app/staff.php';
require __DIR__.'/../app/crm.php';
$db=db();$checks=0;
function checkSmoke(bool $ok,string $name): void {global $checks;if(!$ok)throw new RuntimeException($name);$checks++;echo "PASS ".$name.PHP_EOL;}
function rejects(callable $fn,string $name): void {try{$fn();}catch(DomainException|InvalidArgumentException $e){checkSmoke(true,$name);return;}throw new RuntimeException($name);}
try{
 checkSmoke((bool)query($db,'SELECT 1 FROM schema_versions WHERE version=?',['v4.1'])->fetchColumn(),'schema version');
 $rooms=query($db,'SELECT * FROM room_types')->fetchAll();$ids=array_column($rooms,'id');
 checkSmoke(!array_diff(['standard','double','twin','suite'],$ids),'room catalog');
 checkSmoke((int)query($db,'SELECT COUNT(*) FROM offers')->fetchColumn()>=20,'offer catalog');
 checkSmoke((int)query($db,"SELECT COUNT(*) FROM admins WHERE active=1 AND role='owner'")->fetchColumn()>0,'owner exists');
 // Each CREATE TEMPORARY TABLE LIKE copies structure without foreign keys or rows.
 // Same-name temporary tables shadow permanent tables for this connection only.
 foreach(['room_types','bookings','vouchers','audit_log','physical_rooms','room_assignments','product_media','housekeeping_status','maintenance_blocks','cash_ledger','crm_preferences'] as $table){
   $copy="qa_copy_".$table;
   $db->exec("CREATE TEMPORARY TABLE `$copy` LIKE `$table`");
   $db->exec("CREATE TEMPORARY TABLE `$table` LIKE `$copy`");
   $db->exec("DROP TEMPORARY TABLE `$copy`");
 }
 query($db,'INSERT INTO room_types(id,name,stock,max_guests,nightly,weekly,monthly,quarterly,annual,longstay_approved) VALUES(?,?,?,?,?,?,?,?,?,?)',['qa-room','QA room',1,2,1500000,7350000,22500000,60750000,191625000,0]);
 query($db,'INSERT INTO vouchers(code,percent,active) VALUES(?,?,?)',['QA10',10,1]);
 $today=new DateTimeImmutable('today',new DateTimeZone('Asia/Makassar'));
 $a=$today->format('Y-m-d');$b=$today->modify('+2 days')->format('Y-m-d');
 $in=['room'=>'qa-room','checkin'=>$a,'checkout'=>$b,'qty'=>1,'guests'=>2,'name'=>'QA Dummy','email'=>'qa@example.invalid','phone'=>'0000000000','voucher'=>'QA10'];
 $q=getQuote($db,$in);checkSmoke($q['total']===2700000&&$q['discount']===300000,'two-night price and voucher');
 rejects(fn()=>getQuote($db,array_replace($in,['guests'=>3])),'guest capacity');
 rejects(fn()=>getQuote($db,array_replace($in,['checkout'=>$today->modify('+7 days')->format('Y-m-d')])),'unapproved long stay');
 rejects(fn()=>createBooking($db,$in+['expected_total'=>1]),'reject tampered total');
 $booking=createBooking($db,$in+['expected_total'=>$q['total']]);
 checkSmoke($booking['status']==='pending'&&$booking['payment']==='unpaid','booking pending');
 checkSmoke(occupied($db,'qa-room',$a,$b)===1,'inventory held');
 rejects(fn()=>createBooking($db,$in+['expected_total'=>$q['total']]),'reject overlapping booking');
 $row=query($db,'SELECT lookup_hash FROM bookings WHERE ref=?',[$booking['ref']])->fetch();
 checkSmoke(hash_equals($row['lookup_hash'],hash('sha256',$booking['lookup_token'])),'private lookup token');
 adminUpdate($db,1,$booking['ref'],'confirm_manual_payment');
 $row=query($db,'SELECT status,payment FROM bookings WHERE ref=?',[$booking['ref']])->fetch();
 checkSmoke($row['status']==='confirmed'&&$row['payment']==='paid','manual payment confirmation');
 $physical=createPhysicalRoom($db,1,['room_type_id'=>'qa-room','room_number'=>'QA101','floor_label'=>'QA']);
 rejects(fn()=>createPhysicalRoom($db,1,['room_type_id'=>'qa-room','room_number'=>'QA102']),'physical count capped');
 assignPhysicalRooms($db,1,['ref'=>$booking['ref'],'room_ids'=>[$physical]]);
 checkSmoke((int)query($db,'SELECT COUNT(*) FROM room_assignments')->fetchColumn()===1,'physical assignment persisted');
 checkSmoke(assignmentOptions($db,$booking['ref'])['rooms'][0]['selected'],'assignment visible');
 saveProductPhoto($db,1,['kind'=>'room','id'=>'qa-room','photo_url'=>'https://example.invalid/room.webp']);
 checkSmoke(query($db,'SELECT photo_url FROM product_media')->fetchColumn()==='https://example.invalid/room.webp','photo reference persisted');
 rejects(fn()=>adminUpdate($db,1,$booking['ref'],'checkin'),'uninspected room blocks check-in');
 saveHousekeeping($db,1,['id'=>$physical,'status'=>'ready']);
 rejects(fn()=>createMaintenance($db,1,['physical_room_id'=>$physical,'start_date'=>$a,'end_date'=>$b,'kind'=>'repair','reason'=>'QA conflict']),'assigned room maintenance rejected');
 adminUpdate($db,1,$booking['ref'],'checkin');
 adminUpdate($db,1,$booking['ref'],'checkout');
 checkSmoke(query($db,'SELECT status FROM bookings WHERE ref=?',[$booking['ref']])->fetchColumn()==='checkedout','check-in and check-out');
 $second=createBooking($db,$in+['expected_total'=>$q['total']]);
 adminUpdate($db,1,$second['ref'],'cancel');
 checkSmoke(occupied($db,'qa-room',$a,$b)===0,'cancellation releases stock');
 $third=createBooking($db,$in+['expected_total'=>$q['total']]);
 query($db,'UPDATE bookings SET expires_at=DATE_SUB(NOW(),INTERVAL 1 SECOND) WHERE ref=?',[$third['ref']]);
 checkSmoke(occupied($db,'qa-room',$a,$b)===0,'expired hold releases stock');
 rejects(fn()=>adminUpdate($db,1,$third['ref'],'confirm_manual_payment'),'expired payment rejected');
 checkSmoke((int)query($db,'SELECT COUNT(*) FROM audit_log')->fetchColumn()===8,'admin audit events');
 checkSmoke(housekeepingState($db,$physical)==='dirty','checkout marks room dirty');
 $block=createMaintenance($db,1,['physical_room_id'=>$physical,'start_date'=>$a,'end_date'=>$b,'kind'=>'repair','reason'=>'QA block']);
 checkSmoke(occupied($db,'qa-room',$a,$b)===1,'maintenance consumes stock');
 rejects(fn()=>getQuote($db,$in),'maintenance blocks quote');
 rejects(fn()=>createBooking($db,$in+['expected_total'=>$q['total']]),'maintenance blocks reservation');
 checkSmoke(occupied($db,'qa-room',$b,$today->modify('+3 days')->format('Y-m-d'))===0,'maintenance end date exclusive');
 releaseMaintenance($db,1,['id'=>$block]);checkSmoke(occupied($db,'qa-room',$a,$b)===0,'release restores stock');
 checkSmoke(!staffCan('housekeeping','admin_bookings'),'housekeeping cannot read guest bookings');
 checkSmoke(!staffCan('reception','admin_room_save'),'reception cannot change rates');
 checkSmoke(staffCan('technician','admin_maintenance_create')&&!staffCan('technician','admin_housekeeping_save'),'technician scope');
 checkSmoke(staffCanEvent('accounting','confirm_manual_payment')&&!staffCanEvent('accounting','checkin'),'accounting scope');
 checkSmoke(!staffCan('manager','admin_staff_create')&&!staffCan('manager','admin_payment_save'),'manager restricted');
 checkSmoke((bool)query($db,'SELECT 1 FROM schema_versions WHERE version=?',['v7.3'])->fetchColumn(),'staff schema version');
 checkSmoke((int)query($db,"SELECT amount FROM cash_ledger WHERE source='booking_payment'")->fetchColumn()===2700000,'payment creates ledger entry');
 $cashBooking=createBooking($db,$in+['expected_total'=>$q['total']]);adminUpdate($db,1,$cashBooking['ref'],'confirm_manual_payment','bank');adminUpdate($db,1,$cashBooking['ref'],'cancel');adminUpdate($db,1,$cashBooking['ref'],'record_refund','bank');
 checkSmoke((int)query($db,"SELECT amount FROM cash_ledger WHERE source='booking_refund'")->fetchColumn()===2700000,'refund creates separate cash out');
 rejects(fn()=>adminUpdate($db,1,$cashBooking['ref'],'record_refund'),'duplicate refund blocked');
 $manual=['entry_date'=>$a,'direction'=>'out','category'=>'utilities','amount'=>100000,'method'=>'bank','description'=>'QA electricity','request_key'=>str_repeat('a',32)];
 $cashId=addCashEntry($db,1,$manual);rejects(fn()=>addCashEntry($db,1,$manual),'duplicate manual entry blocked');
 reverseCashEntry($db,1,['id'=>$cashId,'reason'=>'QA correction']);rejects(fn()=>reverseCashEntry($db,1,['id'=>$cashId,'reason'=>'duplicate']),'duplicate correction blocked');
 checkSmoke((int)query($db,"SELECT SUM(CASE WHEN direction='in' THEN CAST(amount AS SIGNED) ELSE -CAST(amount AS SIGNED) END) FROM cash_ledger")->fetchColumn()===2700000,'ledger net balance');
 checkSmoke(staffCan('manager','admin_cash_report')&&!staffCan('manager','admin_cash_add')&&staffCan('accounting','admin_cash_add')&&!staffCan('accounting','admin_cash_reverse')&&!staffCan('reception','admin_cash_report'),'finance role restrictions');
 checkSmoke(crmKey('QA@example.invalid','081234567890')===crmKey('qa@example.invalid','+62 812 3456 7890'),'normalized contact pair');
 checkSmoke(crmKey('other@example.invalid','081234567890')!==crmKey('qa@example.invalid','081234567890'),'different email not merged');
 $profiles=crmProfiles($db);$profile=array_values($profiles)[0];$ck=$profile['key'];
 checkSmoke($profile['stays']===1&&$profile['marketing_state']==='unknown','CRM history and default no consent');
 crmSaveVip($db,1,['key'=>$ck,'vip'=>true]);checkSmoke(crmGet($db,$ck)['vip'],'VIP saved');
 rejects(fn()=>crmDraft($db,1,['key'=>$ck,'message'=>'QA']),'unconsented marketing blocked');
 crmGuestOptOut($db,['ref'=>$booking['ref']],$booking['lookup_token']);checkSmoke(crmGet($db,$ck)['marketing_state']==='withdrawn','guest token opt out');
 checkSmoke(staffCan('manager','admin_crm_list')&&!staffCan('reception','admin_crm_list')&&!staffCan('housekeeping','admin_crm_list'),'CRM role restrictions');
 echo "STAGING MYSQL SMOKE PASS ($checks checks)".PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"STAGING MYSQL SMOKE FAILED: ".get_class($e)." ".$e->getMessage().PHP_EOL);exit(1);}
finally{foreach(['crm_preferences','cash_ledger','maintenance_blocks','housekeeping_status','room_assignments','physical_rooms','product_media','audit_log','vouchers','bookings','room_types'] as $table){try{$db->exec("DROP TEMPORARY TABLE IF EXISTS `$table`");}catch(Throwable $ignored){}}}
