<?php
require_once '/shared-modules/announcements/classes/appannouncements_class_inc.php';
$tableIndexes=[];include '/shared-modules/announcements/sql/tbl_app_announcements.sql';
$schema->createTable($tablename,$fields,$options);foreach($tableIndexes as $name=>$index)$schema->createIndex($tablename,$name,$index);
$notices=new appannouncements();(new ReflectionProperty(dbTable::class,'_db'))->setValue($notices,$db);
$notices->dbLayer='PDO';$notices->dbType='mysqli';$notices->_tableName='tbl_app_announcements';$notices->_serverName='fixture';$GLOBALS['objects']['appannouncements']=$notices;
$input=['revision'=>'0','notice_title'=>'Tip <script>','notice_message'=>"Grasses & fieldwork 🌿\nKeep your list.",'notice_state'=>'draft'];
$user->admin=true;$user->logged=true;$id=md5('notice');$notices->save('grassguide',$id,$input);
ggCheck($notices->feed('grassguide')['messages']===[],'Drafts excluded');
$input['revision']='1';$input['notice_state']='published';$notices->save('grassguide',$id,$input);
ggCheck($notices->feed('grassguide')['messages'][0]['message']===$input['notice_message'],'Unicode notice persisted');
ggReject(fn()=>$notices->save('grassguide',$id,$input),'conflict');
ggReject(fn()=>$notices->save('otherapp',$id,$input),'conflict');
ggReject(fn()=>$notices->save('grassguide',$id,array_replace($input,['revision'=>'2','notice_state'=>'draft'])),'notice_withdraw');
$notices->save('grassguide',$id,array_replace($input,['revision'=>'2','notice_state'=>'withdrawn']));
ggCheck($notices->feed('grassguide')['messages'][0]['title']===''&&$notices->feed('grassguide')['messages'][0]['state']==='withdrawn','Withdrawal tombstone');
$user->admin=false;ggReject(fn()=>$notices->all('grassguide'),'forbidden');ggReject(fn()=>$notices->save('grassguide',$id,$input),'forbidden');
ggCheck(count($notices->feed('grassguide')['messages'])===1,'Anonymous published feed works');
$user->admin=true;$user->logged=false;ggReject(fn()=>$notices->all('grassguide'),'forbidden');$user->logged=true;
for($n=0;$n<105;$n++)$notices->save('grassguide',md5('notice-'.$n),array_replace($input,['revision'=>'0']));
$notices->save('otherapp',md5('private-app'),array_replace($input,['revision'=>'0']));
$page=$notices->feed('grassguide');$next=$notices->feed('grassguide',$page['next']);ggCheck(count($page['messages'])===100&&count($next['messages'])===6&&$next['next']===null,'Pagination retains all notices and isolates apps');
ggReject(fn()=>$notices->feed('grassguide',"'"),'invalid');
$_GET=['action'=>'savemessage'];$_POST=['id'=>md5('no-csrf')]+array_replace($input,['revision'=>'0']);$_SERVER['REQUEST_METHOD']='POST';http_response_code(200);
$c=new grassguide();$c->dispatch();ggCheck(http_response_code()===403,'Message POST requires CSRF');
$_GET=['action'=>'messages','id'=>$id];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';http_response_code(200);
$c=new grassguide();$tpl=$c->dispatch();ob_start();$c->render($tpl);$html=ob_get_clean();ggCheck(str_contains($html,'Tip &lt;script&gt;')&&!str_contains($html,'Tip <script>'),'Notice editor escapes content');
ggCheck(!str_contains($html,'mod_grassguide_'),'Notice labels translated');
// A failure must leave the previous revision intact.
$before=$notices->all('grassguide');$store->executeExactPrepared("CREATE TRIGGER notice_fail BEFORE UPDATE ON tbl_app_announcements FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture'");
$failed=false;try{$notices->save('grassguide',$id,array_replace($input,['revision'=>'3']));}catch(Throwable $e){$failed=true;}
$store->executeExactPrepared('DROP TRIGGER notice_fail');ggCheck($failed&&$notices->all('grassguide')===$before,'Failed notice write preserves records');
echo "PASS app messages: publication, pagination, isolation, guard, CSRF, revisions, escaping, persistence failure.\n";
