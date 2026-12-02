<?php
declare(strict_types=1);
// Draft configuration only: no network request, credentials or payment activation.
function paymentSettings(PDO $db): array {
 $r=query($db,'SELECT provider,merchant_reference,requested_channels,updated_at FROM payment_settings WHERE id=1')->fetch();
 if(!$r)throw new RuntimeException('Payment settings not initialized');
 return ['provider'=>'indopay','mode'=>'sandbox','state'=>'not_connected','enabled'=>false,'merchant_reference'=>$r['merchant_reference'],'requested_channels'=>array_values(array_filter(explode(',',$r['requested_channels']))),'updated_at'=>$r['updated_at']];
}
function savePaymentSettings(PDO $db,int $admin,array $in): void {
 $ref=$in['merchant_reference']??'';$channels=$in['requested_channels']??null;
 if(!is_string($ref)||strlen($ref)>120||!preg_match('/^[A-Za-z0-9_. -]*$/D',$ref)||!is_array($channels)||!array_is_list($channels))throw new InvalidArgumentException('Referensi merchant atau metode tidak valid.');
 $allowed=['qris','va','card','ewallet'];
 foreach($channels as $c){if(!is_string($c)||!in_array($c,$allowed,true))throw new InvalidArgumentException('Metode pembayaran tidak valid.');}
 if(count($channels)>4||count(array_unique($channels))!==count($channels))throw new InvalidArgumentException('Metode pembayaran duplikat.');
 if(array_diff(array_keys($in),['merchant_reference','requested_channels']))throw new InvalidArgumentException('Pengaturan belum didukung.');
 transaction($db,function()use($db,$admin,$ref,$channels){query($db,'UPDATE payment_settings SET merchant_reference=?,requested_channels=?,updated_by=?,updated_at=NOW() WHERE id=1',[trim($ref),implode(',',$channels),$admin]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'payment_settings_draft_update']);});
}
