<?php
require __DIR__.'/app/bootstrap.php';
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only');}
if($argc<4){echo "Usage: php bin-create-admin.php <name> <email> <password> [tenant_id|superadmin]\n";exit(1);}
[$script,$name,$email,$password,$tenantArg]=array_pad($argv,5,'superadmin');
$role=$tenantArg==='superadmin'?'superadmin':'owner';$tenantId=$role==='superadmin'?null:(int)$tenantArg;
$q=db()->prepare('INSERT INTO users(tenant_id,name,email,password_hash,role) VALUES(?,?,?,?,?)');$q->execute([$tenantId,$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);echo "User created.\n";
