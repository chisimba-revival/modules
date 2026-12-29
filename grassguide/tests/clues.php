<?php
$active=array_values(array_filter($service->all(),fn($r)=>$r['state']!=='archived'));
$input=['revision'=>0,'clue_title'=>'A clue','clue_body'=>'Field text','byline'=>'Guest','clue_state'=>'published','species_ids'=>[$active[0]['id'],$active[1]['id']]];
$ids=array_map(fn($v)=>md5('clue'.$v),range(1,4));
$user->admin=false;
ggReject(fn()=>$service->saveClue($ids[0],$input),'forbidden');
$user->admin=true;
ggReject(fn()=>$service->saveClue($ids[0],['species_ids'=>[]]+$input),'clue_species_required');
$service->saveClue($ids[0],['clue_state'=>'draft']+$input);
foreach([1,2,3] as $n)$service->saveClue($ids[$n],['clue_body'=>'Article '.$n]+$input);
$public=$rights->appExport()['clues'];
ggCheck(array_column($public,'id')===[$ids[2],$ids[1]] && count($public[0]['species_ids'])===2,'Only first two published articles are free');
ggCheck(count($rights->appExport('commercial',true)['clues'])===3,'Premium gets full published history');
ggReject(fn()=>$service->saveClue($ids[1],$input),'conflict');
$service->saveClue($ids[1],['revision'=>1,'clue_state'=>'withdrawn']+$input);
ggCheck(array_column($rights->appExport()['clues'],'id')===[$ids[2]],'No paid article promoted on withdrawal');
$service->saveClue($ids[1],['revision'=>2]+$input);
ggCheck(array_column($rights->appExport()['clues'],'id')===[$ids[2],$ids[1]],'Original publication order retained');
echo "PASS Clues access, links, editorial status and permanent first two.\n";
