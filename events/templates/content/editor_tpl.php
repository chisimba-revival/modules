<?php require __DIR__.'/common.php'; $r=$eventRecord; $values=isset($r['details'])?array_merge($r,$eventService->details($r)):$r; if(is_array($values['gallery']??null)) $values['gallery']=implode("\n",$values['gallery']); ?>
<?php require __DIR__.'/organisernav_tpl.php'; ?>
<header class="chisimba-page-heading"><div><p class="chisimba-eyebrow"><?=$t('event_setup')?></p><h1><?=$t(empty($r['id'])?'new_event':'edit_event')?></h1><p><?=$t('editor_intro')?></p></div>
<?=$this->getObject('contextualhelp','help')->show('events','organising',true)?></header>
<form class="chisimba-form chisimba-form--wide" data-event-editor method="post" action="<?=$url('saveevent')?>">
<?php $csrf(); $hidden('id',$r['id']??''); $hidden('create_id',$r['create_id']??bin2hex(random_bytes(16))); $hidden('revision',$r['revision']??0); ?>
<button type="submit" hidden tabindex="-1" aria-hidden="true"><?=$icon('save')?> <?=$t(($r['status']??'draft')==='draft'?'save_draft':'save_details')?></button>
<div class="chisimba-publishing-layout">
<div class="chisimba-composition-editor">
<section id="event-story" class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact">
<header class="chisimba-form-card__header"><h2><?=$t('story_heading')?></h2><p><?=$t('story_hint')?></p></header>
<?php $field('title',$values['title']??'','text',true,3,'title_hint'); ?><?php foreach(['summary','description'] as $richField): $richEditor=$this->newObject('htmlarea','htmlelements'); $richEditor->name=$richField; $richEditor->cssId=$richField; $richEditor->width='100%'; $richEditor->height=$richField==='summary'?'200px':'350px'; $richEditor->setContent(isset($r['details'])?$eventService->formatted($r,$richField):($values[$richField]??'')); ?><div class="chisimba-form-field"><label for="<?=$esc($richField)?>"><?=$t($richField)?> (<?=$t('required')?>)</label><?=$richEditor->show()?><small class="chisimba-field-help"><?=$t($richField.'_hint')?></small></div><?php endforeach;  ?>
</section>
<section class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact"><h2><?=$t('participants_pricing')?></h2><p><?=$t('defaults_pricing_hint')?></p><?php $pricingPrefix='default_'; $pricingValues=$values; require __DIR__.'/pricing_tpl.php'; ?></section>
<section id="event-images" class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact">
<h2><?=$t('images_heading')?></h2><p><?=$t('event_image_hint')?></p>
<img class="chisimba-featured-image-preview" data-event-image-preview<?=empty($values['image_url'])?' hidden':' src="'.$esc($values['image_url']).'"'?> alt="<?=$esc($values['image_alt']??'')?>">
<?php $fieldPrefix='comp_'; $field('image_url',$values['image_url']??'','url'); $fieldPrefix=''; ?>
<div class="chisimba-form-actions chisimba-form-actions--equal"><button type="button" class="button chisimba-button-secondary" data-composition-media="comp_image_url"><?=$this->getObject('iconservice','ui')->render('image',['decorative'=>true])?> <?=$t('choose_image')?></button><button type="button" class="button chisimba-button-secondary" data-event-image-clear><?=$icon('image-minus')?> <?=$t('remove_image')?></button></div>
<?php $field('image_alt',$values['image_alt']??'','text',false,3,'image_alt_hint'); ?>
<details class="chisimba-form-disclosure"><summary><?=$t('more_photos')?></summary><?php $field('gallery',$values['gallery']??'','textarea',false,3); ?></details>
</section>
<?php $picker=html_entity_decode($this->uri(['action'=>'filepicker'],'filemanager'),ENT_QUOTES,'UTF-8'); $this->appendArrayVar('headerParams','<script>window.ChisimbaCompositionPicker='.json_encode($picker,JSON_HEX_TAG|JSON_HEX_AMP).';</script><script defer src="'.$esc($this->getResourceUri('composition.js','contentblocks')).'"></script>'); ?>
<section id="event-host" class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact"><h2><?=$t('host_area_heading')?></h2><p><?=$t('host_area_hint')?></p>
<fieldset class="chisimba-form-field"><legend><?=$t('host')?></legend>
<div class="chisimba-form-field"><label for="host_reference"><?=$t('host_reference')?></label><select id="host_reference" name="host_reference"><option value=""><?=$t('choose_host')?></option>
<?php foreach($this->getObject('hostservice','host-service')->choices() as $host): ?><option value="<?=$esc($host['id'])?>"<?=($values['host_reference']??'')===$host['id']?' selected':''?>><?=$esc($host['name'])?></option><?php endforeach; ?></select></div>
<?php if(!empty($values['host'])||!empty($values['host_user_id'])): $field('host',$values['host']??''); $hidden('host_user_id',$values['host_user_id']??''); ?><p><?=$t('legacy_host_hint')?></p><?php endif; ?>
<details class="chisimba-form-disclosure"<?=empty($values['host_reference'])||!empty($values['host_name'])?' open':''?>><summary class="button chisimba-button-secondary"><?=$icon('user-plus')?> <?=$t('new_host')?></summary>
<p><?=$t('new_host_hint')?></p>
<?php $hidden('host_create_id',$values['host_create_id']??bin2hex(random_bytes(16))); $field('host_name',$values['host_name']??''); $field('host_biography',$values['host_biography']??'','textarea'); $field('host_image_url',$values['host_image_url']??'','url'); ?>
<div class="chisimba-form-actions chisimba-form-actions--equal"><button class="button" type="submit" formaction="<?=$url('savehost')?>" formnovalidate><?=$icon('user-plus')?> <?=$t('save_host')?></button></div>
</details></fieldset>
<?php $field('public_area',$values['public_area']??'','text',false,3,'public_area_hint'); $field('contact',$values['contact']??'','text',false,3,'contact_hint'); ?>
</section>
<section id="event-preparation" class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact"><h2><?=$t('preparation_heading')?></h2><p><?=$t('preparation_hint')?></p>
<div class="chisimba-form-grid">
<?php $difficulty=$values['difficulty']??''; $choices=['','easy','moderate','strenuous']; $select('difficulty',$choices,in_array($difficulty,$choices,true)?$difficulty:'');
$field('difficulty_notes',$values['difficulty_notes']??(in_array($difficulty,$choices,true)?'':$difficulty),'textarea',false,2);
$field('bring',$values['bring']??'','textarea',false,3); $field('included',$values['included']??'','textarea',false,3); ?>
</div>
<details class="chisimba-form-disclosure"<?=!empty($values['accessibility'])||!empty($values['weather'])?' open':''?>><summary><?=$t('access_weather')?></summary>
<?php $field('accessibility',$values['accessibility']??'','textarea',false,2); $field('weather',$values['weather']??'','textarea',false,2); ?></details>
</section>
<section class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact"><h2><?=$t('contribution_heading')?></h2><p><?=$t('contribution_hint')?></p><?php $field('contribution_text',$values['contribution_text']??'','textarea',false,3); $field('contribution_url',$values['contribution_url']??'','url'); ?></section>
<details class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact"<?=!empty($values['followup'])?' open':''?>>
<summary><?=$t('followup_heading')?></summary><p><?=$t('followup_hint')?></p>
<?php $field('followup',$values['followup']??'','textarea',false,5); ?></details>
<details class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact"<?=!empty($values['terms'])?' open':''?>>
<summary><?=$t('terms_override')?></summary><p><?=$t('terms_hint')?></p><?php $field('terms',$values['terms']??'','textarea',false,5); ?></details>
<div class="chisimba-form-actions chisimba-form-actions--equal"><button type="submit" class="button" name="next_step" value="date"><?=$icon('save')?> <?=$t(!empty($r['id'])&&$this->getObject('eventstore','events')->rows('occurrences',['event_id'=>$r['id']])?'save_dates':'save_continue')?></button><button type="submit" class="button chisimba-button-secondary"><?=$icon('save')?> <?=$t(($r['status']??'draft')==='draft'?'save_draft':'save_details')?></button></div>
</div>
<aside class="chisimba-publishing-sidebar">
<?php if(!empty($r['id'])): $savedDates=$this->getObject('eventstore','events')->rows('occurrences',['event_id'=>$r['id']]); usort($savedDates,static fn($a,$b)=>(int)$a['starts_at']<=>(int)$b['starts_at']); ?>
<section id="saved-event-dates" class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact"><h2><?=$t('saved_dates')?></h2>
<?php if(!$savedDates): ?><p><?=$t('no_saved_dates')?></p><?php endif; ?>
<?php foreach($savedDates as $savedDate): ?><div class="chisimba-form-field"><p><?=$t('starts_at')?>: <strong><?=$esc($eventService->date($savedDate['starts_at'],$savedDate['timezone']))?></strong><br><?=$t('ends_at')?>: <?=$esc($eventService->date($savedDate['ends_at'],$savedDate['timezone']))?><br><?=$esc($savedDate['timezone'])?> · <?=$t($savedDate['status'])?></p><div class="chisimba-form-actions chisimba-form-actions--equal"><a class="button chisimba-button-secondary" href="<?=$url('schedule',['id'=>$savedDate['id']])?>"><?=$icon('calendar-days')?> <?=$t('edit_date')?></a></div></div><?php endforeach; ?>
<div class="chisimba-form-actions chisimba-form-actions--equal"><a class="button chisimba-button-secondary" href="<?=$url('preview',['id'=>$r['id']])?>"><?=$icon('eye')?> <?=$t('private_preview')?></a></div></section>
<?php endif; ?>

<section class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact"><h2><?=$t('setup_steps')?></h2>
<ol><li><strong><?=$t('step_details')?></strong><p><?=$t('step_details_hint')?></p></li><li><?=$t('step_date')?><p><?=$t('step_date_hint')?></p></li><li><?=$t('step_publish')?><p><?=$t('step_publish_hint')?></p></li></ol>
<?php $visibility=$r['status']??'draft'; $hidden('status',$visibility); ?><p class="chisimba-notice" role="status"><strong><?=$t($visibility)?></strong> — <?=$t($visibility==='published'?'visibility_public':'visibility_private')?></p><p class="chisimba-field-help"><?=$t('publish_hint')?></p>
<div class="chisimba-form-actions chisimba-form-actions--equal"><button type="submit" class="button" name="next_step" value="date"><?=$icon('save')?> <?=$t(!empty($r['id'])&&$this->getObject('eventstore','events')->rows('occurrences',['event_id'=>$r['id']])?'save_dates':'save_continue')?></button></div>
<div class="chisimba-form-actions chisimba-form-actions--equal">
<?php if(($r['status']??'draft')!=='published'): ?><button class="button" type="submit" name="publication_action" value="published"><?=$icon('globe')?> <?=$t('publish_event')?></button><?php else: ?><button class="button chisimba-button-secondary" type="submit" name="publication_action" value="draft"><?=$icon('file-pen-line')?> <?=$t('return_draft')?></button><?php endif; ?>
</div>
<div class="chisimba-form-actions chisimba-form-actions--equal"><button class="button chisimba-button-secondary" type="submit" name="next_step" value="preview"><?=$icon('eye')?> <?=$t('save_preview')?></button></div>
<p class="chisimba-save-state" role="status" aria-live="polite" data-editor-state data-dirty="<?=$t('unsaved_changes')?>"><?=$t(($eventNotice??'')==='saved'?'saved':'editing_state')?></p>
<div class="chisimba-form-actions chisimba-form-actions--equal">
<?php if(!empty($r['id'])&&($r['status']??'')==='published'): ?><a class="button chisimba-button-secondary" target="_blank" rel="noopener" href="<?=$url('view',['id'=>$r['id']])?>"><?=$icon('eye')?> <?=$t('preview_public')?></a><?php endif; ?>
<a class="button chisimba-button-secondary" href="<?=$url('manage')?>"><?=$icon('calendar-days')?> <?=$t('manage')?></a></div>
</section>
<nav class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact" aria-label="<?=$t('on_this_page')?>"><h2><?=$t('on_this_page')?></h2><ul><li><a href="#event-story"><?=$t('story_heading')?></a></li><li><a href="#event-host"><?=$t('host_area_heading')?></a></li><li><a href="#event-preparation"><?=$t('preparation_heading')?></a></li><li><a href="#event-images"><?=$t('images_heading')?></a></li></ul></nav>
<?php if($this->getObject('user','security')->isAdmin()): ?><section class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--compact"><h2><?=$t('defaults_heading')?></h2><p><?=$t('defaults_hint')?></p><a class="button chisimba-button-secondary" target="_blank" rel="noopener" href="<?=$esc($this->uri(['action'=>'step2','pmodule_id'=>'events'],'sysconfig'))?>"><?=$icon('settings')?> <?=$t('settings')?></a></section><?php endif; ?>
</aside></div></form>
