<?php
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
$coverage=$rights->imageCoverage($inventory);
$coverageFilter=$this->getParam('image_filter','all');
if(!is_string($coverageFilter)||!in_array($coverageFilter,['all','no_premium_images','no_images','only_nc_images'],true))$coverageFilter='all';
$coverageRows=array_filter($coverage,fn($row)=>$coverageFilter==='all'||($coverageFilter==='no_premium_images'&&$row['premium']===0)||($coverageFilter==='no_images'&&$row['total']===0)||($coverageFilter==='only_nc_images'&&$row['total']>0&&$row['nc']===$row['total']));
$coverageLinks=$s->catalogueImages(array_column($coverageRows,'species'));
echo '<section class="chisimba-form-card chisimba-form-card--wide chisimba-flow"><h2>'.$t('image_coverage').'</h2><p>'.$t('image_coverage_help').'</p>';
echo '<form class="chisimba-form chisimba-form-actions" method="get" action="'.$e($this->uri([],'grassguide')).'">'.$hidden('module','grassguide').$hidden('action','rights').$r->select('image_filter',['image_filter'=>$coverageFilter],['all','no_premium_images','no_images','only_nc_images'],false).$r->button('apply_image_filter','search').'</form>';
echo '<p>'.sprintf($t('coverage_count'),count($coverageRows)).'</p><table><thead><tr><th>'.$t('species').'</th><th>'.$t('active_images').'</th><th>'.$t('premium_images').'</th><th>'.$t('nc_images').'</th><th>'.$t('source').'</th></tr></thead><tbody>';
foreach($coverageRows as $id=>$row){
    $species=$row['species'];
    echo '<tr><td><a href="'.$e($this->uri(['action'=>'edit','id'=>$id],'grassguide')).'">'.$r->botanical($species['scientific_name']).'</a></td><td>'.$row['total'].'</td><td><strong>'.$row['premium'].'</strong></td><td>'.$row['nc'].'</td><td><a href="'.$e($coverageLinks[$id]['url']).'" target="_blank" rel="noopener noreferrer" aria-label="'.$e(sprintf($r->text('inat_species_link'),$species['scientific_name'])).'">iNaturalist</a></td></tr>';
}
echo '</tbody></table></section>';
