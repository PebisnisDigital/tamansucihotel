<?php
declare(strict_types=1);
function notificationDefaults(): array {
 return [
 'pending'=>'Halo {nama}, reservasi {kode} telah dibuat untuk {checkin} hingga {checkout}. Total {total}. Pembayaran belum tercatat. Silakan hubungi hotel untuk konfirmasi.',
 'confirmed'=>'Halo {nama}, reservasi {kode} untuk {checkin} hingga {checkout} sudah dikonfirmasi. Terima kasih.',
 'checkedin'=>'Selamat datang, {nama}. Semoga menikmati masa menginap di Hotel Taman Suci.',
 'checkedout'=>'Terima kasih, {nama}, telah menginap di Hotel Taman Suci. Sampai jumpa kembali.',
 'cancelled'=>'Halo {nama}, reservasi {kode} telah dibatalkan. Hubungi hotel jika memerlukan bantuan.',
 'expired'=>'Halo {nama}, masa penahanan kamar untuk reservasi {kode} telah berakhir. Silakan cek ketersediaan kembali.'
 ];
}
function notificationTemplates(PDO $db): array {
 $templates=notificationDefaults();
 foreach(query($db,'SELECT template_key,body FROM notification_templates')->fetchAll() as $r){
  if(array_key_exists($r['template_key'],$templates))$templates[$r['template_key']]=$r['body'];
 }
 return $templates;
}
function saveNotificationTemplate(PDO $db,int $admin,array $in): void {
 $key=$in['key']??null;$body=$in['body']??null;
 if(!is_string($key)||!array_key_exists($key,notificationDefaults())||!is_string($body)||trim($body)===''||strlen($body)>1200)throw new InvalidArgumentException('Template tidak valid (maksimal 1.200 byte).');
 preg_match_all('/\{([^{}]*)\}/',$body,$matches);
 if(array_diff($matches[1],['nama','kode','checkin','checkout','total','kamar','status','pembayaran']))throw new InvalidArgumentException('Placeholder tidak dikenal.');
 transaction($db,function()use($db,$admin,$key,$body){query($db,'INSERT INTO notification_templates(template_key,body,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE body=VALUES(body),updated_at=NOW()',[$key,trim($body)]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'notification_template:'.$key]);});
}
function invoiceRow(PDO $db,string $ref,?string $token=null): ?array {
 if(!preg_match('/^TSA-[A-F0-9]{16}$/D',$ref))return null;
 $sql="SELECT b.ref,b.room_id,r.name AS room_name,b.checkin,b.checkout,b.qty,b.guests,b.subtotal,b.discount,b.total,b.voucher,IF(b.status='pending' AND b.expires_at<=NOW(),'expired',b.status) AS status,b.payment,b.created_at".($token===null?',b.guest_name,b.email,b.phone':'')." FROM bookings b JOIN room_types r ON r.id=b.room_id WHERE b.ref=?";
 $args=[$ref];if($token!==null){if(!preg_match('/^[a-f0-9]{48}$/D',$token))return null;$sql.=' AND b.lookup_hash=?';$args[]=hash('sha256',$token);}
 return query($db,$sql,$args)->fetch()?:null;
}
