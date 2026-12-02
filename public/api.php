<?php
declare(strict_types=1);
require_once __DIR__.'/../app/database.php';
require_once __DIR__.'/../app/payment-settings.php';
require_once __DIR__.'/../app/invoice.php';
require_once __DIR__.'/../app/management.php';
require_once __DIR__.'/../app/room-operations.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
session_set_cookie_params(['httponly'=>true,'secure'=>PHP_SAPI!=='cli-server','samesite'=>'Strict','path'=>'/']);session_start();
function out(array $data,int $status=200): never {http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
function requireAdmin(): int {if(empty($_SESSION['admin_id'])||time()-($_SESSION['last_seen']??0)>1800)out(['error'=>'Login diperlukan.'],401);$a=query(db(),'SELECT role FROM admins WHERE id=? AND active=1',[(int)$_SESSION['admin_id']])->fetch();if(!$a)out(['error'=>'Akses ditolak.'],403);$_SESSION['role']=$a['role'];$_SESSION['last_seen']=time();return (int)$_SESSION['admin_id'];}
function owner(): int {$id=requireAdmin();if($_SESSION['role']!=='owner')out(['error'=>'Khusus owner.'],403);return $id;}
function csrf(): void {if(!hash_equals($_SESSION['csrf']??'!',$_SERVER['HTTP_X_CSRF_TOKEN']??''))out(['error'=>'CSRF tidak valid.'],403);}
try {
 $action=$_GET['action']??'rooms';$method=$_SERVER['REQUEST_METHOD'];
 $postActions=['book','quote','login','logout','admin_update','admin_room_save','admin_voucher_save','admin_book','admin_offer_save','admin_payment_save','admin_notification_save','admin_hotel_save','admin_room_create','admin_offer_create','admin_photo_save','admin_physical_create','admin_assign_rooms','admin_housekeeping_save','admin_maintenance_create','admin_maintenance_release'];if(in_array($action,$postActions,true)&&$method!=='POST')out(['error'=>'POST diperlukan.'],405);
 if(!in_array($action,$postActions,true)&&$method!=='GET')out(['error'=>'GET diperlukan.'],405);
 $in=[];if($method==='POST'){if(!str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json'))out(['error'=>'JSON diperlukan.'],415);$raw=file_get_contents('php://input',false,null,0,32769);if(strlen($raw)>32768)out(['error'=>'Request terlalu besar.'],413);$in=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($in))out(['error'=>'JSON tidak valid.'],400);}
 $db=db();
 switch($action){
 case 'admin_maintenance_list':requireAdmin();out(['blocks'=>maintenanceList($db)]);
 case 'admin_housekeeping_save':$id=requireAdmin();csrf();saveHousekeeping($db,$id,$in);out(['ok'=>true]);
 case 'admin_maintenance_create':$id=owner();csrf();out(['id'=>createMaintenance($db,$id,$in)],201);
 case 'admin_maintenance_release':$id=owner();csrf();releaseMaintenance($db,$id,$in);out(['ok'=>true]);
 case 'admin_photo_save':$id=owner();csrf();saveProductPhoto($db,$id,$in);out(['ok'=>true]);
 case 'admin_physical_create':$id=owner();csrf();out(['id'=>createPhysicalRoom($db,$id,$in)],201);
 case 'admin_physical_board':requireAdmin();out(physicalRoomBoard($db,(string)($_GET['date']??'')));
 case 'admin_assignment_options':requireAdmin();out(assignmentOptions($db,(string)($_GET['ref']??'')));
 case 'admin_assign_rooms':$id=requireAdmin();csrf();assignPhysicalRooms($db,$id,$in);out(['ok'=>true]);
 case 'hotel_settings':out(['settings'=>hotelSettings($db)]);
 case 'admin_hotel_save':$id=owner();csrf();saveHotelSettings($db,$id,$in);out(['ok'=>true,'settings'=>hotelSettings($db)]);
 case 'admin_room_create':$id=owner();csrf();out(['id'=>createRoomType($db,$id,$in)],201);
 case 'admin_offer_create':$id=owner();csrf();out(['id'=>createHotelOffer($db,$id,$in)],201);
 case 'rooms':out(['rooms'=>query($db,'SELECT r.*,COALESCE(m.photo_url,\'\') AS photo_url FROM room_types r LEFT JOIN product_media m ON m.kind=\'room\' AND m.product_id=r.id WHERE r.active=1')->fetchAll()]);
 case 'availability':$a=(string)($_GET['checkin']??'');$b=(string)($_GET['checkout']??'');$n=stay($a,$b);$rooms=query($db,'SELECT r.*,COALESCE(m.photo_url,\'\') AS photo_url FROM room_types r LEFT JOIN product_media m ON m.kind=\'room\' AND m.product_id=r.id WHERE r.active=1')->fetchAll();foreach($rooms as &$r){$r['available']=max(0,(int)$r['stock']-occupied($db,$r['id'],$a,$b));$r['quote_only']=quoteOnly($r,$n);$r['price']=$r['quote_only']?null:roomPrice($r,$n);}unset($r);out(['nights'=>$n,'rooms'=>$rooms]);
 case 'offers':out(['offers'=>query($db,'SELECT o.*,COALESCE(m.photo_url,\'\') AS photo_url FROM offers o LEFT JOIN product_media m ON m.kind=\'offer\' AND m.product_id=o.id WHERE o.visible=1 ORDER BY o.kind,o.id')->fetchAll()]);
 case 'admin_invoice':requireAdmin();$r=invoiceRow($db,(string)($_GET['ref']??''));if(!$r)out(['error'=>'Reservasi tidak ditemukan.'],404);out(['invoice'=>$r]);
 case 'guest_invoice':$r=invoiceRow($db,(string)($_GET['ref']??''),(string)($_SERVER['HTTP_X_BOOKING_TOKEN']??''));if(!$r)out(['error'=>'Reservasi tidak ditemukan.'],404);out(['invoice'=>$r]);
 case 'admin_notifications':requireAdmin();out(['templates'=>notificationTemplates($db)]);
 case 'admin_notification_save':$id=owner();csrf();saveNotificationTemplate($db,$id,$in);out(['ok'=>true,'templates'=>notificationTemplates($db)]);
 case 'admin_payment_settings':owner();out(['settings'=>paymentSettings($db)]);
 case 'admin_payment_save':$id=owner();csrf();savePaymentSettings($db,$id,$in);out(['ok'=>true,'settings'=>paymentSettings($db)]);
 case 'admin_offers':owner();out(['offers'=>query($db,'SELECT o.*,COALESCE(m.photo_url,\'\') AS photo_url FROM offers o LEFT JOIN product_media m ON m.kind=\'offer\' AND m.product_id=o.id ORDER BY o.kind,o.id')->fetchAll()]);
 case 'admin_offer_save':$id=owner();csrf();saveOffer($db,$id,$in);out(['ok'=>true]);
 case 'quote':out(getQuote($db,$in));
 case 'book':out(createBooking($db,$in),201);
 case 'lookup':$ref=(string)($_GET['ref']??'');$token=(string)($_SERVER['HTTP_X_BOOKING_TOKEN']??'');$r=query($db,"SELECT ref,room_id,checkin,checkout,qty,total,IF(status='pending' AND expires_at<=NOW(),'expired',status) AS status,payment FROM bookings WHERE ref=? AND lookup_hash=?",[$ref,hash('sha256',$token)])->fetch();if(!$r)out(['error'=>'Reservasi tidak ditemukan.'],404);out($r);
 case 'login':if(($_SESSION['last_attempt']??0)>time()-3)out(['error'=>'Coba lagi sebentar.'],429);$_SESSION['last_attempt']=time();$a=query($db,'SELECT * FROM admins WHERE email=? AND active=1',[(string)($in['email']??'')])->fetch();if(!$a||!password_verify((string)($in['password']??''),$a['password_hash']))out(['error'=>'Login gagal.'],401);session_regenerate_id(true);$_SESSION['admin_id']=$a['id'];$_SESSION['role']=$a['role'];$_SESSION['last_seen']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));out(['csrf'=>$_SESSION['csrf'],'role'=>$a['role']]);
 case 'session':requireAdmin();out(['csrf'=>$_SESSION['csrf'],'role'=>$_SESSION['role']]);
 case 'logout':requireAdmin();csrf();$_SESSION=[];session_destroy();out(['ok'=>true]);
 case 'admin_book':$id=requireAdmin();csrf();out(createBooking($db,$in,$id),201);
 case 'admin_rooms':requireAdmin();out(['rooms'=>query($db,'SELECT r.*,COALESCE(m.photo_url,\'\') AS photo_url FROM room_types r LEFT JOIN product_media m ON m.kind=\'room\' AND m.product_id=r.id')->fetchAll()]);
 case 'admin_room_save':$id=owner();csrf();saveRoomDb($db,$id,$in);out(['ok'=>true]);
 case 'admin_vouchers':owner();out(['vouchers'=>query($db,'SELECT * FROM vouchers ORDER BY code')->fetchAll()]);
 case 'admin_voucher_save':$id=owner();csrf();saveVoucherDb($db,$id,$in);out(['ok'=>true]);
 case 'admin_bookings':$admin=requireAdmin();if(!query($db,'SELECT id FROM admins WHERE id=? AND active=1',[$admin])->fetch())out(['error'=>'Akses ditolak.'],403);out(['bookings'=>query($db,"SELECT ref,room_id,checkin,checkout,qty,guests,guest_name,email,phone,total,subtotal,discount,voucher,IF(status='pending' AND expires_at<=NOW(),'expired',status) AS status,payment,created_at FROM bookings ORDER BY id ASC")->fetchAll()]);
 case 'admin_update':$admin=requireAdmin();csrf();$r=query($db,'SELECT role FROM admins WHERE id=? AND active=1',[$admin])->fetch();if(!$r)out(['error'=>'Akses ditolak.'],403);$act=(string)($in['event']??'');if($act==='record_refund'&&$r['role']!=='owner')out(['error'=>'Khusus owner.'],403);adminUpdate($db,$admin,(string)($in['ref']??''),$act);out(['ok'=>true]);
 default:out(['error'=>'Endpoint tidak ditemukan.'],404);
 }
}catch(JsonException|InvalidArgumentException $e){out(['error'=>$e->getMessage()],400);}catch(DomainException $e){out(['error'=>$e->getMessage()],409);}catch(Throwable $e){error_log('Hotel API: '.get_class($e));out(['error'=>'Layanan belum tersedia.'],503);}
