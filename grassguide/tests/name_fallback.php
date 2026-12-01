<?php
// Synthetic names and photos only; exercise the automatic provider path.
$fallback=['scientific_name'=>'Newgenus fixture','powo_id'=>'urn:lsid:ipni.org:names:123-1','_taxonomy'=>['status'=>'accepted','accepted_name'=>'Newgenus fixture','verified_synonyms'=>['Oldgenus fixture']],'synonyms'=>'Wronggenus unrelated'];
ggCheck(grassguideproviders::names($fallback)===['Newgenus fixture','Oldgenus fixture'],'Only verified synonyms are searched');
ggCheck(grassguideproviders::names(array_replace($fallback,['_taxonomy'=>['status'=>'unresolved']]))===['Newgenus fixture'],'Unresolved or renamed concept cannot reuse stale synonyms');
ggCheck(grassguideproviders::names(array_replace($fallback,['_taxonomy'=>['status'=>'accepted','regional_treatment'=>true,'verified_synonyms'=>['Oldgenus fixture']]]))===['Newgenus fixture'],'Regional concepts stay separate');
$apis->responses=[['query'=>['pages'=>['-1'=>['title'=>'Newgenus fixture','missing'=>'']]]],['query'=>['pages'=>['1'=>['pageid'=>1,'title'=>'Oldgenus fixture','extract'=>'The plant has broad leaves and hairy leaf sheaths. Its inflorescence is an open panicle.','revisions'=>[['revid'=>90]]]]]]];
$found=$apis->fetch('wikipedia',$fallback);
ggCheck($found['matched']&&str_contains($found['fields']['key_features'],'broad leaves')&&$found['sources']['key_features']['licence']==='CC-BY-SA-4.0'&&str_contains($found['fields']['diagnostic'],'hairy leaf sheaths'),'Verified synonym lead supplies attributed morphology highlights');
$apis->responses=[['query'=>['pages'=>['1'=>['title'=>'Wronggenus unrelated','extract'=>'The plant has leaves.']]]],[]];
ggCheck(!$apis->fetch('wikipedia',$fallback)['matched'],'Unverified redirect rejected');
$taxon=['id'=>401,'name'=>'Oldgenus fixture','rank'=>'species','is_active'=>true,'ancestor_ids'=>[47434]];
$photo=['id'=>70001,'license_code'=>'cc-by','attribution'=>'(c) Fixture photographer, some rights reserved (CC BY)','url'=>'https://static.inaturalist.org/photos/70001/square.jpg'];
$observation=['id'=>80001,'quality_grade'=>'research','taxon'=>['id'=>401],'photos'=>[$photo]];
$apis->responses=[['results'=>[$taxon]],['results'=>[$taxon+['taxon_photos'=>[]]]],['results'=>[
    array_replace($observation,['taxon'=>['id'=>999]]),
    array_replace($observation,['quality_grade'=>'needs_id']),
    array_replace($observation,['photos'=>[array_replace($photo,['hidden'=>true])]]),
    $observation
]]];
$found=$apis->fetch('inaturalist',$fallback);
ggCheck(count($found['media'])===1&&$found['source_name']==='Oldgenus fixture'&&$found['media'][0]['creator']==='Fixture photographer'&&str_ends_with($found['media'][0]['image_url'],'/large.jpg')&&$found['photo_grades'][70001]['quality_grade']==='research','Licensed observation fallback verifies taxon, grade, credit and original photo identity');
$fallback['_existing_media']=[['source_url'=>'https://www.inaturalist.org/photos/70001','state'=>'excluded']];$fallback['_block_nc_images']=true;
$apis->responses=[['results'=>[$taxon]],['results'=>[$taxon+['taxon_photos'=>[]]]],['results'=>[$observation,array_replace($observation,['photos'=>[array_replace($photo,['id'=>70002,'license_code'=>'cc-by-nc'])]])]]];
ggCheck(!$apis->fetch('inaturalist',$fallback)['media'],'Observation fallback obeys photo tombstones and NC import blocking');
$apis->responses=[['results'=>[$taxon,$taxon+['unused'=>1]]]];
ggCheck(!$apis->fetch('inaturalist',$fallback)['matched'],'Ambiguous taxon hits rejected');
// New species need no operator import: the periodic queue discovers them.
$new=$service->save(bin2hex(random_bytes(16)),['revision'=>'0','genus'=>'Automatedus','epithet'=>'fixture','state'=>'draft','taxonomy_review'=>'pending','ecology_review'=>'pending']);
$store->queueEnrichment();ggCheck(count($store->enrichmentJobs($new['id']))===count(grassguideproviders::HOSTS),'New species automatically receives all provider jobs');
$jobid=md5($new['id'].':wikipedia');
$current=['name'=>$new['scientific_name'],'matching_version'=>grassguideproviders::MATCHING_VERSION,'name_key'=>grassguideproviders::nameKey($new),'matched'=>false,'fields'=>[]];
$store->executeExactPrepared('UPDATE tbl_grassguide_jobs SET status=?,result_json=?,updated_at=? WHERE id=?',['unmatched',json_encode($current),gmdate('Y-m-d H:i:s'),$jobid]);
$store->queueEnrichment();ggCheck($store->selectExactPrepared('SELECT status FROM tbl_grassguide_jobs WHERE id=?',[$jobid])[0]['status']==='unmatched','Completed fallback is cached without repeated queueing');
$new['_taxonomy']=['status'=>'accepted','verified_synonyms'=>['Oldgenus automated']];$store->writeSpecies($new['id'],(int)$new['revision'],array_diff_key($new,array_flip(['id','revision','scientific_name','updated_at','updated_by','source_key'])),'fixture');
$store->queueEnrichment();ggCheck($store->selectExactPrepared('SELECT status FROM tbl_grassguide_jobs WHERE id=?',[$jobid])[0]['status']==='queued','New verified synonyms retry an unmatched result before 30 days');
$paused=$store->selectExactPrepared('SELECT * FROM tbl_grassguide_jobs WHERE species_id=? AND provider=?',[$new['id'],'inaturalist'])[0];$paused['attempts']=1;$store->failEnrichment($paused,429,7200);
$newer=$service->save(bin2hex(random_bytes(16)),['revision'=>'0','genus'=>'Automatedus','epithet'=>'later','state'=>'draft','taxonomy_review'=>'pending','ecology_review'=>'pending']);$store->queueEnrichment();
$due=$store->selectExactPrepared('SELECT due_at FROM tbl_grassguide_jobs WHERE species_id=? AND provider=?',[$newer['id'],'inaturalist'])[0]['due_at'];ggCheck(strtotime($due.' UTC')>=time()+7190,'New species cannot bypass provider rate-limit cooldown');
echo "PASS automatic fallback: verified synonyms, regional separation, licensed morphology, observation taxon/grade/credit, exclusions/NC block, new-species queue, cached completion, changed-name retry and cooldown.\n";
