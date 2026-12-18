<?php require __DIR__.'/common.php'; $sections=$eventService->catalogueSections($eventPublicRecords); $heroImage='';
$heroStarts=PHP_INT_MAX;
foreach($eventPublicRecords as $candidate) {
    foreach($candidate['occurrences'] as $next) {
        if((int)$next['starts_at']<=$eventService->now()||$next['status']==='cancelled'||(int)$next['starts_at']>=$heroStarts) continue;
        $heroStarts=(int)$next['starts_at'];
        $heroImage=$candidate['details']['image_url']??'';
    }
}
?>
<?php require __DIR__.'/previewnotice_tpl.php'; ?>
<header class="chisimba-discovery-hero<?=$heroImage!==''?' chisimba-discovery-hero--photo':''?>">
<?php if($heroImage!==''): ?><img class="chisimba-discovery-hero__background" src="<?=$esc($heroImage)?>" alt="" fetchpriority="high"><?php endif; ?>
<div class="chisimba-discovery-hero__copy"><p class="chisimba-eyebrow"><?=$t('discovery_eyebrow')?></p><h1><?=$t('discovery_title')?></h1><p><?=$t('discovery_intro')?></p>
<nav class="chisimba-form-actions chisimba-form-actions--equal" aria-label="<?=$t('on_this_page')?>"><a class="button" href="#upcoming-events"><?=$icon('calendar-days')?> <?=$t('upcoming_heading')?></a><a class="button chisimba-button-secondary" href="#past-events"><?=$icon('history')?> <?=$t('past_heading')?></a></nav></div>
<?php if($heroImage===''): ?><div class="chisimba-discovery-hero__media"><?=$icon('compass')?><p><?=$t('heading')?></p></div><?php endif; ?>
</header>
<div class="chisimba-form-actions chisimba-form-actions--equal">
<?php if($eventPolicy->canCreate()): ?><a class="button" href="<?=$url('manage')?>"><?=$icon('settings')?> <?=$t('manage')?></a><p class="chisimba-field-help"><?=$t('organiser_hint')?></p><?php endif; ?>
<?php if($this->getObject('user','security')->isLoggedIn()): ?><a class="button chisimba-button-secondary" href="<?=$url('checkins')?>"><?=$icon('qr-code')?> <?=$t('check_tickets')?></a><?php endif; ?>
<?=$this->getObject('contextualhelp','help')->show('events','booking',true)?></div>
<div class="chisimba-discovery-sections">
<?php foreach($sections as $section=>$cards): ?>
<section class="chisimba-form-card chisimba-form-card--wide" id="<?=$esc($section)?>-events" aria-labelledby="<?=$esc($section)?>-heading"><header class="chisimba-page-heading"><h2 id="<?=$esc($section)?>-heading"><?=$t($section.'_heading')?></h2></header>
<?php if(!$cards): ?><div class="chisimba-discovery-empty"><?=$icon($section==='upcoming'?'calendar-plus':'history')?><div><h3><?=$t('empty_'.$section.'_title')?></h3><p><?=$t('empty_'.$section.'_text')?></p></div></div><?php else: ?>
<div class="chisimba-publication-card-grid"><?php foreach($cards as $card): require __DIR__.'/cataloguecard_tpl.php'; endforeach; ?></div>
<?php endif; ?></section><?php endforeach; ?></div>
