<?php
require_once __DIR__.'/../app/database.php';
header('Content-Type: text/plain');header('Cache-Control: no-store');
try{query(db(),'SELECT 1 FROM schema_versions WHERE version=?',['v4.1'])->fetchColumn() or throw new RuntimeException();echo 'ok';}catch(Throwable $e){http_response_code(503);echo 'not ready';}
