<?php
// Deterministic provider and PDO cases; no external requests.
$sample=['scientific_name'=>'Commonsia fixture'];
$file=['pageid'=>789,'title'=>'File:Commonsia fixture.jpg','imageinfo'=>[['mime'=>'image/jpeg','thumburl'=>'https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/Fixture.jpg/1000px-Fixture.jpg','extmetadata'=>['LicenseShortName'=>['value'=>'CC BY-SA 4.0'],'LicenseUrl'=>['value'=>'https://creativecommons.org/licenses/by-sa/4.0/'],'Artist'=>['value'=>'<a href="https://example.test">Fixture Photographer</a>'],'ImageDescription'=>['value'=>'Leaves of <i>Commonsia fixture</i>.']]]]];
$article=['query'=>['pages'=>[['title'=>'Commonsia fixture','pageimage'=>'Commonsia fixture.jpg']]]];
$info=['query'=>['pages'=>[$file]]];
$apis->responses=[$article,[],$info];$found=$apis->fetch('commons',$sample);
ggCheck(count($found['media'])===1&&$found['media'][0]['creator']==='Fixture Photographer'&&$found['media'][0]['licence']==='CC-BY-SA-4.0','Commons credit and licence preserved');
ggCheck($found['media'][0]['caption']==='Leaves of Commonsia fixture.','Commons HTML stripped');
$good=$found;
$apis->responses=[$article,[],$info];$hidden=$sample+['_existing_media'=>[['_external_id'=>'commons:789','kind'=>'image','state'=>'excluded']]];
ggCheck(!$apis->fetch('commons',$hidden)['media'],'Commons exclusion is not reimported');
$apis->responses=[$article];$present=$sample+['_existing_media'=>[['kind'=>'image','state'=>'active']]];
ggCheck(($apis->fetch('commons',$present)['skipped']??'')==='existing_image'&&count($apis->responses)===1,'No provider calls when a photograph already exists');
foreach(['missing-credit','restricted','conflicting-licence','external-host','hidden','vector'] as $failure){
 $bad=$file;
 if($failure==='missing-credit')unset($bad['imageinfo'][0]['extmetadata']['Artist']);
 if($failure==='restricted')$bad['imageinfo'][0]['extmetadata']['LicenseShortName']['value']='All rights reserved';
 if($failure==='conflicting-licence')$bad['imageinfo'][0]['extmetadata']['LicenseUrl']['value']='https://creativecommons.org/licenses/by-nc/4.0/';
 if($failure==='external-host')$bad['imageinfo'][0]['thumburl']='https://example.test/a.jpg';
 if($failure==='hidden')$bad['imageinfo'][0]['filehidden']='';
 if($failure==='vector')$bad['imageinfo'][0]['mime']='image/svg+xml';
 $apis->responses=[$article,[],['query'=>['pages'=>[$bad]]]];
 ggCheck(!$apis->fetch('commons',$sample)['media'],'Reject unsafe Commons metadata: '.$failure);
}
$apis->responses=[['query'=>['pages'=>[['title'=>'Unrelated genus','pageimage'=>'Wrong.jpg']]]],[]];
ggCheck(!$apis->fetch('commons',$sample)['media'],'Wrong Wikipedia redirect cannot supply image');
$apis->responses=[[],['query'=>['categorymembers'=>[['ns'=>6,'title'=>$file['title']]]]],$info];
ggCheck(count($apis->fetch('commons',$sample)['media'])===1,'Exact Commons species category works without a Wikipedia article');
$species=$service->save(bin2hex(random_bytes(16)),['revision'=>'0','genus'=>'Commonsia','epithet'=>'fixture','state'=>'draft','taxonomy_review'=>'pending','ecology_review'=>'pending']);
$store->queueEnrichment();
// Restrict eligible Commons jobs to this fixture and prove the iNaturalist dependency.
$store->executeExactPrepared('UPDATE tbl_grassguide_jobs SET due_at=? WHERE provider=?',[gmdate('Y-m-d H:i:s',time()+3600),'commons']);
$jobid=md5($species['id'].':commons');$store->executeExactPrepared('UPDATE tbl_grassguide_jobs SET due_at=? WHERE id=?',[gmdate('Y-m-d H:i:s'),$jobid]);
ggCheck($store->nextEnrichment('commons')===null,'Commons waits for successful iNaturalist check');
$inat=['name'=>$sample['scientific_name'],'matched'=>true,'identifier'=>401,'fields'=>[],'media'=>[]];
$store->applyEnrichment(['id'=>md5($species['id'].':inaturalist'),'species_id'=>$species['id'],'provider'=>'inaturalist'],$inat);
$job=$store->nextEnrichment('commons');ggCheck($job&&$job['id']===$jobid,'Fallback becomes eligible after iNaturalist');
$store->applyEnrichment($job,$good);$store->applyEnrichment($job,$good);
ggCheck(count($service->mediaFor($species['id']))===1,'Commons replay idempotent');
$thumb=$service->catalogueImages([$species])[$species['id']];
ggCheck($thumb['image']['_external_id']==='commons:789'&&$thumb['url']==='https://www.inaturalist.org/taxa/401','Thumbnail links to exact cached iNaturalist taxon');
$renamed=$species;$renamed['scientific_name']='Commonsia renamed';
ggCheck(str_contains($service->catalogueImages([$renamed])[$species['id']]['url'],'/taxa/search?q=Commonsia%20renamed'),'Stale taxon mapping falls back to name search');
$user->admin=false;ggReject(fn()=>$service->catalogueImages([$species]),'forbidden');$user->admin=true;
echo "PASS Commons fallback: exact species, safe credited licences, tombstones, existing media, queue dependency, replay and admin thumbnail permissions.\n";
$coverageSpecies=[['id'=>'empty','state'=>'draft'],['id'=>'nc','state'=>'draft'],['id'=>'permitted','state'=>'draft'],['id'=>'archived','state'=>'archived']];
$coverageItem=['kind'=>'media','content'=>['kind'=>'image'],'classification'=>'nc','stale'=>false,'task'=>['decision'=>'inherit','permission_evidence'=>'','public_credit'=>'']];
$permitted=$coverageItem;$permitted['species_id']='permitted';$permitted['task']=['decision'=>'commercial_permission','permission_evidence'=>'Written permission','public_credit'=>'Photographer'];
$coverage=$rights->imageCoverage(['species'=>$coverageSpecies,'items'=>[$coverageItem+['species_id'=>'nc'],$permitted]]);
ggCheck($coverage['empty']['total']===0&&$coverage['empty']['premium']===0,'Image coverage includes species without any media');
ggCheck($coverage['nc']['nc']===1&&$coverage['nc']['premium']===0,'NC-only coverage has no premium image');
ggCheck($coverage['permitted']['nc']===1&&$coverage['permitted']['premium']===1,'Recorded commercial permission counts as premium even with original NC licence');
ggCheck(!isset($coverage['archived']),'Archived species absent from replacement priorities');
echo "PASS image coverage and permission-aware counts.\n";
