<?php
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
$pending=$s->observations();
echo '<h2>'.$t('observations').'</h2><p>'.$t('review_intro').'</p>';
if(!$pending)echo '<p>'.$t('no_observations').'</p>';
foreach($pending as $item){
    $uri=$this->uri(['action'=>'observations','id'=>$item['id']],'grassguide');
    echo '<section class="chisimba-form-card chisimba-flow"><h3><a href="'.$e($uri).'"><i>'.$e($item['scientific_name']).'</i> · '.$e($item['created_at']).' UTC</a></h3>';
    echo '<blockquote>'.nl2br($e($item['observation'])).'</blockquote>';
    if($item['id']===$grassId){
        $row=$s->one($item['species_id']);
        $current=$row['expert_guidance']??'';
        $value=$current===''?$item['observation']:$current."\n".$item['observation'];
        if($grassError!==''&&is_string($d['expert_guidance']??null)){
            echo '<p>'.$e($current).'</p><p>'.nl2br($e($d['expert_guidance'])).'</p>';
            $value=$current;
        }
        echo '<p>'.$t('review_warning').'</p>';
        foreach(['accept','dismiss'] as $decision){
            echo '<form method="post" class="chisimba-form chisimba-flow" action="'.$e($this->uri(['action'=>'decideobservation'],'grassguide')).'">';
            echo $hidden('csrf_token',$grassCsrf).$hidden('id',$grassId).$hidden('species_id',$row['id']).$hidden('revision',$row['revision']).$hidden('decision',$decision);
            if($decision==='accept')echo $r->field('expert_guidance',['expert_guidance'=>$value],2000,true,true);
            echo $r->button($decision.'_observation',$decision==='accept'?'check':'trash').'</form>';
        }
    }
    echo '</section>';
}
