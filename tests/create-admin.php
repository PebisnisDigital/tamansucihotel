<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/database.php';
$email=$argv[1]??'';if(!filter_var($email,FILTER_VALIDATE_EMAIL))exit("Usage: php tests/create-admin.php admin@example.com\n");
fwrite(STDERR,"Password (at least 12 characters; stdin may echo): ");$p=rtrim((string)fgets(STDIN),"\r\n");if(strlen($p)<12)exit("Password too short\n");query(db(),'INSERT INTO admins(email,password_hash) VALUES(?,?)',[$email,password_hash($p,PASSWORD_DEFAULT)]);echo "Admin created\n";
