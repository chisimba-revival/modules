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
$markup=grassguidearticle::fromText((string)($d['clue_body']??''));
if(is_string($d['clue_html']??null)){
    $markup=$d['clue_html'];
    if($grassError!==''){
        try{$markup=grassguidearticle::format($markup)['clue_html'];}
        catch(DomainException $exception){$markup='<p>'.$e(strip_tags($markup)).'</p>';}
    }
}
$editor=$this->newObject('htmlarea','htmlelements');
$editor->setName('clue_html');
$editor->cssId='gg-clue-html';
$editor->height='540px';
$editor->setContent($markup);
echo '<label for="gg-clue-html">'.$t('clue_body').'</label><p>'.$t('clue_format').'</p>';
// Limit the shared editor to formats that survive publication on the phone.
echo preg_replace_callback('/data-chisimba-editor="([^"]+)"/',static function($match)use($e){
    $config=json_decode(html_entity_decode($match[1],ENT_QUOTES,'UTF-8'),true,32,JSON_THROW_ON_ERROR);
    $config['plugins']='lists table';
    $config['toolbar']='undo redo | blocks | bold italic | bullist numlist | table | removeformat';
    $config['block_formats']='Paragraph=p;Heading 2=h2;Heading 3=h3;Heading 4=h4';
    $config['paste_data_images']=false;
    $config['table_toolbar']='tableinsertrowbefore tableinsertrowafter tabledeleterow | tableinsertcolbefore tableinsertcolafter tabledeletecol | tabledelete';
    $config['content_style']='body{font:17px/1.55 system-ui;color:#19392e}table{border-collapse:collapse;width:100%}td,th{border:1px solid #97aea3;padding:8px}th{background:#edf5ee}';
    return 'data-chisimba-editor="'.$e(json_encode($config,JSON_THROW_ON_ERROR)).'"';
},$editor->show());
$selected=is_array($d['species_ids']??null)?$d['species_ids']:[];
echo '<details class="chisimba-form-card"><summary>'.$t('clue_species').' (<span data-clue-count>'.count($selected).'</span>)</summary><input type="search" placeholder="'.$t('clue_search').'" aria-label="'.$t('clue_search').'" data-clue-search><div class="grass-clue-picker">';
foreach($s->all() as $row){
    $checked=in_array($row['id'],$selected,true);
    if($row['state']==='archived'&&!$checked)continue;
    echo '<div><label><input type="checkbox" name="species_ids[]" value="'.$e($row['id']).'"'.($checked?' checked':'').'> '.$r->botanical($row['scientific_name']).' · '.$e($row['common_name']).($row['state']==='archived'?' · '.$t('archived'):'').'</label></div>';
}
echo '</div></details>';
echo '<details class="chisimba-form-card" data-clue-gallery><summary>'.$t('clue_images').'</summary><p>'.$t('clue_image_help').'</p>';
foreach((array)($d['photo_refs']??[]) as $slot=>$ref){
    if(ctype_digit((string)$slot)&&is_string($ref))echo '<input type="hidden" name="photo_refs['.(int)$slot.']" value="'.$e($ref).'">';
}
$groups=$s->cluePhotos();
foreach($s->all() as $row){
    $key=$row['id'];
    if($row['state']==='archived')continue;
    echo '<section hidden data-clue-group="'.$e($key).'"><h3>'.$r->botanical($row['scientific_name']).'</h3>';
    echo '<a class="button" target="_blank" rel="noopener" href="'.$e($this->uri(['action'=>'photos','id'=>$key],'grassguide')).'">'.$t('upload_photos').' ↗</a>';
    foreach($groups[$key]??[] as $pic){
        echo '<p><button type="button" data-clue-photo="'.$e($pic['id']).'"><img width="92" loading="lazy" referrerpolicy="no-referrer" data-thumb="'.$e($pic['image_url']).'" alt="'.$e($pic['alt_text']).'"> '.$t('clue_insert').'</button> '.$r->botanical($pic['caption']?:$pic['alt_text']).' · '.$e($pic['creator']).' · '.$e($pic['licence']).'</p>';
    }
    echo '</section>';
}
echo '</details>';
echo $r->select('clue_state',$d,['draft','published','withdrawn'],false);
echo '<div class="chisimba-form-actions">'.$r->button('save','check').$r->link('clues','list',['action'=>'clues']).'</div></form>';
