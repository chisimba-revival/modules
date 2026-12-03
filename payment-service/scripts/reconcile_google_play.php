<?php
if(PHP_SAPI!=='cli')exit(64);
$root=dirname(__DIR__,3);chdir($root);$GLOBALS['kewl_entry_point_run']=true;$_SERVER+=['REQUEST_METHOD'=>'CLI','HTTP_HOST'=>'localhost','SCRIPT_NAME'=>'/index.php','QUERY_STRING'=>''];require 'classes/core/engine_class_inc.php';$e=new engine();
if(!$e->getObject('googleplayclient','payment-service')->configured()){echo "Google Play not configured.\n";exit(0);}
echo json_encode($e->getObject('googleplayservice','payment-service')->reconcile((int)($argv[1]??50)))."\n";
