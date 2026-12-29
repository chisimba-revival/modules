<?php
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
echo '<h2>'.$t('clues').'</h2><p>'.$t('clue_help').'</p>';
if($grassView==='clues'){
    echo '<div class="chisimba-form-actions">'.$r->link('new_clue','plus',['action'=>'clue']).'</div>';
    foreach($s->clues() as $item){
        echo '<article class="chisimba-form-card chisimba-flow"><h3>'.$r->botanical($item['clue_title']).'</h3><p>'.$e($item['byline']).' · '.$t($item['clue_state']);
        if($item['number'])echo ' · #'.$item['number'].' · '.$e($item['published']).' · '.$t($item['number']<=2?'clue_free':'clue_paid');
        echo '</p><div class="chisimba-form-actions">'.$r->link('edit','pencil',['action'=>'clue','id'=>$item['id']]).'</div></article>';
    }
    return;
}
echo $start('saveclue',$grassId,$d['revision']??0);
echo $r->field('clue_title',$d,180,true).$r->field('byline',$d,150);
echo '<p>'.$t('clue_format').'</p>'.$r->field('clue_body',$d,20000,false,true);
$selected=is_array($d['species_ids']??null)?$d['species_ids']:[];
echo '<details class="chisimba-form-card"><summary>'.$t('clue_species').' (<span data-clue-count>'.count($selected).'</span>)</summary><input type="search" placeholder="'.$t('clue_search').'" aria-label="'.$t('clue_search').'" data-clue-search><div class="grass-clue-picker">';
foreach($s->all() as $row){
    $checked=in_array($row['id'],$selected,true);
    if($row['state']==='archived'&&!$checked)continue;
    echo '<div><label><input type="checkbox" name="species_ids[]" value="'.$e($row['id']).'"'.($checked?' checked':'').'> '.$r->botanical($row['scientific_name']).' · '.$e($row['common_name']).($row['state']==='archived'?' · '.$t('archived'):'').'</label></div>';
}
echo '</div></details>'.$r->select('clue_state',$d,['draft','published','withdrawn'],false);
echo '<div class="chisimba-form-actions">'.$r->button('save','check').$r->link('clues','list',['action'=>'clues']).'</div></form>';
