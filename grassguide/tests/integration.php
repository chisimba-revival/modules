<?php
if (PHP_SAPI!=='cli') exit(64);
ob_start();
require __DIR__.'/bootstrap.php';
$schema=new ChisimbaDatabaseSchema($store);
foreach (glob(dirname(__DIR__).'/sql/*.sql') as $file) {
    $tableIndexes=[]; include $file;
    $schema->createTable($tablename,$fields,$options);
    foreach($tableIndexes as $name=>$index)$schema->createIndex($tablename,$name,$index);
}
$tableIndexes=[];include '/framework/app/core_modules/communications/sql/tbl_communications_outbox.sql';
$schema->createTable($tablename,$fields,$options);foreach($tableIndexes as $name=>$index)$schema->createIndex($tablename,$name,$index);
$tableIndexes=[];include '/framework/app/core_modules/filemanager/sql/tbl_files.sql';
$schema->createTable($tablename,$fields,$options);foreach($tableIndexes as $name=>$index)$schema->createIndex($tablename,$name,$index);
$preview=$service->seedPreview(); ggCheck($preview['total']===179 && count($preview['missing'])===179,'Seed counts');
$user->admin=false;
foreach ([fn()=>$service->all(),fn()=>$service->import($preview['sha256']),fn()=>$service->export(),fn()=>$service->save(str_repeat('a',32),[]),fn()=>$service->saveMedia('x','y',[])] as $call) ggReject($call,'forbidden');
$user->admin=true; $user->logged=false; ggReject(fn()=>$service->all(),'forbidden'); $user->logged=true;
ggReject(fn()=>$service->import('bad'),'seed_changed');
ggCheck($service->import($preview['sha256'])===179,'Initial import');
ggCheck($service->import($preview['sha256'])===0,'Repeat import');
ggCheck(count(array_filter($service->all(),fn($s)=>$s['state']!=='archived'))===175,'Fresh import applies reviewed taxonomy');
$row=$service->all()[0]; $row['diagnostic']="Leaf edge 'quoted' <script>alert(1)</script> é 🌿";
$saved=$service->save($row['id'],$row); ggCheck($saved['diagnostic']===$row['diagnostic'],'Exact Unicode content');
ggReject(fn()=>$service->save($row['id'],$row),'conflict');
ggCheck($service->import($preview['sha256'])===0 && $service->one($row['id'])['diagnostic']===$row['diagnostic'],'Import preserves edits');
$tagged=$service->save($saved['id'],['escape_category'=>'agricultural']+$saved);
ggCheck($tagged['escape_category']==='agricultural' && $tagged['ecological_status']===$saved['ecological_status'],'Agricultural escape is independent of grazing response');
ggReject(fn()=>$service->save($tagged['id'],['escape_category'=>'bogus']+$tagged),'invalid');
unset($tagged['escape_category']);
$saved=$service->save($tagged['id'],$tagged);
ggCheck($saved['escape_category']==='agricultural','Legacy update retains escape category');
$changed=$saved; $changed['genus']='Testus'; $changed['epithet']='fixture';
$changed=$service->save($changed['id'],$changed);
ggCheck(str_contains($changed['synonyms'],$row['scientific_name']) && $changed['taxonomy_review']==='pending','Rename preserves synonyms and resets review');
ggCheck($service->import($preview['sha256'])===0,'Renamed seed not duplicated');
$bad=$changed; $bad['ecology_review']='reviewed'; ggReject(fn()=>$service->save($bad['id'],$bad),'ecology_evidence');
$bad=$changed; $bad['heads']=['digitate']; ggReject(fn()=>$service->save($bad['id'],$bad),'trait_evidence');
$bad=$changed; $bad['taxonomy_checked']='2026-02-30'; ggReject(fn()=>$service->save($bad['id'],$bad),'invalid_date');
$bad=$changed; $bad['state']='reviewed'; ggReject(fn()=>$service->save($bad['id'],$bad),'review_incomplete');
$bad=$changed; $bad['heads']=[['digitate']]; ggReject(fn()=>$service->save($bad['id'],$bad),'invalid');
$complete=$changed; $complete['taxonomy_review']='reviewed'; $complete['taxonomy_checked']='2026-01-01'; $complete['powo_id']='urn:lsid:ipni.org:names:123456-1'; $complete['taxonomy_source']='Synthetic fixture only'; $complete['ecology_review']='reviewed'; $complete['ecology_source']='Synthetic fixture only'; $complete['heads']=['digitate','racemes_axis']; $complete['trait_source']='Synthetic fixture only'; $complete['state']='reviewed';
$complete=$service->save($complete['id'],$complete); ggCheck($complete['state']==='reviewed','Evidence-backed review');
$id=bin2hex(random_bytes(16));
$media=['revision'=>'0','kind'=>'image','role'=>'inflorescence','state'=>'active','source_url'=>'https://example.org/observation','image_url'=>'https://example.org/image.jpg','caption'=>'Seed head','alt_text'=>'Two branching seed heads','creator'=>'Fixture photographer','licence'=>'CC-BY-NC-4.0'];
$m=$service->saveMedia($complete['id'],$id,$media); ggCheck($m['creator']==='Fixture photographer','Media credits persisted');
ggReject(fn()=>$service->saveMedia($complete['id'],$id,$media),'conflict');
$other=$service->all()[0]; if($other['id']===$complete['id'])$other=$service->all()[1];
ggReject(fn()=>$service->saveMedia($other['id'],$id,$m),'conflict');
$m['state']='archived'; $service->saveMedia($complete['id'],$id,$m); ggCheck($service->mediaFor($complete['id'])[0]['state']==='archived','Archive retains media');
foreach (['javascript:alert(1)','http://example.org/a','https://user:secret@example.org/a'] as $url) { $bad=$media; $bad['source_url']=$url; ggReject(fn()=>grassguideinput::media($bad),'invalid_url'); }
$bad=$media; $bad['licence']='permission'; ggReject(fn()=>grassguideinput::media($bad),'rights_required');
$bad=$media; $bad['kind']='youtube'; $bad['youtube_id']='bad'; ggReject(fn()=>grassguideinput::media($bad),'invalid_video');
$video=$media; $video['kind']='youtube'; $video['youtube_id']='abcdefghijk'; $video['licence']='YouTube'; $video['image_url']='';
ggCheck($service->saveMedia($complete['id'],bin2hex(random_bytes(16)),$video)['youtube_id']==='abcdefghijk','Video reference');
$clip=['kind'=>'youtube','role'=>'other','state'=>'active','creator'=>'Example','caption'=>'Grass habit','orientation'=>'portrait'];
foreach(['https://youtu.be/abcdef12345?si=test','https://www.youtube.com/watch?list=1&v=abcdef12345','https://youtube.com/shorts/abcdef12345','abcdef12345'] as $url){
    $parsed=grassguideinput::media($clip+['video_link'=>$url,'audience'=>'everyone']);
    ggCheck($parsed['source_url']==='https://www.youtube.com/watch?v=abcdef12345' && $parsed['youtube_id']==='abcdef12345' && $parsed['audience']==='premium' && $parsed['licence']==='YouTube' && $parsed['orientation']==='portrait' && $parsed['caption']==='Grass habit','Single Premium video link');
}
foreach(['https://youtube.com.example/watch?v=abcdef12345','https://youtu.be/short',''] as $badLink)ggReject(fn()=>grassguideinput::media($clip+['video_link'=>$badLink]),'invalid_video');
ggReject(fn()=>grassguideinput::media(array_replace($clip,['orientation'=>'sideways','video_link'=>'abcdef12345'])),'invalid');
// Failure after the row update must roll back the row as well as its audit.
$before=$service->one($complete['id']);
$store->executeExactPrepared("CREATE TRIGGER grassguide_fail_audit BEFORE INSERT ON tbl_grassguide_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture'");
$failed=false; try {$input=$before; $input['description']='Must roll back'; $service->save($input['id'],$input);} catch(Throwable $e){$failed=true;}
$store->executeExactPrepared('DROP TRIGGER grassguide_fail_audit');
ggCheck($failed && $service->one($complete['id'])===$before,'Audit failure rolls back content');
ggCheck(count($service->export()['species'])===179,'Editorial export count');
ggCheck(count($service->history($complete['id']))>=5,'Audit history');
foreach([[[],'pending'],[['status'=>'unresolved'],'pending'],[['status'=>'unresolved','checked_at'=>'2027-01-01'],'unresolved'],[['version'=>'old'],'unresolved'],[['status'=>'accepted'],'accepted'],[['status'=>'accepted','regional_treatment'=>['note'=>'Local']],'regional']] as [$taxonomyCase,$expected]){
    ggCheck(grassguideservice::taxonStatus(['_taxonomy'=>$taxonomyCase])==='taxon_'.$expected,'Taxon filter '.$expected);
}
$_GET=['action'=>'index','origin'=>'origin_seed','q'=>'Eragrostis','taxon_filter'=>'taxon_unresolved'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
$c=new grassguide();$template=$c->dispatch();ob_start();$c->render($template);$filtered=ob_get_clean();
ggCheck(str_contains($filtered,'value="taxon_unresolved" selected>Unresolved')&&substr_count($filtered,'<article')===1&&str_contains($filtered,'heterostachya'),'Only unresolved seed name matches');
$_GET['taxon_filter']='taxon_accepted';
$c=new grassguide();$template=$c->dispatch();ob_start();$c->render($template);$filtered=ob_get_clean();
ggCheck(str_contains($filtered,'<article')&&str_contains($filtered,'Eragrostis')&&!str_contains($filtered,'heterostachya')&&!str_contains($filtered,'Andropogon'),'Accepted filter combines with search and origin');
// Controller origin/method checks exercise the real CSRF service.
$_GET=['action'=>'import']; $_POST=[]; $_SERVER['REQUEST_METHOD']='GET'; http_response_code(200);
$c=new grassguide(); $c->dispatch(); ggCheck(http_response_code()===405 && count($service->all())===179,'GET mutation denied');
$_POST=['csrf_token'=>'bad','seed_hash'=>$preview['sha256']]; $_SERVER['REQUEST_METHOD']='POST'; http_response_code(200);
$c=new grassguide(); $c->dispatch(); ggCheck(http_response_code()===403,'Bad CSRF denied');
$_GET=['action'=>'edit','id'=>$complete['id']]; $_POST=[]; $_SERVER['REQUEST_METHOD']='GET'; http_response_code(200);
$c=new grassguide(); $template=$c->dispatch(); ob_start();$c->render($template);$html=ob_get_clean();
ggCheck(!str_contains($html,'<script>alert(1)</script>') && str_contains($html,'&lt;script&gt;alert(1)&lt;/script&gt;'),'Output escaped');
ggCheck(!preg_match('/mod_grassguide_[a-z_]+/',$html),'All visible editor strings registered');
foreach(['youtube','image',''] as $kind){
    $_GET=['action'=>'media','species_id'=>$complete['id'],'kind'=>$kind];
    $c=new grassguide(); $template=$c->dispatch(); ob_start();$c->render($template);$formHtml=ob_get_clean();
    ggCheck(!preg_match('/mod_grassguide_[a-z_]+/',$formHtml),'All media form strings registered');
    ggCheck(str_contains($formHtml,'name="video_link"')===($kind==='youtube') && str_contains($formHtml,'name="source_url"')===($kind==='image'),'Separate media forms');
    if($kind==='youtube') ggCheck(str_contains($formHtml,'name="video_audience"')&&str_contains($formHtml,'Video caption shown in the app')&&str_contains($formHtml,'name="orientation"')&&!str_contains($formHtml,'name="licence"'),'Premium link needs no photo licence');
    if($kind==='') ggCheck(str_contains($formHtml,'Add YouTube video')&&str_contains($formHtml,'Link a photo'),'Legacy URL offers both paths');
}
$_GET=['action'=>'edit','id'=>$complete['id']];
$user->admin=false; http_response_code(200); $c=new grassguide(); ggCheck($c->dispatch()==='denied_tpl.php' && http_response_code()===403,'Controller denies revoked admin');
ggCheck($GLOBALS['objects']['helpcontent']->getTopic('administration')===null,'Help permission enforced');
$user->admin=true;
echo "PASS: 179-species import/replay, permissions, exact Unicode, stale saves, rename, review evidence, media ownership/licences/archive, transaction rollback, export, HTTP method/CSRF, escaping and Help.\n";

require __DIR__.'/enrichment.php';

require __DIR__."/rights.php";

require __DIR__.'/membership.php';

require __DIR__.'/contributors.php';

require __DIR__.'/contacts.php';

require __DIR__.'/photos.php';

require __DIR__.'/premium.php';

require __DIR__.'/image_review.php';
require __DIR__.'/batch_removal.php';
require __DIR__.'/premium_content.php';
require __DIR__.'/camera.php';
require __DIR__.'/sightings.php';
require __DIR__.'/checklist_migration.php';
require __DIR__.'/botanical.php';
require __DIR__.'/copyright.php';
require __DIR__.'/representative.php';

require __DIR__.'/taxonomy.php';

require __DIR__.'/play_billing.php';
require __DIR__.'/media_view.php';
require __DIR__.'/name_fallback.php';

require __DIR__.'/app_messages.php';

require __DIR__.'/commons.php';

require __DIR__.'/clues.php';
$regionalId=bin2hex(random_bytes(16));
$regionalInput=['revision'=>0,'genus'=>'Merxmuellera','epithet'=>'drakensbergensis','state'=>'draft','taxonomy_review'=>'pending','ecology_review'=>'pending','regions_form'=>'1'];
ggReject(fn()=>$service->save($regionalId,$regionalInput),'region_required');
ggReject(fn()=>$service->save($regionalId,['regions'=>['unknown']]+$regionalInput),'invalid');
ggReject(fn()=>$service->save($regionalId,['previous_accepted_name'=>'Invalid']+$regionalInput),'invalid_previous_name');
$regional=$service->save($regionalId,['previous_accepted_name'=>'Oldgenus  fixture','regions'=>['escarpment']]+$regionalInput);
ggCheck(grassguideproviders::names($regional)===['Merxmuellera drakensbergensis','Oldgenus fixture'],'Previous name available before Kew');
ggCheck(count(grassguideproviders::names(['_taxonomy'=>['regional_treatment'=>true]]+$regional))===1,'Regional names protected');
ggCheck($regional['regions']===['escarpment'],'Escarpment on first save');
$regional=$service->save($regionalId,['revision'=>$regional['revision']]+array_diff_key($regionalInput,['regions_form'=>1]));
ggCheck($regional['regions']===['escarpment'],'Old editor retains region');
$regional=$service->save($regionalId,['regions'=>['lowveld','escarpment']]+$regional);
foreach([false,true] as $paid){
    $export=array_column($rights->appExport($paid?'commercial':'noncommercial',$paid)['species'],null,'id');
    ggCheck($export[$regionalId]['regions']===['lowveld','escarpment']&&$export[$active[0]['id']]['regions']===['lowveld'],'Both regions and legacy Lowveld exported');
}
echo "PASS regional assignments and both editions.\n";
$lookup=$GLOBALS["objects"]["grassguideproviders"]->fetch("grassbase",["scientific_name"=>"Adenochloa ecklonii"]);
ggCheck($lookup["matched"]&&$lookup["identifier"]==="Panicum ecklonii"&&!empty($lookup["fields"]["key_features"]),"GrassBase synonym data for Adenochloa ecklonii");
ob_end_flush();
