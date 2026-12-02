<?php
declare(strict_types=1);
function stay(string $a,string $b, ?string $today=null): int {
 $tz=new DateTimeZone('Asia/Makassar'); $today ??= (new DateTimeImmutable('today',$tz))->format('Y-m-d');
 foreach([$a,$b] as $d){$v=DateTimeImmutable::createFromFormat('!Y-m-d',$d,$tz); if(!$v || $v->format('Y-m-d')!==$d) throw new InvalidArgumentException('Tanggal tidak valid.');}
 $n=(int)(new DateTimeImmutable($a,$tz))->diff(new DateTimeImmutable($b,$tz))->format('%r%a');
 if($a<$today || $n<1 || $n>730) throw new InvalidArgumentException('Pilih tanggal menginap 1–730 malam, tidak di masa lalu.'); return $n;
}
function quoteOnly(array $r,int $n): bool { return $n>=7 && (!in_array($n,[7,30,90],true) || !(bool)($r['longstay_approved']??false)); }
function roomPrice(array $r,int $n): int {
 if($n<1 || $n>730) throw new InvalidArgumentException('Durasi tidak valid.');
 if(quoteOnly($r,$n))throw new DomainException('Long stay requires a quotation or hotel approval.');
 return match($n){7=>(int)$r['weekly'],30=>(int)$r['monthly'],90=>(int)$r['quarterly'],default=>$n*(int)$r['nightly']};
}
function peakOccupancy(array $rows,string $a,string $b): int {
 $events=[]; foreach($rows as $r){$start=max($a,$r['checkin']);$end=min($b,$r['checkout']);if($start >= $end)continue;$events[$start]=($events[$start]??0)+(int)$r['qty'];$events[$end]=($events[$end]??0)-(int)$r['qty'];}
 ksort($events);$current=0;$peak=0;foreach($events as $delta){$current+=$delta;$peak=max($peak,$current);}return $peak;
}
function amount(array $r,int $n,int $qty,int $percent): array {
 if($qty<1||$qty>100||$percent<0||$percent>100)throw new InvalidArgumentException('Jumlah atau diskon tidak valid.');$sub=roomPrice($r,$n)*$qty;$discount=intdiv($sub*$percent,100);return ['subtotal'=>$sub,'discount'=>$discount,'total'=>$sub-$discount];
}
