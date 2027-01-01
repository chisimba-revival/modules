<?php
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
$r=$this->getObject('grassguiderenderer','grassguide'); $s=$this->getObject('grassguideservice','grassguide');
$e=[$r,'escape']; $t=fn($key)=>$e($r->text($key));
$d=$grassInput ?? $grassRecord ?? [];
$hidden=fn($key,$value)=>'<input type="hidden" name="'.$e($key).'" value="'.$e($value).'">';
$originKey=fn($row)=>empty($row['source_key'])?'origin_manual':'origin_seed';
$originBadge=function($row)use($originKey,$t){
    $key=$originKey($row);
    $icon=$this->getObject('iconservice','ui')->render($key==='origin_manual'?'plus':'list',['decorative'=>true]);
    return '<small class="chisimba-cluster">'.$icon.$t($key).'</small>';
};
$regionFields=function()use($d,$t,$hidden){
    $selected=$d['regions']??(isset($d['regions_form'])?[]:['lowveld']);
    $html='<fieldset class="chisimba-form-card chisimba-form-card--wide"><legend>'.$t('guide_regions').'</legend>'.$hidden('regions_form','1');
    foreach(['lowveld','escarpment'] as $region){
        $checked=is_array($selected)&&in_array($region,$selected,true);
        $html.='<div><label><input type="checkbox" name="regions[]" value="'.$region.'"'.($checked?' checked':'').'> '.$t('region_'.$region).'</label></div>';
    }
    return $html.'<p>'.$t('guide_regions_help').'</p></fieldset>';
};
$start=function($action,$id,$revision) use($hidden,$grassCsrf,$e) {
    return '<form class="chisimba-form chisimba-flow" method="post" enctype="multipart/form-data" data-grass-form action="'.$e($this->uri(['action'=>$action],'grassguide')).'">'.$hidden('id',$id).$hidden('revision',$revision).$hidden('csrf_token',$grassCsrf).'<p data-save-status role="status" aria-live="polite"></p>';
};
echo '<div class="chisimba-publishing-layout"><main class="chisimba-flow"><header><h1>'.$t('title').'</h1><p>'.$t('intro').'</p><nav class="chisimba-form-actions chisimba-form-actions--equal" aria-label="'.$t('navigation').'">';
echo $r->link('catalogue','list',['action'=>'index']).$r->link('setup','settings',['action'=>'setup']).$r->link('rights','shield',['action'=>'rights']).$r->link('photo_report','image',['action'=>'photoreport']).$r->link('new_species','plus',['action'=>'edit']).$r->link('premium_access','check',['action'=>'premium']).$r->link('observations','list',['action'=>'observations']).$r->link('clues','list',['action'=>'clues']).$r->link('app_messages','mail',['action'=>'messages']);
echo $this->getObject('contextualhelp','help')->show('grassguide','administration',true).'</nav></header>';
if ($grassError!=='') echo '<p role="alert">'.$t($grassError).'</p>';
if ($grassQueued) echo '<p role="status" data-grass-notice>'.$t('permission_queued').'</p>';
if ($grassSaved) echo '<p role="status" data-grass-notice>'.$t('saved').'</p>';
$viewControl=function($media)use($e,$t){
    if($media['kind']!=='image')return '';
    $html='<div class="chisimba-form-field" data-media-view hidden data-id="'.$e($media['id']).'" data-species="'.$e($media['species_id']).'" data-revision="'.$e($media['revision']).'" data-url="'.$e($this->uri(['action'=>'savemediaview'],'grassguide')).'"><label for="view-'.$e($media['id']).'">'.$t('role').'</label><select id="view-'.$e($media['id']).'" aria-describedby="view-status-'.$e($media['id']).'">';
    foreach(grassguideinput::ROLES as $role)$html.='<option value="'.$e($role).'"'.($role===$media['role']?' selected':'').'>'.$t($role).'</option>';
    return $html.'</select><p id="view-status-'.$e($media['id']).'" data-view-status role="status" aria-live="polite">'.$t('view_autosave').'</p><button type="button" data-view-retry hidden>'.$t('view_retry').'</button></div>';
};
$photoNav=['photo_scope'=>$grassPhotoScope?:'mine'];
if(in_array($grassView,['clue','clues'],true)) { include __DIR__.'/clues_tpl.php';
} elseif(in_array($grassView,['publication','rights','contributors','rightstask'],true)) { include __DIR__.'/rights_tpl.php';
} elseif ($grassView==='photoreport') { include __DIR__.'/photoreport_tpl.php';
} elseif ($grassView==='messages') { include __DIR__.'/messages_tpl.php';
} elseif ($grassView==='observations') { include __DIR__.'/observations_tpl.php';
} elseif ($grassView==='projects') { include __DIR__.'/projects_tpl.php';
} elseif ($grassView==='premium') { include __DIR__.'/premium_tpl.php';
} elseif ($grassView==='photos') { include __DIR__.'/photos_tpl.php';
} elseif ($grassView==='index') {
    $all=$s->all(); $query=$this->getParam('q',''); $query=is_string($query)?mb_substr(trim($query),0,200):'';
    $filter=$this->getParam('state','active'); $filter=is_string($filter)?$filter:'';
    $origin=$this->getParam('origin','');
    if(!in_array($origin,['origin_seed','origin_manual'],true))$origin='';
    $taxonOptions=['taxon_accepted','taxon_unresolved','taxon_pending','taxon_regional'];
    $taxon=$this->getParam('taxon_filter','');
    if(!in_array($taxon,$taxonOptions,true))$taxon='';
    $rows=array_filter($all,fn($row)=>($taxon==='' || grassguideservice::taxonStatus($row)===$taxon)
        && ($origin==='' || $originKey($row)===$origin) && ($filter==='' || ($filter==='active'?$row['state']!=='archived':$row['state']===$filter)) && ($query==='' || mb_stripos(implode(' ',[$row['scientific_name'],$row['common_name'],$row['other_names'],$row['synonyms']]),$query)!==false));
    echo '<form class="chisimba-form chisimba-form-actions" method="get" action="'.$e($this->uri([],'grassguide')).'">'.$hidden('module','grassguide').$r->field('q',['q'=>$query],200).$r->select('state',['state'=>$filter],['active','draft','reviewed','archived'],true,false,'all_states').$r->select('origin',['origin'=>$origin],['origin_seed','origin_manual'],true,false,'origin_all').$r->select('taxon_filter',['taxon_filter'=>$taxon],$taxonOptions,true,false,'taxon_all').$r->button('search','search').'</form>';
    echo '<p>'.sprintf($t('count'),count($rows),count($all)).'</p>';
    if($this->getObject('grassguidestore','grassguide')->checkedSpeciesIds($s->actor()) && $this->getObject('grassguidepremium','grassguide')->entitlement($s->actor())['premium']){
        echo '<div class="chisimba-form-actions">'.$r->link('my_checklist','download',['action'=>'mychecklist']).$r->link('my_projects','list',['action'=>'projects']).'</div>';
    }
    if (!$all) echo '<p>'.$t('empty').'</p>';
    echo '<div class="chisimba-story-grid">';
    $thumbnails=$s->catalogueImages($rows);
    foreach ($rows as $row) {
        $thumbnail=$thumbnails[$row['id']];$photo=$thumbnail['image'];
        $label=sprintf($r->text('inat_species_link'),$row['scientific_name']);
        $preview='<a href="'.$e($thumbnail['url']).'" target="_blank" rel="noopener noreferrer" aria-label="'.$e($label).'" title="'.$e($label).'">'.($photo?'<img src="'.$e($photo['image_url']).'" width="64" loading="lazy" alt="'.$e($row['scientific_name']).'" referrerpolicy="no-referrer">':$this->getObject('iconservice','ui')->render('image',['decorative'=>true]).'<span>'.$t('missing_photo').'</span>').'</a>';
        echo '<article class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><div class="chisimba-cluster">'.$preview.'<h2>'.$r->botanical($row['scientific_name']).'</h2>'.$originBadge($row).'</div><p>'.$e($row['common_name']).'</p><p>'.$t($row['state']).' · '.$e($row['ecological_status']).'</p><div class="chisimba-cluster">'.$r->link('edit','pencil',['action'=>'edit','id'=>$row['id']]).$r->link($row['state']==='archived'?'restore_species':'remove_species',$row['state']==='archived'?'rotate-ccw':'archive',['action'=>'membership','id'=>$row['id']]).'</div></article>';
    }
    echo '</div>';
} elseif ($grassView==='setup') {
    $preview=$s->seedPreview(); $all=$s->all();
    $pending=count(array_filter($all,fn($row)=>$row['taxonomy_review']!=='reviewed'));
    $traits=count(array_filter($all,fn($row)=>empty($row['heads'])));
    $reviewed=count(array_filter($all,fn($row)=>$row['state']==='reviewed'));
    echo '<section class="chisimba-form-card chisimba-form-card--wide"><h2>'.$t('setup').'</h2><p>'.sprintf($t('seed_summary'),$preview['total'],count($preview['missing'])).'</p><p>'.$t('seed_notice').'</p>';
    echo '<details><summary>'.$t('preview_names').'</summary><ul>'; foreach ($preview['missing'] as $name) echo '<li>'.$r->botanical($name).'</li>'; echo '</ul></details>';
    echo $start('import','',0).$hidden('seed_hash',$preview['sha256']).$r->button('import','download').'</form></section>';
    echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('enrichment').'</h2><p>'.$t('enrichment_help').'</p>';
    echo $start('enrich','',0).$r->button('enrich','download').'</form>';
    echo '<p>'.sprintf($t('source_coverage'),...array_map(fn($key)=>count(array_filter($all,fn($row)=>!empty($row[$key]))),['description','diagnostic','habitat','powo_id'])).'</p>';
    echo '<table><caption>'.$t('enrichment_progress').'</caption><thead><tr><th>'.$t('provider').'</th><th>'.$t('state').'</th><th>'.$t('jobs').'</th></tr></thead><tbody>';
    foreach($s->enrichmentJobs() as $job) echo '<tr><td>'.$e($job['provider']).'</td><td>'.$t('job_'.$job['status']).'</td><td>'.$e($job['total']).'</td></tr>';
    echo '</tbody></table>';
    foreach($s->enrichmentErrors() as $problem)echo '<p role="status">'.$e($problem['provider']).': '.$e($problem['last_error']).' ('.$e($problem['total']).') — '.$t('next_attempt').' '.$e($problem['next_attempt']).' UTC</p>';
    echo $r->link('refresh_status','refresh-cw',['action'=>'setup']).'</section>';
    echo '<section class="chisimba-form-card chisimba-form-card--wide"><h2>'.$t('readiness').'</h2><ul><li>'.sprintf($t('pending_taxonomy'),$pending).'</li><li>'.sprintf($t('missing_traits'),$traits).'</li><li>'.sprintf($t('reviewed_count'),$reviewed).'</li></ul><p>'.$t('setup_scope').'</p>'.$r->link('export','download',['action'=>'export']).'<p>'.$t('export_notice').'</p></section>';
} elseif ($grassView==='membership') {
    $removing=$grassRecord['state']!=='archived';
    echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t($removing?'remove_species':'restore_species').' — '.$r->botanical($grassRecord['scientific_name']).'</h2><p>'.$t($removing?'remove_help':'restore_help').'</p>';
    // Keep the submitted revision on errors; a stale confirmation must be reopened.
    echo $start('setmembership',$grassId,$grassInput['revision'] ?? $grassRecord['revision']).$hidden('operation',$grassInput['operation'] ?? ($removing?'remove':'restore')).'<div class="chisimba-form-actions">'.$r->button($removing?'confirm_remove':'confirm_restore',$removing?'archive':'rotate-ccw').$r->link('cancel','arrow-left',['action'=>'index']).'</div></form></section>';
} elseif ($grassView==='edit' && !$grassRecord) {
    echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('new_species').'</h2><p>'.$t('add_help').'</p>'.$start('save',$grassId,0);
    foreach (['state'=>'draft','taxonomy_review'=>'pending','ecology_review'=>'pending'] as $key=>$value) echo $hidden($key,$value);
    echo '<div class="chisimba-form-grid">';
    foreach (['genus'=>100,'epithet'=>100,'common_name'=>200,'previous_accepted_name'=>201] as $key=>$max) echo $r->field($key,$d,$max,in_array($key,['genus','epithet'],true));
    echo '</div>'.$regionFields().'<div class="chisimba-form-actions">'.$r->button('add_species','plus').$r->link('cancel','arrow-left',['action'=>'index']).'</div></form></section>';
} elseif ($grassView==='edit') {
    $d=array_merge(['state'=>'draft','taxonomy_review'=>'pending','ecology_review'=>'pending','heads'=>[]],$d);
    echo '<h2>'.$t('edit').' — '.$r->botanical($grassRecord['scientific_name']).'</h2>'.$originBadge($grassRecord);
    if($grassRecord)echo '<div class="chisimba-form-actions">'.($grassRecord['state']==='archived'?'':$r->link('upload_photos','upload',['action'=>'photos','id'=>$grassId]+$photoNav)).$r->link('photo_mine','image',['action'=>'photoreport','species_id'=>$grassId]+$photoNav).'</div>';
    $taxonomy=$grassRecord['_taxonomy']??[];
    $taxonStatus=grassguideservice::taxonStatus($grassRecord??[]);
    if(!empty($d['_merged_into']))echo '<p class="chisimba-notice">'.$t('merged_name').' '.$r->link('edit','pencil',['action'=>'edit','id'=>$d['_merged_into']]).'</p>';
    elseif($taxonStatus==='taxon_regional'){echo '<p class="chisimba-notice">'.$r->botanical($taxonomy['regional_treatment']['note']).'</p>';}
    elseif($taxonStatus!=='taxon_accepted'){
        $checked=$taxonStatus==='taxon_unresolved';
        echo '<p class="chisimba-notice" role="status">'.$t($checked?'unresolved_name':'name_check_pending').'</p>';
    }
    if($grassRecord) {
        echo '<details><summary>'.$t('enrichment_progress').'</summary><ul>';
        foreach($s->enrichmentJobs($grassId) as $job)echo '<li>'.$e($job['provider']).' — '.$t('job_'.$job['status']).' · '.$e($job['updated_at']).' UTC'.($job['last_error']!==''?' · '.$e($job['last_error']):'').'</li>';
        echo '</ul><p>'.$t('enrichment_help').'</p></details>';
    }
    $saveActions=fn()=>'<div class="chisimba-form-actions">'.$r->button('save_changes','save').'<span data-save-status role="status" aria-live="polite"></span></div>';
    echo $start('save',$grassId,$d['revision'] ?? 0).'<p>'.$t('save_species_help').'</p>'.$saveActions();
    echo '<div class="chisimba-publishing-layout"><div class="chisimba-flow"><fieldset class="chisimba-form-card chisimba-form-card--wide"><legend>'.$t('identity').'</legend><div class="chisimba-form-grid">';
    foreach (['genus'=>100,'epithet'=>100,'authority'=>250,'common_name'=>200,'previous_accepted_name'=>201] as $key=>$max) echo $r->field($key,$d,$max,in_array($key,['genus','epithet'],true));
    echo '</div>'.$regionFields().$r->field('other_names',$d,1500,false,true).$r->field('synonyms',$d,3000,false,true).'<p>'.$t('names_help').'</p>'.$saveActions().'</fieldset>';
    echo '<fieldset class="chisimba-form-card chisimba-form-card--wide"><legend>'.$t('identification').'</legend>';
    echo $r->field('expert_guidance',$d,2000,false,true).'<p>'.$t('expert_guidance_help').'</p>';
    foreach (['key_features'=>2000,'diagnostic'=>12000,'description'=>12000,'similar'=>6000,'habitat'=>6000] as $key=>$max) echo $r->field($key,$d,$max,false,true);
    echo '<fieldset><legend>'.$t('heads').'</legend>';
    foreach (grassguideinput::HEADS as $value) echo '<label class="chisimba-choice"><input type="checkbox" name="heads[]" value="'.$value.'"'.(is_array($d['heads'] ?? null) && in_array($value,$d['heads'],true)?' checked':'').'> '.$t($value).'</label>';
    echo '</fieldset>'.$r->select('awns',$d,['present','absent','variable']).$r->field('trait_source',$d,3000,false,true).'<p>'.$t('traits_help').'</p>'.$saveActions().'</fieldset>';
    echo '<fieldset class="chisimba-form-card chisimba-form-card--wide"><legend>'.$t('ecology').'</legend><div class="chisimba-form-grid">'.$r->select('escape_category',$d,['agricultural'],true,false,'untagged').$r->select('ecological_status',$d,grassguideinput::ECOLOGY,true,true).$r->select('life_cycle',$d,grassguideinput::LIFE,true,true).$r->select('grazing_value',$d,grassguideinput::GRAZING,true,true).$r->field('succession',$d,120).'</div>'.$r->field('ecology_source',$d,3000,false,true).$r->select('ecology_review',$d,['pending','reviewed'],false).'<p>'.$t('ecology_help').'</p>'.$saveActions().'</fieldset>';
    echo '<fieldset class="chisimba-form-card chisimba-form-card--wide"><legend>'.$t('taxonomy').'</legend>'.$r->field('powo_id',$d,200).$r->field('taxonomy_checked',$d,10).$r->field('taxonomy_source',$d,3000,false,true).$r->select('taxonomy_review',$d,['reported','pending','reviewed'],false).'<p>'.$t('taxonomy_help').'</p>'.$saveActions().'</fieldset></div>';
    $coverHtml='<div class="chisimba-form-field"><label for="gg-representative">'.$t('representative_image').'</label><select id="gg-representative" name="representative_image" data-representative-image><option value="">'.$t('representative_auto').'</option>';
    $coverFound=false;
    foreach($s->mediaFor($grassId) as $photo)if($photo['kind']==='image'&&$photo['state']==='active'){
        $selected=$photo['id']===($d['representative_image']??'');$coverFound=$coverFound||$selected;
        $coverHtml.='<option value="'.$e($photo['id']).'" data-image-url="'.$e($photo['image_url']).'"'.($selected?' selected':'').'>'.$e(($photo['caption']?:$r->text($photo['role'])).' — '.$photo['creator']).'</option>';
    }
    if(!$coverFound&&!empty($d['representative_image']))$coverHtml.='<option value="'.$e($d['representative_image']).'" selected>'.$t('representative_unavailable').'</option>';
    $coverHtml.='</select><p>'.$t('representative_help').'</p><img data-representative-preview hidden alt="'.$t('representative_image').'" width="240" referrerpolicy="no-referrer"></div>';
    echo '<aside class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('review').'</h2>'.$coverHtml.$r->select('state',$d,['draft','reviewed','archived'],false).$r->field('editor_notes',$d,6000,false,true).'<p>'.$t('review_help').'</p>'.$saveActions().'</aside></div>'.$saveActions().'</form>';
    if ($grassRecord) {
        echo '<p>'.$t($grassRecord['state']==='archived'?'removed_notice':'membership_help').'</p><div class="chisimba-form-actions">'.$r->link($grassRecord['state']==='archived'?'restore_species':'remove_species',$grassRecord['state']==='archived'?'rotate-ccw':'archive',['action'=>'membership','id'=>$grassId]).'</div>';
        echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('upload_photos').'</h2><p>'.$t('upload_entry_help').'</p><div class="chisimba-form-actions">'.$r->link('upload_photos','upload',['action'=>'photos','id'=>$grassId]).'</div></section>';
        echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('add_media').'</h2><p>'.$t('media_intro').'</p><div class="chisimba-form-actions">'.$r->link('add_media','link',['action'=>'media','species_id'=>$grassId,'kind'=>'image']).'</div></section>';
        echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('add_video').'</h2><p>'.$t('video_help').'</p><div class="chisimba-form-actions">'.$r->link('add_video','link',['action'=>'media','species_id'=>$grassId,'kind'=>'youtube']).'</div></section>';
        echo '<section id="grassguide-media" class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('existing_media').'</h2><p>'.$t('existing_media_help').'</p>'.$start('removemediabatch',$grassId,0).'<p>'.$t('batch_remove_help').'</p><div class="chisimba-form-actions"><button type="button" data-media-all hidden>'.$t('select_all_images').'</button><button type="button" data-media-none hidden>'.$t('clear_selection').'</button></div><div class="chisimba-story-grid">';
        foreach ($s->mediaFor($grassId) as $media) echo '<article class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--anchored">'.($media['kind']==='image'&&$media['state']!=='excluded'?'<label class="chisimba-choice"><input type="checkbox" name="selected[]" value="'.$e($media['id'].':'.$media['revision']).'"'.(in_array($media['id'].':'.$media['revision'],is_array($grassBatchInput['selected']??null)?$grassBatchInput['selected']:[],true)?' checked':'').'> '.$t('select_image').'</label>':'').($media['kind']==='image'?'<img src="'.$e($media['image_url']).'" alt="'.$e($media['alt_text']).'" width="320" loading="lazy" referrerpolicy="no-referrer">':'').'<h3 data-view-heading>'.($media['kind']==='youtube'?$t('youtube').' · '.$t($media['video_audience']??'premium').' · '.$t(($media['orientation']??'')?:'unknown'):$t($media['role'])).'</h3>'.$viewControl($media).'<p>'.$r->botanical($media['caption']).'</p><p>'.$e($media['creator']).' · '.$e($r->licenceLabel($media['licence'])).' · '.$t($media['state']).(grassguideproviders::photoId($media)!==''?' · '.$t('grade_'.($media['_inat']['quality_grade']??'unavailable')):'').'</p><footer class="chisimba-form-card__footer chisimba-stack">'.$r->link('edit','pencil',['action'=>'media','id'=>$media['id']]).($media['kind']==='image'?$r->link('flag_image','flag',['action'=>'media','id'=>$media['id'],'flag'=>'1']):'').$r->link('rights','shield',['action'=>'rightstask','target'=>'media:'.$media['id']]).'</footer></article>';
        echo '</div><div class="chisimba-form-actions">'.$r->button('remove_selected_images','trash-2').'</div></form></section><details><summary>'.$t('history').'</summary><ul>';
        foreach ($s->history($grassId) as $event) echo '<li>'.$e($event['created_at']).' UTC · '.$t($event['action']).' · '.$e($event['actor']).'</li>';
        echo '</ul></details>';
    } else echo '<p>'.$t('save_before_media').'</p>';
} elseif ($grassView==='media') {
    $kind=$grassRecord['kind']??$grassInput['kind']??$this->getParam('kind');
    $video=$kind==='youtube';
    $d=array_merge(['role'=>$video?'other':'inflorescence','state'=>'active','licence'=>''],$d);
    $parent=$s->one($grassSpecies);
    if($this->getParam('flag')==='1'&&!$grassInput)$d['state']='excluded';
    if(isset($grassRecord['_inat']))echo '<p>'.$t('observation_grade').': '.$t('grade_'.$grassRecord['_inat']['quality_grade']).'</p>';
    foreach($grassRecord['_inat']['observations']??[] as $observation)echo '<p><a href="https://www.inaturalist.org/observations/'.$e($observation['id']).'" target="_blank" rel="noopener noreferrer">'.$t('open_observation').' · '.$t('grade_'.$observation['quality_grade']).'</a></p>';
    echo '<h2>'.$t('media').' — '.$r->botanical($parent['scientific_name']).'</h2>'.$r->link('back_species','arrow-left',['action'=>'edit','id'=>$grassSpecies]);
    if($grassPhotoScope!=='')echo $r->link('photo_manage','arrow-left',['action'=>'photoreport','species_id'=>$grassSpecies]+$photoNav);
    if(!$grassRecord && !$grassInput && !in_array($kind,['image','youtube'],true)){
        echo '<div class="chisimba-form-actions">'.$r->link('add_video','link',['action'=>'media','species_id'=>$grassSpecies,'kind'=>'youtube']).$r->link('add_media','image',['action'=>'media','species_id'=>$grassSpecies,'kind'=>'image']).$r->link('upload_photos','upload',['action'=>'photos','id'=>$grassSpecies]).'</div>';
    } else {
        echo $start('savemedia',$grassId,$d['revision'] ?? 0).$hidden('species_id',$grassSpecies).($grassPhotoScope!==''?$hidden('photo_scope',$grassPhotoScope):'').$hidden('kind',$video?'youtube':'image');
        if($video){
            $d['video_link']??=empty($d['youtube_id'])?'':'https://www.youtube.com/watch?v='.$d['youtube_id'];
            echo '<fieldset class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><legend>'.$t('youtube').'</legend><strong>'.$t('video_help').'</strong>';
            echo $r->select('video_audience',$d+['video_audience'=>'premium'],['everyone','premium'],false);
            echo $hidden('role',$d['role']).$hidden('alt_text',$d['alt_text']??'').$hidden('rights_note',$d['rights_note']??'');
            echo $r->field('video_link',$d,1500,true).'<small>'.$t('video_hint').'</small>'.$r->field('caption',$d,1000,false,false,'video_caption').$r->field('creator',$d,300,true,false,'video_creator').$r->select('orientation',$d,['landscape','portrait','square']);
            if($grassRecord) echo $r->select('state',$d,['active','archived','excluded'],false).$r->field('exclusion_reason',$d,1000,false,true,'video_exclusion_reason');
            else echo $hidden('state','active');
            echo '<div class="chisimba-form-actions">'.$r->button('save_video','save').'</div></fieldset></form>';
        } else {
        echo '<fieldset class="chisimba-form-card chisimba-form-card--wide"><legend>'.$t('image').'</legend><p>'.$t('media_intro').'</p>';
    echo '<div class="chisimba-form-grid">'.'<p>'.$t('audience_help').'</p>'.$r->select('audience',$d+['audience'=>'everyone'],['everyone','premium'],false).$r->select('role',$d,grassguideinput::ROLES,false).'</div>';
    foreach (['source_url'=>1500,'image_url'=>1500,'caption'=>1000,'alt_text'=>1000,'creator'=>300] as $key=>$max) echo $r->field($key,$d,$max,in_array($key,['source_url','creator'],true));
    echo $r->select('licence',$d,array_diff(grassguideinput::LICENCES,['YouTube']),true,true).'<fieldset data-copyright-permission><legend>'.$t('copyright_permission').'</legend><p>'.$t('copyright_help').'</p><label class="chisimba-choice"><input type="checkbox" name="copyright_confirm" value="1"'.(($d['copyright_confirm']??'')==='1'?' checked':'').'> '.$t('copyright_confirm').'</label>'.$r->field('copyright_evidence',$d,4000,false,true).'</fieldset>'.$r->field('rights_note',$d,3000,false,true).$r->select('state',$d,['active','archived','excluded'],false).$r->field('exclusion_reason',$d,1000,false,true).'<p>'.$t('exclusion_help').'</p>'.'<p>'.$t('licence_help').'</p><div class="chisimba-form-actions">'.$r->button('save','save').'</div></fieldset></form>';
        }
    }
    if ($grassRecord && $grassRecord['kind']==='image') echo '<figure><img src="'.$e($grassRecord['image_url']).'" alt="'.$e($grassRecord['alt_text']).'" width="480" loading="lazy" referrerpolicy="no-referrer"><figcaption>'.$r->botanical($grassRecord['caption']).' — '.$e($grassRecord['creator']).' ('.$e($r->licenceLabel($grassRecord['licence'])).')</figcaption></figure>';
    if ($grassRecord && !$video) echo '<p><a target="_blank" rel="noopener noreferrer" href="'.$e($grassRecord['source_url']).'">'.$t('open_source').'</a></p>';
    if ($grassRecord && $grassRecord['kind']==='youtube') echo '<p><a target="_blank" rel="noopener noreferrer" href="https://www.youtube.com/watch?v='.$e($grassRecord['youtube_id']).'">'.$t('watch_video').'</a></p>';
}
echo '</main><aside class="chisimba-structural-sidebar chisimba-publishing-sidebar" aria-label="'.$t('admin_navigation').'">'.$this->getObject('postloginmenu','toolbar')->show().'</aside></div><div id="grassguide-labels" hidden data-photo-too-many="'.$t('photo_too_many').'" data-photo-too-large="'.$t('photo_too_large').'" data-photo-batch-large="'.$t('photo_batch_large').'" data-photo-caption-mismatch="'.$t('photo_caption_mismatch').'" data-photo-unreadable="'.$t('photo_unreadable').'" data-view-saved="'.$t('view_saved').'" data-save-contact-first="'.$t('preview_saved_notice').'" data-upload-busy="'.$t('upload_busy').'" data-photo-selected="'.$t('photo_selected').'" data-upload-invalid="'.$t('upload_invalid').'" data-unsaved="'.$t('unsaved_changes').'" data-saving="'.$t('saving').'" data-failed="'.$t('network_failed').'" data-saved="'.$t('saved').'"></div>';
echo $this->getJavaScriptFile('admin.js','grassguide');
