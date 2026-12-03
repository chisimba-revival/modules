<?php
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
$notices=$this->getObject('appannouncements','announcements')->all('grassguide');
$selected=null;foreach($notices as $notice)if($notice['id']===$grassId)$selected=$notice;
$values=$grassInput??($selected?['notice_title'=>$selected['title'],'notice_message'=>$selected['message'],'notice_state'=>$selected['state'],'revision'=>$selected['revision']]:['notice_state'=>'draft','revision'=>0]);
echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('app_messages').'</h2><p>'.$t('notice_help').'</p>';
echo $start('savemessage',$grassId,$values['revision']).$r->field('notice_title',$values,120,true).$r->field('notice_message',$values,1500,true,true).$r->select('notice_state',$values,($selected&&$selected['published_at'])?['published','withdrawn']:['draft','published'],false).'<div class="chisimba-form-actions">'.$r->button('save','save').$r->link('notice_new','plus',['action'=>'messages']).'</div></form></section>';
echo '<section class="chisimba-flow"><h2>'.$t('notice_history').'</h2>';
if(!$notices)echo '<p>'.$t('notice_empty').'</p>';
foreach($notices as $notice)echo '<article class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h3>'.$e($notice['title']).'</h3><p>'.$t($notice['state']).' · '.$e($notice['updated_at']).' UTC</p><p>'.nl2br($e($notice['message'])).'</p>'.$r->link('edit','pencil',['action'=>'messages','id'=>$notice['id']]).'</article>';
echo '</section>';
