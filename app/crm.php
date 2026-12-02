<?php
declare(strict_types=1);
function crmPhone(string $phone): string {
 $n=preg_replace('/[\s().-]/','',trim($phone));
 if(str_starts_with($n,'08'))$n='62'.substr($n,1);
 elseif(str_starts_with($n,'+'))$n=substr($n,1);
 elseif(str_starts_with($n,'00'))$n=substr($n,2);
 return preg_match('/^[1-9][0-9]{7,14}$/D',$n)?$n:'';
}
function crmKey(string $email,string $phone): string {
 $n=crmPhone($phone);
 return hash('sha256',strtolower(trim($email)).'|'.($n!==''?$n:'raw:'.trim($phone)));
}
function crmProfiles(PDO $db): array {
 // Exact matching of both email and telephone; do not guess identities from names.
 $rows=query($db,"SELECT ref,guest_name,email,phone,room_id,checkin,checkout,qty,total,status,payment,created_at FROM bookings ORDER BY id DESC")->fetchAll();
 $prefs=[];foreach(query($db,'SELECT * FROM crm_preferences')->fetchAll() as $p)$prefs[$p['profile_key']]=$p;
 $profiles=[];
 foreach($rows as $r){
  $k=crmKey($r['email'],$r['phone']);$p=$prefs[$k]??[];
  if(!isset($profiles[$k]))$profiles[$k]=['key'=>$k,'name'=>$r['guest_name'],'email'=>$r['email'],'phone'=>$r['phone'],'whatsapp'=>crmPhone($r['phone']),'reservations'=>0,'stays'=>0,'nights'=>0,'paid_total'=>0,'last_checkout'=>null,'vip'=>(bool)($p['vip']??false),'marketing_state'=>$p['marketing_state']??'unknown','consent_at'=>$p['consent_at']??null,'consent_evidence'=>$p['consent_evidence']??'','history'=>[]];
  $x=&$profiles[$k];$x['reservations']++;
  if($r['payment']==='paid')$x['paid_total']+=(int)$r['total'];
  if($r['status']==='checkedout'){
   $x['stays']++;$x['nights']+=(new DateTimeImmutable($r['checkin']))->diff(new DateTimeImmutable($r['checkout']))->days;
   if(!$x['last_checkout']||$r['checkout']>$x['last_checkout'])$x['last_checkout']=$r['checkout'];
  }
  $x['history'][]=$r;unset($x);
 }
 foreach($profiles as &$x)$x['segment']=$x['vip']?'vip':($x['stays']>=2?'repeat':($x['stays']===1?'first':'prospect'));unset($x);
 return $profiles;
}
function crmGet(PDO $db,string $key): array {
 if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new InvalidArgumentException('Profil tidak valid.');
 $p=crmProfiles($db)[$key]??null;if(!$p)throw new InvalidArgumentException('Profil tidak ditemukan.');return $p;
}
function crmList(PDO $db): array {
 $profiles=array_values(crmProfiles($db));foreach($profiles as &$p)unset($p['history'],$p['consent_evidence']);unset($p);return $profiles;
}
function crmSaveVip(PDO $db,int $admin,array $in): void {
 $key=managementText($in['key']??null,64);$vip=$in['vip']??null;if(!is_bool($vip))throw new InvalidArgumentException('Status VIP tidak valid.');crmGet($db,$key);
 transaction($db,function()use($db,$key,$vip,$admin){
  query($db,'INSERT INTO crm_preferences(profile_key,vip) VALUES(?,?) ON DUPLICATE KEY UPDATE vip=VALUES(vip)',[$key,(int)$vip]);
  query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'crm_vip:'.substr($key,0,16)]);
 });
}
function crmConsent(PDO $db,int $admin,array $in): void {
 $key=managementText($in['key']??null,64);$state=$in['state']??null;
 if(!in_array($state,['granted','withdrawn'],true))throw new InvalidArgumentException('Status persetujuan tidak valid.');
 $evidence=managementText($in['evidence']??null,255);
 $p=crmGet($db,$key);if($state==='granted'&&($p['whatsapp']===''||($in['verified']??false)!==true))throw new InvalidArgumentException('Verifikasi nomor dan persetujuan WhatsApp terlebih dahulu.');
 transaction($db,function()use($db,$key,$state,$evidence,$admin){
  query($db,'INSERT INTO crm_preferences(profile_key,marketing_state,consent_evidence,consent_at,consent_admin_id) VALUES(?,?,?,NOW(),?) ON DUPLICATE KEY UPDATE marketing_state=VALUES(marketing_state),consent_evidence=VALUES(consent_evidence),consent_at=NOW(),consent_admin_id=VALUES(consent_admin_id)',[$key,$state,$evidence,$admin]);
  query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'crm_consent_'.$state.':'.substr($key,0,16)]);
 });
}
function crmGuestOptOut(PDO $db,array $in,string $token): void {
 $ref=managementText($in['ref']??null,32);
 if(!preg_match('/^[a-f0-9]{48}$/D',$token))throw new InvalidArgumentException('Kode atau token tidak valid.');
 $r=query($db,'SELECT email,phone FROM bookings WHERE ref=? AND lookup_hash=?',[$ref,hash('sha256',$token)])->fetch();
 if(!$r)throw new InvalidArgumentException('Kode atau token tidak valid.');
 $key=crmKey($r['email'],$r['phone']);
 query($db,"INSERT INTO crm_preferences(profile_key,marketing_state,consent_evidence,consent_at) VALUES(?,'withdrawn','Permintaan tamu melalui token reservasi',NOW()) ON DUPLICATE KEY UPDATE marketing_state='withdrawn',consent_evidence=VALUES(consent_evidence),consent_at=NOW(),consent_admin_id=NULL",[$key]);
}
function crmDraft(PDO $db,int $admin,array $in): array {
 $key=managementText($in['key']??null,64);$message=managementText($in['message']??null,1200);
 $p=crmGet($db,$key);if($p['marketing_state']!=='granted'||$p['whatsapp']==='')throw new DomainException('Persetujuan promosi WhatsApp tidak aktif.');
 // Recheck consent on every request. No automatic send; audit records draft preparation only.
 query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'crm_wa_draft:'.substr($key,0,16)]);
 return ['phone'=>$p['whatsapp'],'message'=>'[SIMULASI] '.$message."\n\nJika tidak ingin menerima promosi lagi, balas STOP."];
}
