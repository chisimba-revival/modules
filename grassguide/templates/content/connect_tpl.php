<?php
$r=$this->getObject('grassguiderenderer','grassguide');$e=[grassguiderenderer::class,'escape'];$t=fn($key)=>$e($r->text($key));
echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h1>'.$t('connect_title').'</h1>';
if($connectionError!=='')echo '<p role="alert">'.$t('connect_failed').'</p>';
elseif($connectionApproved)echo '<p role="status">'.$t('connect_done').'</p>';
else{
 echo '<p>'.$t('connect_help').'</p><p>'.$t('connect_code').': <strong>'.$e($connection['display_code']).'</strong></p>';
 echo '<form method="post" action="'.$e($this->uri(['action'=>'connect','id'=>$connection['id']],'grassguide')).'"><input type="hidden" name="csrf_token" value="'.$e($connectionCsrf).'"><button type="submit">'.$t('connect_approve').'</button></form>';
}
echo '</section>';
