<?php
/** Schedule only day-before reminders. No payment or waitlist processing. */
if(PHP_SAPI!=='cli') exit(64);
$root=$argv[1]??'';
$exclude=$argv[2]??'';
if(!$root||!is_file($root.'/classes/core/engine_class_inc.php')||($exclude!==''&&!preg_match('/^[a-f0-9]{32}$/D',$exclude))) exit(64);
chdir($root);
$_SERVER['REQUEST_METHOD']='CLI';
$_SERVER['HTTP_HOST']=$_SERVER['HTTP_HOST']??'localhost';
$_SERVER['SCRIPT_NAME']='/index.php';
$_SERVER['QUERY_STRING']='';
$GLOBALS['kewl_entry_point_run']=true;
require 'classes/core/engine_class_inc.php';
$engine=new engine();
$service=$engine->getObject('eventservice','events');
$store=$engine->getObject('eventstore','events');
$summary=['queued'=>0,'excluded'=>0,'failed'=>0];
foreach($store->reminderDates($service->now()) as $date) {
    if($date['id']===$exclude) { ++$summary['excluded']; continue; }
    try { $summary['queued']+=$service->queueReminders($date['id']); }
    catch(Throwable $error) { ++$summary['failed']; }
}
echo json_encode($summary).PHP_EOL;
exit($summary['failed']?1:0);
