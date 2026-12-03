<?php
/** Real-PDO reconciliation: preservation, retry, rollback and legacy offline IDs. */
$user->admin=true;
$make=fn($epithet)=>$service->save(md5('taxonomy-'.$epithet),['revision'=>'0','genus'=>'Taxonomicus','epithet'=>$epithet,'authority'=>'Fixture','state'=>'draft','taxonomy_review'=>'pending','ecology_review'=>'pending']);
$old=$make('old');$target=$make('accepted');$unknown=$make('unknown');
$photo=$service->saveMedia($old['id'],md5('taxonomy-photo'),['revision'=>'0','kind'=>'image','role'=>'habit','state'=>'active','creator'=>'Fixture','alt_text'=>'Fixture','source_url'=>'https://example.org/taxon','image_url'=>'https://example.org/taxon.jpg','licence'=>'CC-BY-4.0']);
$old=$service->save($old['id'],array_replace($old,['representative_image'=>$photo['id'],'similar'=>'Keep this editorial record.']));
$plan=['version'=>'fixture-v1','source'=>'Fixture POWO','entries'=>[]];
foreach([$old,$target,$unknown] as $row)$plan['entries'][]=['original_name'=>$row['scientific_name'],'original_authority'=>'Fixture','name'=>$row['id']===$old['id']?$target['scientific_name']:$row['scientific_name'],'authority'=>'Fixture','status'=>$row['id']===$unknown['id']?'unresolved':'accepted','powo_id'=>$row['id']===$unknown['id']?'':'urn:lsid:ipni.org:names:123-1'];
$before=$store->all();$mediaBefore=$store->mediaOne($photo['id']);
$preview=$store->reconcileTaxonomy($plan,'fixture',false);
ggCheck($preview['merged']===1&&$preview['unresolved']===1&&$store->all()===$before,'Dry run has no writes');
$store->executeExactPrepared("CREATE TRIGGER grassguide_fail_merge BEFORE UPDATE ON tbl_grassguide_media FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture'");
$failed=false;try{$store->reconcileTaxonomy($plan,'fixture',true);}catch(Throwable $e){$failed=true;}
$store->executeExactPrepared('DROP TRIGGER grassguide_fail_merge');
ggCheck($failed&&$store->all()===$before&&$store->mediaOne($photo['id'])===$mediaBefore,'Failed merge rolls back all records');
$record=['id'=>md5('taxonomy-sighting'),'species_id'=>$old['id'],'list'=>'Trip','notes'=>'Original identification','observed_at'=>1700000000,'location'=>null];
$store->syncSightings('taxonomy-fixture',[$record]);
$store->reconcileTaxonomy($plan,'fixture',true);
$after=$store->all();$moved=$store->mediaOne($photo['id']);
ggCheck($moved['species_id']===$target['id']&&$moved['payload']===$mediaBefore['payload'],'Photo ownership changes without invalidating content rights');
ggCheck($service->one($target['id'])['representative_image']===$photo['id'],'Default photo retained');
ggCheck($service->one($old['id'])['similar']==='Keep this editorial record.'&&$service->one($old['id'])['_merged_into']===$target['id'],'Historical editorial record retained');
ggCheck($store->reconcileTaxonomy($plan,'fixture',true)['already_applied']===3&&$store->all()===$after,'Repeat is a no-op');
$result=$store->syncSightings('taxonomy-fixture',[$record]);
ggCheck($result['sightings']==[$record]&&$result['ids']==[$target['id']],'Immutable sighting replay preserved; checklist resolves legacy IDs');
$result=$store->syncChecklist('taxonomy-fixture',str_repeat('a',32),[['seq'=>1,'id'=>$old['id'],'checked'=>false]]);
ggCheck($result['ids']===[],'Old-client uncheck removes canonical species');
$result=$store->syncChecklist('taxonomy-fixture',str_repeat('a',32),[['seq'=>2,'id'=>$old['id'],'checked'=>true]]);
ggCheck($result['ids']==[$target['id']],'Old-client check uses canonical species');
ggReject(fn()=>$service->save($old['id'],$old),'conflict');
$feed=$rights->operatorExport();$lookup=array_column($feed['species'],null,'id');
ggCheck(!isset($lookup[$old['id']])&&$feed['species_aliases']->{$old['id']}===$target['id'],'Only canonical species exported with redirect');
ggCheck($lookup[$unknown['id']]['taxonomy_status']==='unresolved','Unresolved species remains visible with warning metadata');
$apis->responses=[['searchResults'=>['results'=>[['scientificName'=>'Taxonomicus old','rank'=>'species','author'=>'Fixture','taxonomicStatus'=>'Homotypic_Synonym','acceptedConceptID'=>'urn:lsid:ipni.org:names:123-1']]]],['taxonConcept'=>['taxonomicStatus'=>'Accepted','nameString'=>'Taxonomicus accepted']]];
$check=$apis->fetch('kew',$old);
ggCheck($check['taxonomy']['accepted_name']==='Taxonomicus accepted'&&$check['taxonomy']['status']==='unresolved'&&empty($check['fields']),'Worker reports synonym for review without guessing a rename');
echo "PASS taxonomy: dry-run, full rollback, atomic merge, preserved photo/rights payload/default, archived editorial history, idempotence, old-client checklists and immutable sightings, unresolved visibility and synonym detection.\n";

// The saved identity stays visible; a not-yet-run check is not a failed match.
$fixture=$service->save(md5('taxonomy-pending-ui'),['revision'=>'0','genus'=>'Stipagrostis','epithet'=>'hirtigluma','state'=>'draft','taxonomy_review'=>'pending','ecology_review'=>'pending']);
foreach([[] , ['status'=>'unresolved'], ['status'=>'unresolved','checked_at'=>gmdate('Y-m-d')], ['status'=>'accepted','checked_at'=>gmdate('Y-m-d')]] as $metadata){
 $row=$store->one($fixture['id']);$data=json_decode($row['payload'],true);$data['_taxonomy']=$metadata;$store->writeSpecies($row['id'],(int)$row['revision'],$data,'fixture');
 $GLOBALS['objects']['grassguiderenderer']=new grassguiderenderer();
 $_GET=['action'=>'edit','id'=>$fixture['id'],'saved'=>'1'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';$c=new grassguide();$template=$c->dispatch();ob_start();$c->render($template);$html=ob_get_clean();
 ggCheck(str_contains($html,'<h2>Edit — <i>Stipagrostis hirtigluma</i></h2>'),'Saved scientific name is prominent and italicised');
 $notice=substr($html,strpos($html,'<h2>Edit —'),strpos($html,'<details>')-strpos($html,'<h2>Edit —'));
 ggCheck(str_contains($notice,'Name check pending:')===empty($metadata['checked_at']),'Pending check shown accurately');
 ggCheck(str_contains($notice,'Unresolved name:')===(($metadata['status']??'')==='unresolved'&&!empty($metadata['checked_at'])),'Unresolved warning requires a completed check');
}
echo "PASS post-save identity and pending/completed taxonomy messages.\n";

// Reverse a reviewed merge using original IDs and media provenance, without rewriting sightings.
$regional=['version'=>'regional-fixture','source'=>'Fixture regional flora','url'=>'https://example.org/flora','powo_name'=>$target['scientific_name'],'powo_id'=>'urn:lsid:ipni.org:names:123-1','entries'=>[]];
foreach([$target,$old] as $taxon)$regional['entries'][]=['name'=>$taxon['scientific_name'],'note'=>'Regional concept differs from POWO.','fields'=>['description'=>'Regional field summary.','key_features'=>'Distinct local features.','synonyms'=>''],'related_names'=>[$taxon['id']===$old['id']?$target['scientific_name']:$old['scientific_name']]];
$unchanged=$store->all();$preview=$store->applyRegionalTaxonomy($regional,'fixture',false);
ggCheck($preview['restored']===1&&$preview['media_returned']===1&&$store->all()===$unchanged,'Regional dry run leaves records untouched');
$store->executeExactPrepared("CREATE TRIGGER grassguide_fail_split BEFORE UPDATE ON tbl_grassguide_media FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture'");
$failed=false;try{$store->applyRegionalTaxonomy($regional,'fixture',true);}catch(Throwable $e){$failed=true;}
$store->executeExactPrepared('DROP TRIGGER grassguide_fail_split');ggCheck($failed&&$store->all()===$unchanged,'Regional failure rolls back species edits');
$store->applyRegionalTaxonomy($regional,'fixture',true);
ggCheck($store->mediaOne($photo['id'])['species_id']===$old['id']&&$store->mediaOne($photo['id'])['payload']===$mediaBefore['payload'],'Split restores photo ownership without changing rights content');
ggCheck(empty($service->one($old['id'])['_merged_into'])&&$service->one($old['id'])['state']==='draft','Original species ID restored');
ggCheck($service->one($target['id'])['representative_image']===''&&$service->one($old['id'])['representative_image']===$photo['id'],'Cover belongs to its restored species');
$after=$store->all();ggCheck($store->applyRegionalTaxonomy($regional,'fixture',true)['already_applied']===2&&$store->all()===$after,'Regional application is repeatable');
$store->reconcileTaxonomy($plan,'fixture',true);ggCheck($store->all()===$after,'Old POWO plan cannot undo editorial exception');
$job=['id'=>md5('regional-kew-job'),'species_id'=>$old['id'],'provider'=>'kew'];
$store->applyEnrichment($job,['name'=>$old['scientific_name'],'taxonomy'=>['status'=>'unresolved','accepted_name'=>$target['scientific_name']],'fields'=>[],'sources'=>[],'media'=>[],'matched'=>false]);
ggCheck($service->one($old['id'])['_taxonomy']['status']==='accepted'&&!empty($service->one($old['id'])['_taxonomy']['regional_treatment']),'Kew refresh preserves reviewed regional concept');
$feed=$rights->operatorExport();$lookup=array_column($feed['species'],null,'id');ggCheck(isset($lookup[$old['id']]['regional_taxonomy'])&&!isset($feed['species_aliases']->{$old['id']}),'Restored species has public note and no redirect');
$result=$store->syncSightings('taxonomy-fixture',[$record]);ggCheck($result['sightings']==[$record],'Split preserves original observation payload');
echo "PASS regional split: preview, rollback, original IDs/media, cover ownership, repeatability, worker protection and immutable sightings.\n";
