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
  // Create only the initial owner; never reset an existing owner on restart.
  if(!(int)query($db,'SELECT COUNT(*) FROM admins')->fetchColumn())query($db,'INSERT INTO admins(email,password_hash,role) VALUES(?,?,?)',[$email,password_hash($pass,PASSWORD_DEFAULT),'owner']);
 }finally{query($db,"SELECT RELEASE_LOCK('hotel_schema_init_v41')");}
 echo "Hotel database bootstrap completed\n";
}catch(Throwable $e){fwrite(STDERR,"Hotel database bootstrap failed: ".get_class($e)."\n");exit(1);}
