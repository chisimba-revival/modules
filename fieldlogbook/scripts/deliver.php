<?php
/** Run daily from the installed application packages directory. */
if(PHP_SAPI!=='cli')exit(64);
chdir(dirname(__DIR__,3));
$_SERVER['REQUEST_METHOD']='CLI';$_SERVER['HTTP_HOST']='localhost';$_SERVER['SCRIPT_NAME']='/index.php';$_SERVER['QUERY_STRING']='';
$GLOBALS['kewl_entry_point_run']=true;
require_once 'classes/core/engine_class_inc.php';
try {
    $engine=new engine();
    $failed=$engine->getObject('fielddelivery','fieldlogbook')->run(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')));
    if ($failed) { fwrite(STDERR,"Field journal delivery failures: $failed\n"); exit(1); }
} catch (Throwable $e) { fwrite(STDERR,"Field journal delivery unavailable\n"); exit(1); }
