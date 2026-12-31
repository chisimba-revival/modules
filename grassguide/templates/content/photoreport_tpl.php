<?php
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
$photos=$this->getObject('grassguidephotos','grassguide');
$mine=$grassPhotoScope!=='all';
$report=['action'=>'photoreport']+$photoNav;
$toggle=$r->link($mine?'photo_all':'photo_mine','image',['action'=>'photoreport','photo_scope'=>$mine?'all':'mine','species_id'=>$grassSpecies]);
if($grassSpecies!==''){
    $species=$s->one($grassSpecies);
    $uploads=$photos->uploads($grassSpecies,$mine);
    $back='<a class="button" href="'.$e($this->uri($report,'grassguide')).'#photos-'.$e($grassSpecies).'">'.$t('photo_back').'</a>';
    echo '<h2>'.$r->botanical($species['scientific_name']).' · '.$t($mine?'photo_mine':'photo_all').' ('.count($uploads).')</h2>';
    echo '<div class="chisimba-form-actions">'.$back;
    if($species['state']!=='archived')echo $r->link('upload_photos','upload',['action'=>'photos','id'=>$grassSpecies]+$photoNav);
    echo $toggle.$r->link('photo_full','pencil',['action'=>'edit','id'=>$grassSpecies]).'</div>';
    if(!$uploads)echo '<p>'.$t('report_no_uploads').'</p>';
    echo $hidden('csrf_token',$grassCsrf);
    foreach([true,false] as $active){
        $group=array_filter($uploads,fn($m)=>($m['state']==='active')===$active);
        if(!$group)continue;
        if(!$active)echo '<details><summary>'.$t('photo_inactive').' ('.count($group).')</summary>';
        echo '<div class="chisimba-story-grid">';
        foreach($group as $m){
            $image=$e($m['image_url']);
            echo '<article class="chisimba-form-card chisimba-form-card--wide chisimba-form-card--anchored">';
            echo '<a href="'.$image.'" target="_blank" rel="noopener"><img src="'.$image.'" alt="'.$e(str_replace('*','',$m['alt_text'])).'" width="320" loading="lazy"></a>';
            echo '<p>'.$r->botanical($m['caption']).'</p><p>'.$e($m['creator']).' · '.$e($r->licenceLabel($m['licence'])).' · '.$t($m['state']).'</p>';
            echo '<footer class="chisimba-form-card__footer chisimba-stack"><strong data-view-heading>'.$t($m['role']).'</strong>'.$viewControl($m);
            echo $r->link('photo_edit','pencil',['action'=>'media','id'=>$m['id']]+$photoNav).'</footer></article>';
        }
        echo '</div>'.($active?'':'</details>');
    }
    if(count($uploads)>3)echo '<div class="chisimba-form-actions">'.$back.'</div>';
    return;
}
$rows=$photos->report($mine);
echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t($mine?'photo_mine':'photo_all').'</h2><p>'.$t('photo_report_intro').'</p>';
echo '<div class="chisimba-form-actions">'.$toggle.'</div>';
echo '<div class="chisimba-form-grid" data-photo-filters hidden><label>'.$t('photo_search').'<input type="search"></label><label>'.$t('report_uploads').'<select>';
foreach(['photo_list','photo_missing','photo_existing','photo_nc'] as $key)echo '<option value="'.$key.'">'.$t($key).'</option>';
$total=count($rows);
$covered=count(array_filter($rows,fn($row)=>$row['active']>0));
$percent=$total?round(100*$covered/$total,1):0;
echo '</select></label></div><p role="status" data-photo-results="'.$t('photo_results').'" data-coverage="'.$t('photo_coverage').'">'.sprintf($t('photo_results'),$total).'; '.sprintf($t('photo_coverage'),$covered,$percent).'</p>';
echo '<div class="chisimba-table-wrap"><table class="chisimba-table"><thead><tr>';
foreach(['report_species','report_uploads','upload_photos','report_nc_active','report_nc_imports','report_licences'] as $key)echo '<th scope="col">'.$t($key).'</th>';
echo '</tr></thead><tbody>';
foreach($rows as $row){
    $id=$row['id'];
    $archived=$row['state']==='archived';
    echo '<tr id="photos-'.$e($id).'" data-photo-row="'.$e($row['name']).'" data-active="'.$row['active'].'" data-nc="'.$row['nc'].'">';
    echo '<td><a href="'.$e($this->uri($report+['species_id'=>$id],'grassguide')).'"><strong>'.$r->botanical($row['name']).'</strong></a>'.($archived?'<br>'.$t('archived'):'').'</td>';
    echo '<td><strong>'.sprintf($t('report_active_count'),$row['active']).'</strong>'.($row['inactive']?'<br>'.sprintf($t('report_inactive_count'),$row['inactive']):'').'</td>';
    echo '<td>'.($archived?'—':$r->link('upload_photos','upload',['action'=>'photos','id'=>$id]+$photoNav)).'</td>';
    echo '<td>'.$row['nc'].'</td><td>'.$t($row['blocked']?'report_blocked':'report_allowed').'</td><td>';
    foreach($row['licences'] as $licence=>$counts)echo '<div>'.$e($r->licenceLabel($licence)).' · '.sprintf($t('report_active_count'),$counts['active']??0).(!empty($counts['inactive'])?' · '.sprintf($t('report_inactive_count'),$counts['inactive']):'').'</div>';
    echo '</td></tr>';
}
echo '</tbody></table></div></section>';
