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
$library=[];
foreach($s->cluePhotos() as $species=>$images)foreach($images as $pic)
    $library[$pic['id']]=[$species,$pic['image_url'],$pic['caption']?:$pic['alt_text'],$pic['creator'],$pic['licence']];
foreach($d['attachments']??[] as $ref=>$pic)
    $library[$ref]=['',$pic['image_url'],$pic['caption']?:$pic['alt_text'],$pic['creator'],$pic['licence']];
echo '<div class="chisimba-form-actions" data-clue-tools><button type="button" class="button" data-mode="Photo">'.$t('clue_single').'</button><button type="button" class="button" data-mode="Gallery">'.$t('clue_scroll').'</button></div>';
echo '<dialog id="clue-images" aria-labelledby="clue-picker-title"><h2 id="clue-picker-title"></h2>
<div class="chisimba-form-actions"><button type="button" class="button" data-browse>'.$t('clue_browse').'</button><button type="button" class="button" data-upload>'.$t('clue_upload').'</button></div>
<div data-library><p data-empty>'.$t('clue_empty').'</p><div class="clue-grid"></div></div>
<div data-files hidden><p>'.$t('clue_files').'</p><input type="file" accept="image/jpeg,image/png,image/webp" multiple>
<div class="chisimba-form-grid"><label>'.$t('creator').'<input data-author value="'.$e($this->getObject('user','security')->fullname()).'"></label>
<label>'.$t('licence').'<select data-license><option>CC-BY-4.0</option><option>CC-BY-SA-4.0</option><option>CC0-1.0</option></select></label></div></div>
<div data-selected></div><p role="alert"></p><div class="chisimba-form-actions"><button type="button" class="button" data-insert>'.$t('clue_insert_now').'</button><button type="button" class="button" data-cancel>'.$t('cancel').'</button></div></dialog>';
echo '<script type="application/json" id="clue-library">'.json_encode([$library,(object)($d['photo_refs']??[])],JSON_HEX_TAG|JSON_THROW_ON_ERROR).'</script>';
echo '<style>
#clue-images{width:min(46rem,95vw);max-height:88vh;overflow:auto;padding:1.2rem;border:0;border-radius:1rem;color:inherit}
#clue-images::backdrop{background:#10261ccc}
#clue-images [hidden]{display:none!important}
#clue-images .clue-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.6rem;max-height:35vh;overflow:auto;margin-block:1rem}
#clue-images .clue-grid button{background:#f4f7f2;color:#14372b;border:2px solid transparent;display:block;max-width:14rem;white-space:normal;padding:.4rem}
#clue-images .clue-grid button[aria-pressed=true]{border-color:#207349;background:#d6f4de}
#clue-images img{width:100%;height:7rem;object-fit:contain;display:block}
#clue-images [data-selected]>div{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;margin-block:.6rem}
#clue-images [data-selected] img{width:5rem;height:4rem}
#clue-images [data-selected] select{max-width:16rem}
#clue-images [data-selected] input{max-width:13rem}
#clue-images .chisimba-form-actions{display:flex;flex-wrap:wrap;gap:.6rem}
</style>';
$selected=is_array($d['species_ids']??null)?$d['species_ids']:[];
echo '<details class="chisimba-form-card"><summary>'.$t('clue_species').' (<span data-clue-count>'.count($selected).'</span>)</summary><input type="search" placeholder="'.$t('clue_search').'" aria-label="'.$t('clue_search').'" data-clue-search><div class="grass-clue-picker">';
foreach($s->all() as $row){
    $checked=in_array($row['id'],$selected,true);
    if($row['state']==='archived'&&!$checked)continue;
    echo '<div><label><input type="checkbox" name="species_ids[]" value="'.$e($row['id']).'"'.($checked?' checked':'').'> '.$r->botanical($row['scientific_name']).' · '.$e($row['common_name']).($row['state']==='archived'?' · '.$t('archived'):'').'</label></div>';
}
echo '</div></details>';
echo $r->select('clue_state',$d,['draft','published','withdrawn'],false);
echo '<div class="chisimba-form-actions">'.$r->button('save','check').$r->link('clues','list',['action'=>'clues']).'</div></form>';
