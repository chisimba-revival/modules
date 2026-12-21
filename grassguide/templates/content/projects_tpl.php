<?php
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
echo '<h2>'.$t('my_projects').'</h2><p>'.$t('projects_help').'</p>';
$project=$grassProjects[$grassId]??null;
if(!$project){
    echo '<ul>';
    foreach($grassProjects as $key=>$item){
        echo '<li><a href="'.$e($this->uri(['action'=>'projects','id'=>$key],'grassguide')).'">'.$e($item['name']).'</a> ('.count($item['rows']).')</li>';
    }
    echo '</ul>';
    return;
}
echo $r->link('my_projects','list',['action'=>'projects']).'<h3>'.$e($project['name']).'</h3>';
echo '<form class="chisimba-form chisimba-form-card chisimba-flow" method="get" action="'.$e($this->uri([],'grassguide')).'">';
echo $hidden('module','grassguide').$hidden('action','projectdownload').$hidden('id',$grassId).$hidden('download','1');
echo '<h4>'.$t('download_list').' (.md)</h4><label><input type="checkbox" name="hide_notes"> '.$t('hide_notes').'</label>';
echo '<label><input type="checkbox" name="hide_gps" checked> '.$t('hide_gps').'</label>'.$r->button('download_now','download').'</form>';
foreach($project['rows'] as $row){
    echo '<section class="chisimba-form-card chisimba-flow"><h3>'.$r->botanical($row['species']['scientific_name']).'</h3>';
    foreach($row['visits'] as $visit){
        $id=$visit['id'];
        echo '<p>'.gmdate('Y-m-d H:i',$visit['observed_at']).' UTC';
        if($l=$visit['location'])echo sprintf(' · %.6F, %.6F (±%d m)',$l['latitude'],$l['longitude'],round($l['accuracy']));
        echo '</p>';
        if($grassVisit!==$id){
            echo '<p>'.nl2br($e($visit['notes'])).'</p><a href="'.$e($this->uri(['action'=>'projects','id'=>$grassId,'visit'=>$id],'grassguide')).'#visit">'.$t('edit_note').'</a>';
            continue;
        }
        $draft=is_string($d['notes']??null)?$d['notes']:$visit['notes'];
        if($grassError!=='')echo '<p role="alert">'.$t($grassError).'</p><p>'.nl2br($e($visit['notes'])).'</p>';
        echo '<form id="visit" class="chisimba-form chisimba-flow" method="post" action="'.$e($this->uri(['action'=>'saveprojectnote'],'grassguide')).'#visit">';
        echo $hidden('csrf_token',$grassCsrf).$hidden('id',$grassId).$hidden('visit',$id).$hidden('previous',$visit['notes']);
        echo '<label for="visit-note">'.$t('visit_notes').'</label><textarea id="visit-note" name="notes" rows="5" maxlength="1000">'.$e($draft).'</textarea>'.$r->button('save_note','check').'</form>';
    }
    echo '</section>';
}
