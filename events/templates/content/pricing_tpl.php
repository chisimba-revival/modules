<div data-event-pricing>
<?php $field($pricingPrefix.'capacity',$pricingValues[$pricingPrefix.'capacity']??'','number',$pricingPrefix===''); ?>
<div class="chisimba-form-field"><label for="<?=$esc($pricingPrefix)?>admission_type"><?=$t('admission_type')?></label><select id="<?=$esc($pricingPrefix)?>admission_type" name="<?=$esc($pricingPrefix)?>admission_type" data-admission-type>
<?php foreach(['free','paid'] as $mode): ?><option value="<?=$mode?>"<?=($pricingValues[$pricingPrefix.'admission_type']??'free')===$mode?' selected':''?>><?=$t($mode)?></option><?php endforeach; ?></select></div>
<div data-paid-price><?php $field($pricingPrefix.'price',$pricingValues[$pricingPrefix.'price']??'0','text',false,3,'paid_price_hint'); ?></div>
</div>
