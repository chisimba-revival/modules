<?php
$user->admin=true;$user->logged=true;
$viewSpecies=$service->save(bin2hex(random_bytes(16)),['revision'=>'0','genus'=>'Viewus','epithet'=>'fixture','state'=>'draft','taxonomy_review'=>'pending','ecology_review'=>'pending']);
$viewMedia=$service->saveMedia($viewSpecies['id'],bin2hex(random_bytes(16)),['revision'=>'0','kind'=>'image','role'=>'other','state'=>'active','source_url'=>'https://example.org/view','image_url'=>'https://example.org/view.jpg','alt_text'=>'View fixture','caption'=>'Original caption','creator'=>'Fixture photographer','licence'=>'CC-BY-NC-4.0']);
$target='media:'.$viewMedia['id'];$item=$rights->target($target);
$rights->saveTask($target,['revision'=>'0','fingerprint'=>$item['fingerprint'],'task_status'=>'resolved','decision'=>'commercial_permission','permission_evidence'=>'Fixture permission','public_credit'=>'Fixture credit']);
$originalPayload=json_decode($store->mediaOne($viewMedia['id'])['payload'],true);
$savedView=$service->saveMediaView($viewSpecies['id'],$viewMedia['id'],['revision'=>(string)$viewMedia['revision'],'role'=>'leaf','caption'=>'Must not overwrite']);
$beforePayload=json_decode($store->mediaOne($viewMedia['id'])['payload'],true);unset($beforePayload['role'],$originalPayload['role']);ggCheck($beforePayload===$originalPayload,'Every non-view payload field is preserved');
ggCheck($savedView['role']==='leaf'&&$savedView['caption']==='Original caption'&&$savedView['licence']==='CC-BY-NC-4.0','Inline edit only changes view');
$item=$rights->target($target);ggCheck(!$item['stale']&&$item['task']['permission_evidence']==='Fixture permission'&&grassguiderights::eligible($item,'commercial'),'View change retains valid permission');
ggReject(fn()=>$service->saveMediaView($viewSpecies['id'],$viewMedia['id'],['revision'=>(string)$viewMedia['revision'],'role'=>'habit']),'conflict');
ggReject(fn()=>$service->saveMediaView(str_repeat('0',32),$viewMedia['id'],['revision'=>(string)$savedView['revision'],'role'=>'habit']),'missing');
ggReject(fn()=>$service->saveMediaView($viewSpecies['id'],$viewMedia['id'],['revision'=>(string)$savedView['revision'],'role'=>'wrong']),'invalid');
$user->admin=false;ggReject(fn()=>$service->saveMediaView($viewSpecies['id'],$viewMedia['id'],['revision'=>(string)$savedView['revision'],'role'=>'habit']),'forbidden');$user->admin=true;
// Changing content makes permission stale; the small view editor must not revive it.
$changedView=$service->saveMedia($viewSpecies['id'],$viewMedia['id'],array_replace($savedView,['revision'=>(string)$savedView['revision'],'caption'=>'Changed content']));
$service->saveMediaView($viewSpecies['id'],$viewMedia['id'],['revision'=>(string)$changedView['revision'],'role'=>'spikelet']);
ggCheck($rights->target($target)['stale'],'View edit does not renew stale permission');
foreach(['GET','POST'] as $method){$_GET=['action'=>'savemediaview','id'=>$viewMedia['id'],'species_id'=>$viewSpecies['id']];$_POST=[];$_SERVER['REQUEST_METHOD']=$method;http_response_code(200);$c=new grassguide();$c->dispatch();ggCheck(http_response_code()===($method==='GET'?405:403),'Inline write enforces method and CSRF');}
$_GET=['action'=>'edit','id'=>$viewSpecies['id']];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';http_response_code(200);$c=new grassguide();$tpl=$c->dispatch();ob_start();$c->render($tpl);$viewHtml=ob_get_clean();
ggCheck(str_contains($viewHtml,'data-media-view')&&str_contains($viewHtml,'view-'.$viewMedia['id'])&&!preg_match('/mod_grassguide_[a-z_]+/',$viewHtml),'Image card renders unique selector and registered text');
foreach(['node','internode','roots'] as $role){
    $current=$service->mediaOne($viewMedia['id']);
    $saved=$service->saveMediaView($viewSpecies['id'],$viewMedia['id'],['revision'=>(string)$current['revision'],'role'=>$role]);
    ggCheck($saved['role']===$role&&str_contains($viewHtml,'value="'.$role.'"'),'Stem view is selectable and persists');
}
$_GET=[];
echo "PASS inline media view: isolated changes, permissions retained, stale permissions stay stale, revisions, ownership, validation, administrator, method/CSRF and card controls.\n";
