<?php if(!empty($eventPreview)): require __DIR__.'/organisernav_tpl.php'; ?>
<section class="chisimba-notice" role="status"><h2><?=$t('private_preview')?></h2><p><?=$t('preview_hint')?></p><div class="chisimba-form-actions chisimba-form-actions--equal">
<a class="button chisimba-button-secondary" href="<?=$url('edit',['id'=>$eventPreviewId])?>"><?=$icon('pencil')?> <?=$t('edit_details')?></a>
<a class="button chisimba-button-secondary" href="<?=$url('preview',['id'=>$eventPreviewId])?>"><?=$icon('eye')?> <?=$t('preview_event_page')?></a>
<a class="button chisimba-button-secondary" href="<?=$url('preview',['id'=>$eventPreviewId,'display'=>'catalogue'])?>"><?=$icon('image')?> <?=$t('preview_listing')?></a>
</div></section><?php endif; ?>
