<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/database.php';
$email=getenv('BOOTSTRAP_ADMIN_EMAIL');$pass=getenv('BOOTSTRAP_ADMIN_PASSWORD');
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!is_string($pass)||strlen($pass)<16){fwrite(STDERR,"Invalid bootstrap credentials\n");exit(1);}
for($attempt=0;$attempt<20;$attempt++){
 try{$db=db();break;}catch(Throwable $e){if($attempt===19){fwrite(STDERR,"Database connection unavailable\n");exit(1);}sleep(3);}
}
try{
 if((int)query($db,"SELECT GET_LOCK('hotel_schema_init_v41',30)")->fetchColumn()!==1)throw new RuntimeException('Lock unavailable');
 try{
  $db->exec('CREATE TABLE IF NOT EXISTS schema_versions (version VARCHAR(32) PRIMARY KEY, applied_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
  if(!query($db,'SELECT 1 FROM schema_versions WHERE version=?',['v4.1'])->fetchColumn()){
   $sql=file_get_contents(__DIR__.'/../schema.sql');
   // The bundled schema uses semicolon-newline only as statement separators.
   foreach(preg_split('/;\s*(?:\r?\n|$)/',$sql) as $statement){if(trim($statement)!=='')$db->exec($statement);}
   query($db,'INSERT INTO schema_versions(version) VALUES(?)',['v4.1']);
  }
  // Non-destructive additive migration; never overwrite existing settings.
  $db->exec("CREATE TABLE IF NOT EXISTS payment_settings (\n id TINYINT UNSIGNED PRIMARY KEY, provider VARCHAR(32) NOT NULL DEFAULT 'indopay',\n merchant_reference VARCHAR(120) NOT NULL DEFAULT '', requested_channels VARCHAR(120) NOT NULL DEFAULT '',\n updated_by BIGINT UNSIGNED NULL, updated_at DATETIME NULL\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->exec('INSERT IGNORE INTO payment_settings(id) VALUES(1)');
  $db->exec("CREATE TABLE IF NOT EXISTS notification_templates (\n template_key VARCHAR(32) PRIMARY KEY, body VARCHAR(1200) NOT NULL, updated_at DATETIME NULL\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->exec("CREATE TABLE IF NOT EXISTS hotel_settings (\n id TINYINT UNSIGNED PRIMARY KEY, hotel_name VARCHAR(100) NOT NULL DEFAULT 'Hotel Taman Suci',\n location_label VARCHAR(100) NOT NULL DEFAULT 'Denpasar, Bali', address VARCHAR(255) NOT NULL DEFAULT 'Jl. Imam Bonjol No. 45, Denpasar, Bali, Indonesia',\n phone VARCHAR(40) NOT NULL DEFAULT '0889-8607-3155', email VARCHAR(254) NOT NULL DEFAULT 'adm.tamansuci@gmail.com',\n accent CHAR(7) NOT NULL DEFAULT '#e9b968', logo_url VARCHAR(500) NOT NULL DEFAULT '', updated_at DATETIME NULL\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->exec('INSERT IGNORE INTO hotel_settings(id) VALUES(1)');
  $db->exec("CREATE TABLE IF NOT EXISTS product_media (\n kind ENUM('room','offer') NOT NULL, product_id VARCHAR(32) NOT NULL, photo_url VARCHAR(1000) NOT NULL, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY(kind,product_id)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->exec("CREATE TABLE IF NOT EXISTS physical_rooms (\n id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_type_id VARCHAR(24) NOT NULL, room_number VARCHAR(30) NOT NULL UNIQUE, floor_label VARCHAR(30) NOT NULL DEFAULT '', created_at DATETIME DEFAULT CURRENT_TIMESTAMP,\n FOREIGN KEY(room_type_id) REFERENCES room_types(id), INDEX(room_type_id)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->exec("CREATE TABLE IF NOT EXISTS room_assignments (\n booking_id BIGINT UNSIGNED NOT NULL, physical_room_id BIGINT UNSIGNED NOT NULL, assigned_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(booking_id,physical_room_id), INDEX(physical_room_id),\n FOREIGN KEY(booking_id) REFERENCES bookings(id), FOREIGN KEY(physical_room_id) REFERENCES physical_rooms(id)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->exec("CREATE TABLE IF NOT EXISTS housekeeping_status (\n physical_room_id BIGINT UNSIGNED PRIMARY KEY, status ENUM('inspection','ready','dirty','cleaning') NOT NULL DEFAULT 'inspection', updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n FOREIGN KEY(physical_room_id) REFERENCES physical_rooms(id)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->exec("CREATE TABLE IF NOT EXISTS maintenance_blocks (\n id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, physical_room_id BIGINT UNSIGNED NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, reason VARCHAR(255) NOT NULL,\n kind ENUM('repair','renovation','out_of_order') NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, released_at DATETIME NULL,\n FOREIGN KEY(physical_room_id) REFERENCES physical_rooms(id), INDEX(physical_room_id,active,start_date,end_date)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  if(!query($db,'SELECT 1 FROM schema_versions WHERE version=?',['v7.3'])->fetchColumn()){
   $db->exec("ALTER TABLE admins MODIFY role ENUM('owner','reception','manager','housekeeping','technician','accounting') NOT NULL DEFAULT 'owner'");
   foreach(['display_name'=>"VARCHAR(100) NOT NULL DEFAULT ''",'auth_version'=>'INT UNSIGNED NOT NULL DEFAULT 1','must_change_password'=>'BOOLEAN NOT NULL DEFAULT FALSE'] as $col=>$definition){
    if(!query($db,"SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='admins' AND COLUMN_NAME=?",[$col])->fetchColumn())$db->exec("ALTER TABLE admins ADD COLUMN ".$col." ".$definition);
   }
   query($db,'INSERT INTO schema_versions(version) VALUES(?)',['v7.3']);
  }
  $db->exec("CREATE TABLE IF NOT EXISTS cash_ledger (\n id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, entry_date DATE NOT NULL, direction ENUM('in','out') NOT NULL,\n category VARCHAR(32) NOT NULL, amount BIGINT UNSIGNED NOT NULL, method ENUM('cash','bank','qris','other','unspecified') NOT NULL DEFAULT 'unspecified',\n description VARCHAR(255) NOT NULL, booking_id BIGINT UNSIGNED NULL, source ENUM('manual','booking_payment','booking_refund','reversal') NOT NULL,\n request_key CHAR(32) NULL UNIQUE, reversal_of BIGINT UNSIGNED NULL UNIQUE, admin_id BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,\n UNIQUE KEY booking_event(booking_id,source), INDEX(entry_date,id),\n FOREIGN KEY(booking_id) REFERENCES bookings(id), FOREIGN KEY(admin_id) REFERENCES admins(id), FOREIGN KEY(reversal_of) REFERENCES cash_ledger(id)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->exec("CREATE TABLE IF NOT EXISTS crm_preferences (\n profile_key CHAR(64) PRIMARY KEY, vip BOOLEAN NOT NULL DEFAULT FALSE,\n marketing_state ENUM('unknown','granted','withdrawn') NOT NULL DEFAULT 'unknown',\n consent_evidence VARCHAR(255) NOT NULL DEFAULT '', consent_at DATETIME NULL,\n consent_admin_id BIGINT UNSIGNED NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n FOREIGN KEY(consent_admin_id) REFERENCES admins(id)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->exec("CREATE TABLE IF NOT EXISTS catalog_checkout (\n product_kind ENUM('room','offer') NOT NULL, product_id VARCHAR(32) NOT NULL, variant VARCHAR(16) NOT NULL, checkout_url VARCHAR(2000) NOT NULL DEFAULT '', updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY(product_kind,product_id,variant)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  if(!query($db,'SELECT 1 FROM schema_versions WHERE version=?',['catalog-v1'])->fetchColumn()){
   query($db,'UPDATE hotel_settings SET phone=?,email=? WHERE id=1',['0889-8607-3155','adm.tamansuci@gmail.com']);
   query($db,'INSERT INTO schema_versions(version) VALUES(?)',['catalog-v1']);
  }
  if(!query($db,'SELECT 1 FROM schema_versions WHERE version=?',['exclusive-v1'])->fetchColumn()){
   require __DIR__.'/exclusive-seed.php';
   query($db,'INSERT INTO schema_versions(version) VALUES(?)',['exclusive-v1']);
  }
  if(!query($db,'SELECT 1 FROM schema_versions WHERE version=?',['exclusive-fleet-hourly-v1'])->fetchColumn()){
   query($db,"UPDATE offers SET unit=? WHERE id IN ('ex-mini-self','ex-mini-driver','ex-alphard','ex-porsche','ex-lambo') AND unit=?",['per hour','per day']);
   query($db,'INSERT INTO schema_versions(version) VALUES(?)',['exclusive-fleet-hourly-v1']);
  }
  // Apply the approved mixed-duration fleet pricelist exactly once.
  if(!query($db,'SELECT 1 FROM schema_versions WHERE version=?',['exclusive-fleet-rates-v2'])->fetchColumn()){
   foreach([["ex-mini-self",1500000,2500000,"per 2 hours"],["ex-mini-driver",1800000,2800000,"per 2 hours"],["ex-alphard",2000000,4000000,"per 12 hours"],["ex-porsche",7000000,12000000,"per 12 hours"],["ex-lambo",18000000,35000000,"per 2 hours"]] as $rate){
    query($db,'UPDATE offers SET standard_price=?,price_max=?,unit=? WHERE id=?',[$rate[1],$rate[2],$rate[3],$rate[0]]);
   }
   query($db,'INSERT INTO schema_versions(version) VALUES(?)',['exclusive-fleet-rates-v2']);
  }
  // Create only the initial owner; never reset an existing owner on restart.
  if(!(int)query($db,'SELECT COUNT(*) FROM admins')->fetchColumn())query($db,'INSERT INTO admins(email,password_hash,role) VALUES(?,?,?)',[$email,password_hash($pass,PASSWORD_DEFAULT),'owner']);
 }finally{query($db,"SELECT RELEASE_LOCK('hotel_schema_init_v41')");}
 echo "Hotel database bootstrap completed\n";
}catch(Throwable $e){fwrite(STDERR,"Hotel database bootstrap failed: ".get_class($e)."\n");exit(1);}
