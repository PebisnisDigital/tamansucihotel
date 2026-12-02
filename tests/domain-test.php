<?php
require __DIR__.'/../app/domain.php';
function eq($a,$b){if($a!==$b)throw new Exception(var_export([$a,$b],true));}
$r=['nightly'=>1500000,'weekly'=>7350000,'monthly'=>22500000,'quarterly'=>60750000,'annual'=>191625000,'longstay_approved'=>true];
eq(roomPrice($r,1),1500000);eq(roomPrice($r,7),7350000);eq(roomPrice($r,90),60750000);eq(roomPrice($r,30),22500000);eq(amount($r,7,2,10)['total'],13230000);
eq(stay('2027-01-01','2027-01-08','2026-12-02'),7);
foreach([['2027-02-30','2027-03-01'],['2027-01-01','2027-01-01'],['2026-01-01','2026-01-03']] as [$a,$b]){try{stay($a,$b,'2026-12-02');throw new Exception('Accepted invalid dates');}catch(InvalidArgumentException $e){}}
$rows=[['checkin'=>'2027-01-01','checkout'=>'2027-01-03','qty'=>4],['checkin'=>'2027-01-03','checkout'=>'2027-01-05','qty'=>6],['checkin'=>'2027-01-04','checkout'=>'2027-01-06','qty'=>3]];
eq(peakOccupancy($rows,'2027-01-01','2027-01-06'),9);eq(peakOccupancy($rows,'2027-01-01','2027-01-03'),4);eq(peakOccupancy($rows,'2027-01-03','2027-01-04'),6);eq(peakOccupancy($rows,'2027-01-06','2027-01-07'),0);
foreach([8,365,366] as $n){try{roomPrice($r,$n);throw new Exception('Accepted quote-only duration');}catch(DomainException $e){}} $draft=$r;$draft['longstay_approved']=false;eq(quoteOnly($draft,7),true);eq(roomPrice($draft,6),9000000);eq(quoteOnly($r,90),false);echo "19 domain checks passed\n";
