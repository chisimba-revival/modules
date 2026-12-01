<?php
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
$rows=$this->getObject('grassguidephotos','grassguide')->report();
echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('photo_report').'</h2><p>'.$t('photo_report_intro').'</p>';
if(!$rows)echo '<p>'.$t('report_none').'</p>';
else {
    echo '<div class="chisimba-table-wrap"><table><caption>'.$t('photo_report').'</caption><thead><tr>';
    foreach(['report_species','report_uploads','report_licences','report_nc_imports','report_nc_active'] as $key)echo '<th scope="col">'.$t($key).'</th>';
    echo '</tr></thead><tbody>';
    foreach($rows as $row){
        echo '<tr><th scope="row"><a href="'.$e($this->uri(['action'=>'edit','id'=>$row['id']],'grassguide')).'">'.$r->botanical($row['name']).'</a>'.($row['state']==='archived'?'<br>'.$t('archived'):'').'</th><td>'.sprintf($t('report_active_count'),$row['active']).'<br>'.sprintf($t('report_inactive_count'),$row['inactive']).'</td><td>';
        if(!$row['licences'])echo $t('report_no_uploads');
        foreach($row['licences'] as $licence=>$counts)echo '<p>'.$e($r->licenceLabel($licence)).': '.sprintf($t('report_active_count'),$counts['active']??0).'; '.sprintf($t('report_inactive_count'),$counts['inactive']??0).'</p>';
        echo '</td><td>'.$t($row['blocked']?'report_blocked':'report_allowed').'</td><td>'.$row['nc'].'</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</section>';
