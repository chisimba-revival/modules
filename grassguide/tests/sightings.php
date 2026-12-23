<?php
$user->admin=true;$credential=$premium->create(['device_name'=>'Sightings fixture']);$key=$credential['key'];$user->admin=false;
$record=['id'=>md5('offline-sighting'),'species_id'=>$species,'list'=>'Home walk','notes'=>'Flowering','observed_at'=>time(),'location'=>['latitude'=>-25.0,'longitude'=>31.0,'accuracy'=>7.0]];
$call=fn($records,$token=null)=>$premium->sightingsResponse('POST',$token??$key,json_encode(['sightings'=>$records]));
$r=$call([$record]);ggCheck($r['status']===200&&in_array($species,json_decode($r['body'],true)['ids'],true),'Sightings add species to main checklist');
$r=$call([$record]);ggCheck(count(json_decode($r['body'],true)['sightings'])===1,'Lost response retry does not duplicate sightings');
$changed=$record;$changed['list']='Different';ggCheck($call([$changed])['status']===422,'Immutable ID collision rejected');
$bad=$record;$bad['id']=md5('invalid-coordinates');$bad['location']['latitude']=95;ggCheck($call([$bad])['status']===422,'Invalid coordinates rejected');
ggCheck($call([],'bad')['status']===401&&$premium->sightingsResponse('GET',$key,'')['status']===405,'Sightings authenticated POST only');
$other=$tokens->createApiKey('fixture-other','Content other',[grassguidepremium::SCOPE]);ggCheck($call([],$other['key'])['status']===403,'Nonpremium cannot read locations');

$secondRecord=$record;$secondRecord['id']=md5('second-trip-sighting');$secondRecord['list']='Second trip';$secondRecord['location']=null;
ggCheck($call([$secondRecord])['status']===200,'Repeat species can be recorded in another project without coordinates');
$before=json_decode($call([])['body'],true);
$invalid=$record;$invalid['id']=md5('bad-species');$invalid['species_id']=str_repeat('f',32);
$new=$record;$new['id']=md5('rollback-sighting');
ggCheck($call([$new,$invalid])['status']===422,'Invalid batch rejected');
ggCheck(json_decode($call([])['body'],true)===$before,'Failed batch preserves all sightings and checklist');
ggCheck(!str_contains(json_encode($rights->publicExport()),'Home walk'),'Private projects absent from public catalogue');
$store->syncChecklist('sighting-other-user',md5('isolated-device'),[]);
ggCheck($store->syncSightings('sighting-other-user',[])['sightings']===[],'Accounts never share sightings');
ggCheck($premium->sightingsResponse('OPTIONS','','')['status']===204,'Location sync CORS preflight works');
$send=fn($input,$token=null)=>$premium->observationResponse('POST',$token??$key,json_encode($input))['status'];
$tip=['species_id'=>$species,'observation'=>'Pink tips <script>unsafe</script>'];
ggCheck($send($tip,'bad')===401&&$send($tip,$other['key'])===403,'Premium required');
ggCheck($send($tip+['location'=>[]])===422&&$send(['species_id'=>$species,'observation'=>' '])===422,'Reject private or empty fields');
ggCheck($send($tip)===200&&$send($tip)===200,'Send and retry');
ggReject(fn()=>$service->observations(),'forbidden');
$user->admin=true;
$items=$service->observations();ggCheck(count($items)===1,'Duplicate prevented');
$obs=$items[0];$sp=$service->one($species);
$decision=['id'=>$obs['id'],'species_id'=>$species,'decision'=>'accept','revision'=>$sp['revision'],'expert_guidance'=>'Reviewed pink tips'];
$_GET=['action'=>'observations','id'=>$obs['id']];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
$c=new grassguide();$tpl=$c->dispatch();ob_start();$c->render($tpl);$page=ob_get_clean();
ggCheck(str_contains($page,'&lt;script&gt;unsafe')&&!str_contains($page,'<script>unsafe')&&str_contains($page,'Save guidance and accept'),'Safe queue');
$_GET=['action'=>'decideobservation'];$_POST=$decision+['csrf_token'=>'bad'];$_SERVER['REQUEST_METHOD']='POST';http_response_code(200);
$c=new grassguide();$c->dispatch();ggCheck(http_response_code()===403&&count($service->observations())===1,'CSRF required');
$_GET=[];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';http_response_code(200);
ggReject(fn()=>$service->decideObservation(['revision'=>0]+$decision),'conflict');
ggCheck(count($service->observations())===1,'Rollback pending');
$service->decideObservation($decision);
ggReject(fn()=>$service->decideObservation($decision),'conflict');
$sp=$service->one($species);ggCheck($sp['expert_guidance']==='Reviewed pink tips'&&!$service->observations(),'Accept edited guidance');
foreach([false,true] as $paid)ggCheck(!str_contains(json_encode($rights->appExport(null,$paid)),'Reviewed pink tips'),'Private guidance');
unset($sp['expert_guidance']);$sp=$service->save($species,$sp);ggCheck($sp['expert_guidance']==='Reviewed pink tips','Legacy save preserves guidance');
$sp['expert_guidance']='';$sp=$service->save($species,$sp);ggCheck($sp['expert_guidance']==='','Clear guidance');
ggCheck($send(['observation'=>'Other observation']+$tip)===200,'Second submission');
$service->decideObservation(['id'=>$service->observations()[0]['id'],'decision'=>'dismiss']+$decision);
ggCheck(!$service->observations()&&$service->one($species)['expert_guidance']==='','Dismiss without changing guidance');
echo "PASS premium observation review and expert guidance privacy.\n";
$user->admin=true;
$project=hash('sha256','Home walk');
$edit=['visit'=>$record['id'],'previous'=>'Flowering','notes'=>'New note'];
$premium->saveProjectNote($project,$edit);
foreach([true,false] as $notes)foreach([true,false] as $gps){
    $md=$premium->projectMarkdown($project,$notes,$gps);
    ggCheck(str_starts_with($md,'- *')&&str_contains($md,'New note')===$notes&&str_contains($md,'-25.000000')===$gps&&substr_count($md,' UTC')===(int)($notes||$gps),'Independent private project download controls');
}
ggCheck(json_decode($call([$record])['body'],true)['sightings'][0]['notes']==='New note','Retry keeps computer edits');
$edit['notes']='Stale';
try{$premium->saveProjectNote($project,$edit);throw new Exception('Stale save');}catch(DomainException $e){ggCheck($e->getMessage()==='conflict','Reject stale edit');}
$patch=['id'=>$record['id'],'previous'=>'New note','notes'=>'Phone'];
for($i=0;$i<2;$i++){
    $result=$premium->sightingsResponse('POST',$key,json_encode(['sightings'=>[],'note_changes'=>[$patch]]));
    ggCheck(json_decode($result['body'],true)['sightings'][0]['notes']==='Phone','Retry phone edit');
}
try{$store->syncSightings('sighting-other-user',[],[$patch]);throw new Exception('Foreign edit');}catch(DomainException $e){ggCheck($e->getMessage()==='invalid','Reject foreign edit');}
$user->admin=true;$premium->revoke(['key_id'=>(string)$credential['id']]);
ggCheck($call([])['status']===401,'Revoked credentials cannot read sightings');
echo "PASS private sightings: checklist merge, repeats, retries, rollback, location validation, account isolation and revoked access.\n";
