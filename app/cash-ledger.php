<?php
declare(strict_types=1);
function cashCategories(): array {return ['in'=>['service'=>'Layanan hotel','food'=>'Makanan & minuman','laundry'=>'Laundry','spa'=>'Spa','transport'=>'Transportasi','other_income'=>'Pemasukan lain','capital'=>'Setoran dana non-operasional'],'out'=>['salary'=>'Gaji & upah','utilities'=>'Listrik, air & internet','supplies'=>'Perlengkapan','food_cost'=>'Bahan makanan','maintenance'=>'Perawatan','marketing'=>'Pemasaran','rent'=>'Sewa','tax'=>'Pajak & biaya','other_expense'=>'Pengeluaran lain','capital_withdrawal'=>'Penarikan dana non-operasional']];}
function cashDate(mixed $v): string {
 if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))throw new InvalidArgumentException('Tanggal tidak valid.');
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v||$v<'2000-01-01')throw new InvalidArgumentException('Tanggal tidak valid.');return $v;
}
function cashMethod(mixed $v): string {if(!in_array($v,['cash','bank','qris','other','unspecified'],true))throw new InvalidArgumentException('Metode pembayaran tidak valid.');return $v;}
function recordBookingCash(PDO $db,int $admin,array $booking,string $event,string $method='unspecified'): void {
 if(!in_array($event,['confirm_manual_payment','record_refund'],true))return;
 $receipt=$event==='confirm_manual_payment';$method=cashMethod($method);
 if(!$receipt&&!query($db,"SELECT id FROM cash_ledger WHERE booking_id=? AND source='booking_payment'",[$booking['id']])->fetchColumn())throw new DomainException('Pembayaran lama belum tercatat pada buku kas. Rekonsiliasi diperlukan.');
 query($db,'INSERT INTO cash_ledger(entry_date,direction,category,amount,method,description,booking_id,source,admin_id) VALUES(CURDATE(),?,?,?,?,?,?,?,?)',[$receipt?'in':'out',$receipt?'room_payment':'room_refund',(int)$booking['total'],$method,($receipt?'Pembayaran reservasi ':'Refund reservasi ').$booking['ref'],$booking['id'],$receipt?'booking_payment':'booking_refund',$admin]);
}
function addCashEntry(PDO $db,int $admin,array $in): int {
 $date=cashDate($in['entry_date']??null);if($date>dateHotelToday())throw new InvalidArgumentException('Tanggal transaksi tidak boleh di masa depan.');
 $direction=$in['direction']??null;$cat=$in['category']??null;$cats=cashCategories();
 if(!is_string($direction)||!isset($cats[$direction])||!is_string($cat)||!isset($cats[$direction][$cat]))throw new InvalidArgumentException('Kategori tidak valid.');
 $amount=managementInt($in['amount']??null,1,1000000000000);$method=cashMethod($in['method']??null);if($method==='unspecified')throw new InvalidArgumentException('Pilih metode pembayaran.');
 $desc=managementText($in['description']??null,255);$key=$in['request_key']??null;if(!is_string($key)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Kode permintaan tidak valid.');
 return transaction($db,function()use($db,$admin,$date,$direction,$cat,$amount,$method,$desc,$key){
  try{query($db,"INSERT INTO cash_ledger(entry_date,direction,category,amount,method,description,source,request_key,admin_id) VALUES(?,?,?,?,?,?,'manual',?,?)",[$date,$direction,$cat,$amount,$method,$desc,$key,$admin]);}
  catch(PDOException $e){if($e->getCode()==='23000')throw new DomainException('Permintaan sudah tercatat. Muat ulang buku kas.');throw $e;}
  $id=(int)$db->lastInsertId();query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'cash_entry:'.$id]);return $id;
 });
}
function reverseCashEntry(PDO $db,int $admin,array $in): int {
 $id=managementInt($in['id']??null,1,PHP_INT_MAX);$reason=managementText($in['reason']??null,180);
 return transaction($db,function()use($db,$admin,$id,$reason){
  $r=query($db,'SELECT * FROM cash_ledger WHERE id=? FOR UPDATE',[$id])->fetch();
  if(!$r||$r['source']!=='manual')throw new DomainException('Hanya pencatatan manual dapat dikoreksi.');
  if(query($db,'SELECT id FROM cash_ledger WHERE reversal_of=?',[$id])->fetch())throw new DomainException('Transaksi sudah dikoreksi.');
  query($db,"INSERT INTO cash_ledger(entry_date,direction,category,amount,method,description,source,reversal_of,admin_id) VALUES(CURDATE(),?,?,?,?,?,'reversal',?,?)",[$r['direction']==='in'?'out':'in',$r['category'],$r['amount'],$r['method'],'Koreksi #'.$id.': '.$reason,$id,$admin]);
  $new=(int)$db->lastInsertId();query($db,'INSERT INTO audit_log(admin_id,event) VALUES(?,?)',[$admin,'cash_reversal:'.$id]);return $new;
 });
}
function cashReport(PDO $db,string $from,string $to): array {
 $from=cashDate($from);$to=cashDate($to);
 if($from>$to||(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>365)throw new InvalidArgumentException('Pilih rentang maksimal 366 hari.');
 $summary=query($db,"SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE 0 END),0) AS cash_in,COALESCE(SUM(CASE WHEN direction='out' THEN amount ELSE 0 END),0) AS cash_out,COUNT(*) AS count FROM cash_ledger WHERE entry_date BETWEEN ? AND ?",[$from,$to])->fetch();
 $before=query($db,"SELECT COALESCE(SUM(CASE WHEN direction='in' THEN CAST(amount AS SIGNED) ELSE -CAST(amount AS SIGNED) END),0) FROM cash_ledger WHERE entry_date<?",[$from])->fetchColumn();
 $byCategory=query($db,"SELECT category,COALESCE(SUM(CASE WHEN direction='in' THEN CAST(amount AS SIGNED) ELSE -CAST(amount AS SIGNED) END),0) AS net FROM cash_ledger WHERE entry_date BETWEEN ? AND ? GROUP BY category ORDER BY category",[$from,$to])->fetchAll();
 $rows=query($db,'SELECT c.id,c.entry_date,c.direction,c.category,c.amount,c.method,c.description,c.source,c.reversal_of,c.created_at,b.ref,a.display_name,a.email FROM cash_ledger c LEFT JOIN bookings b ON b.id=c.booking_id JOIN admins a ON a.id=c.admin_id WHERE c.entry_date BETWEEN ? AND ? ORDER BY c.entry_date DESC,c.id DESC LIMIT 500',[$from,$to])->fetchAll();
 $summary['opening_net']=(int)$before;$summary['net']=(int)$summary['cash_in']-(int)$summary['cash_out'];$summary['closing_net']=$summary['opening_net']+$summary['net'];
 return ['summary'=>$summary,'categories'=>$byCategory,'entries'=>$rows,'category_options'=>cashCategories(),'truncated'=>(int)$summary['count']>count($rows),'from'=>$from,'to'=>$to];
}
