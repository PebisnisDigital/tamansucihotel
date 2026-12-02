<?php
declare(strict_types=1);
function staffRoles(): array {return ['manager','reception','housekeeping','technician','accounting'];}
function staffCan(string $role,string $action): bool {
 if(in_array($action,['session','logout','change_password'],true))return in_array($role,['owner',...staffRoles()],true);
 if($role==='owner')return true;
 $map=['manager'=>['admin_rooms','admin_bookings','admin_book','admin_update','admin_invoice','admin_notifications','admin_maintenance_list','admin_physical_board','admin_assignment_options','admin_assign_rooms','admin_housekeeping_save','admin_maintenance_create','admin_maintenance_release','admin_cash_report','admin_crm_list','admin_crm_detail','admin_crm_vip','admin_crm_consent','admin_crm_draft'],'reception'=>['admin_rooms','admin_bookings','admin_book','admin_update','admin_invoice','admin_notifications','admin_maintenance_list','admin_physical_board','admin_assignment_options','admin_assign_rooms'],'housekeeping'=>['admin_rooms','admin_maintenance_list','admin_physical_board','admin_housekeeping_save'],'technician'=>['admin_rooms','admin_maintenance_list','admin_physical_board','admin_maintenance_create','admin_maintenance_release'],'accounting'=>['admin_rooms','admin_bookings','admin_update','admin_invoice','admin_notifications','admin_cash_report','admin_cash_add']];
 return in_array($action,$map[$role]??[],true);
}
function staffCanEvent(string $role,string $event): bool {
 $map=['owner'=>['confirm_manual_payment','checkin','checkout','cancel','record_refund'],'manager'=>['confirm_manual_payment','checkin','checkout','cancel'],'reception'=>['checkin','checkout','cancel'],'accounting'=>['confirm_manual_payment','record_refund']];
 return in_array($event,$map[$role]??[],true);
}
function staffTabs(string $role): array {
 $map=['owner'=>['dashboard','reservasi','kalender','physical','housekeeping','kamar','offers','transaksi','tamu','invoice','voucher','notifications','payment','pengaturan','staff','activity','account','finance','crm'],'manager'=>['dashboard','reservasi','kalender','physical','housekeeping','transaksi','tamu','invoice','finance','crm'],'reception'=>['dashboard','reservasi','kalender','physical','invoice','tamu'],'housekeeping'=>['housekeeping'],'technician'=>['housekeeping'],'accounting'=>['transaksi','invoice','finance']];
 return $role==='owner'?$map['owner']:[...($map[$role]??[]),'account'];
}
function validStaffPassword(mixed $p): string {
 if(!is_string($p)||strlen($p)<16||strlen($p)>72||str_contains($p,"\0"))throw new InvalidArgumentException('Password harus 16–72 byte.');
 return $p;
}
function listStaff(PDO $db): array {
 return query($db,'SELECT id,email,display_name,role,active,must_change_password FROM admins ORDER BY id')->fetchAll();
}
function createStaff(PDO $db,int $admin,array $in): int {
 $name=managementText($in['name']??null,100);$email=strtolower(managementText($in['email']??null,254));$role=$in['role']??null;$password=validStaffPassword($in['password']??null);
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($role,staffRoles(),true))throw new InvalidArgumentException('Email atau jabatan tidak valid.');
 $hash=password_hash($password,PASSWORD_DEFAULT);
 return transaction($db,function()use($db,$admin,$name,$email,$role,$hash){
  try{query($db,'INSERT INTO admins(email,password_hash,display_name,role,must_change_password) VALUES(?,?,?,?,1)',[$email,$hash,$name,$role]);}catch(PDOException $e){if($e->getCode()==='23000')throw new DomainException('Email sudah terdaftar.');throw $e;}
  $id=(int)$db->lastInsertId();query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'staff_create:'.$id]);return $id;
 });
}
function editStaff(PDO $db,int $admin,array $in): void {
 $id=managementInt($in['id']??null,1,PHP_INT_MAX);$name=managementText($in['name']??null,100);$role=$in['role']??null;$active=$in['active']??null;
 if(!in_array($role,staffRoles(),true)||!is_bool($active))throw new InvalidArgumentException('Jabatan atau status tidak valid.');
 transaction($db,function()use($db,$admin,$id,$name,$role,$active){
  $r=query($db,'SELECT role FROM admins WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r||$r['role']==='owner'||$id===$admin)throw new DomainException('Akun owner tidak dapat diubah melalui menu karyawan.');
  query($db,'UPDATE admins SET display_name=?,role=?,active=?,auth_version=auth_version+1 WHERE id=?',[$name,$role,(int)$active,$id]);
  query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'staff_update:'.$id]);
 });
}
function resetStaffPassword(PDO $db,int $admin,array $in): void {
 $id=managementInt($in['id']??null,1,PHP_INT_MAX);$hash=password_hash(validStaffPassword($in['password']??null),PASSWORD_DEFAULT);
 transaction($db,function()use($db,$admin,$id,$hash){
  $r=query($db,'SELECT role FROM admins WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r||$r['role']==='owner'||$id===$admin)throw new DomainException('Reset akun owner tidak diizinkan di sini.');
  query($db,'UPDATE admins SET password_hash=?,must_change_password=1,auth_version=auth_version+1 WHERE id=?',[$hash,$id]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'staff_password_reset:'.$id]);
 });
}
function changeStaffPassword(PDO $db,int $id,array $in): void {
 $old=$in['current_password']??null;$next=validStaffPassword($in['new_password']??null);
 if(!is_string($old)||strlen($old)>1024||$old===$next)throw new InvalidArgumentException('Password baru harus berbeda.');
 transaction($db,function()use($db,$id,$old,$next){
  $r=query($db,'SELECT password_hash,active FROM admins WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r||!$r['active']||!password_verify($old,$r['password_hash']))throw new InvalidArgumentException('Password saat ini salah.');
  query($db,'UPDATE admins SET password_hash=?,must_change_password=0,auth_version=auth_version+1 WHERE id=?',[password_hash($next,PASSWORD_DEFAULT),$id]);query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$id,'password_changed']);
 });
}
function activityList(PDO $db): array {
 return query($db,'SELECT l.id,l.event,l.created_at,a.email,a.display_name,a.role,b.ref FROM audit_log l JOIN admins a ON a.id=l.admin_id LEFT JOIN bookings b ON b.id=l.booking_id ORDER BY l.id DESC LIMIT 200')->fetchAll();
}
