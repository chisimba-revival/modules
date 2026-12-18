<?php require __DIR__.'/common.php'; $id=$eventOccurrence['id']; ?>
<h1><?=$t('email_all')?> — <?=$esc($eventRecord['title'])?></h1>
<form class="chisimba-form-card chisimba-form-card--wide" method="post" action="<?=$url('emailall',['id'=>$id])?>">
    <?php $csrf(); $hidden('audience',$eventAudience); ?>
    <?php if(!$eventSender): ?><p role="alert"><?=$t('email_unavailable')?></p>
    <?php else: ?><p><?=$t('email_from')?>: <strong><?=$esc($eventSender)?></strong></p><?php endif; ?>
    <p><?=$t('email_contacts')?>: <strong><?=(int)$eventContactCount?></strong> · <?=$t('email_details')?></p>
    <?php $field('subject',$eventDraft['subject']??'','text',true);
          $field('message',$eventDraft['message']??'','textarea',true,10); ?>
    <div class="chisimba-form-field chisimba-form-actions chisimba-form-actions--equal">
        <button class="button chisimba-button-secondary" type="submit" name="delivery" value="test" formnovalidate <?=!$eventSender||!$eventTestRecipient?'disabled':''?>><?=$icon('mail')?> <?=$t('test_send')?></button>
        <span><?=$eventTestRecipient?$esc($eventTestRecipient):$t('test_no_address')?></span>
    </div>
    <label><input required type="checkbox" name="confirm" value="yes"> <?=$t('confirm_email')?></label>
    <div class="chisimba-form-actions chisimba-form-actions--equal">
        <button class="button" type="submit" name="delivery" value="all" <?=!$eventSender||!$eventContactCount?'disabled':''?>><?=$icon('send')?> <?=$t('queue_email')?></button>
        <a class="button chisimba-button-secondary" href="<?=$url('operations',['id'=>$id])?>"><?=$icon('arrow-left')?> <?=$t('operations')?></a>
        <?=$this->getObject('contextualhelp','help')->show('events','arrival',true)?>
    </div>
</form>
