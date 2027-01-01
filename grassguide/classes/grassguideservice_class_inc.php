<?php
/** Administrator-owned catalogue. Background enrichment with administrator maintenance. */
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
require_once __DIR__.'/grassguidearticle_class_inc.php';
class grassguideservice extends ChisimbaObject
{
    public function init() { $this->getObject('grassguideinput','grassguide'); $this->getObject('grassguideproviders','grassguide'); }
    public function allowed(): bool { $u=$this->getObject('user','security'); return $u->isLoggedIn() && $u->isAdmin(); }
    public function guard(): void { if (!$this->allowed()) throw new DomainException('forbidden'); }
    private function store() { return $this->getObject('grassguidestore','grassguide'); }
    public function actor(): string { return (string)$this->getObject('user','security')->userId(); }
    public static function unpack(array $row): array { return array_merge(json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR),array_diff_key($row,['payload'=>true])); }
    public static function taxonStatus(array $row): string
    {
        $taxonomy=$row['_taxonomy']??[];
        if(!empty($taxonomy['regional_treatment']))return 'taxon_regional';
        if(($taxonomy['status']??'')==='accepted')return 'taxon_accepted';
        return !empty($taxonomy['checked_at'])||!empty($taxonomy['version'])
            ?'taxon_unresolved':'taxon_pending';
    }
    public function all(): array { $this->guard(); return array_map([self::class,'unpack'],$this->store()->all()); }
    /** One media scan and one cached-mapping scan, independent of catalogue size. */
    public function catalogueImages(array $species): array
    {
        $this->guard();$images=[];$matches=[];
        foreach($this->store()->mediaAll() as $row){$m=self::unpack($row);if($m['kind']==='image'&&$m['state']==='active')$images[$row['species_id']][$row['id']]=$m;}
        foreach($this->store()->inaturalistMatches() as $row)$matches[$row['species_id']]=json_decode($row['result_json'],true);
        $result=[];
        foreach($species as $s){
            $photos=$images[$s['id']]??[];$cover=$photos[$s['representative_image']??'']??($photos?reset($photos):null);
            $match=$matches[$s['id']]??[];$taxon=(string)($match['identifier']??'');
            $url=!empty($match['matched'])&&($match['name']??'')===$s['scientific_name']&&preg_match('/^[1-9][0-9]*$/D',$taxon)?'https://www.inaturalist.org/taxa/'.$taxon:'https://www.inaturalist.org/taxa/search?q='.rawurlencode($s['scientific_name']);
            $result[$s['id']]=['image'=>$cover,'url'=>$url];
        }
        return $result;
    }
    public function one(string $id): ?array { $this->guard(); $r=$this->store()->one($id); return $r ? self::unpack($r) : null; }
    public function mediaFor(string $id): array { $this->guard(); return array_map([self::class,'unpack'],$this->store()->mediaFor($id)); }
    public function mediaOne(string $id): ?array { $this->guard(); $r=$this->store()->mediaOne($id); return $r ? self::unpack($r) : null; }
    public function history(string $id): array { $this->guard(); return $this->store()->history($id); }
    private function identity(string $id, $revision): int
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$id) || !is_scalar($revision) || !preg_match('/^(0|[1-9][0-9]{0,8})$/D',(string)$revision)) throw new DomainException('invalid');
        return (int)$revision;
    }
    public function save(string $id, array $input): array
    {
        $this->guard();
        $revision=$this->identity($id,$input['revision'] ?? '');
        $data=grassguideinput::species($input);
        $old=$this->one($id);
        $data['regions']=grassguideinput::regions($input,$old);
        if($old && !array_key_exists('previous_accepted_name',$input) && $old['genus']===$data['genus'] && $old['epithet']===$data['epithet'])$data['previous_accepted_name']=$old['previous_accepted_name']??'';
        if($old && !array_key_exists('escape_category',$input))$data['escape_category']=$old['escape_category']??'';
        if($old && !array_key_exists('expert_guidance',$input))$data['expert_guidance']=$old['expert_guidance']??'';
        if(!empty($old['_merged_into']))throw new DomainException('conflict');
        $cover=grassguideinput::text($input+['representative_image'=>$old['representative_image']??''],'representative_image',32);
        if($cover!==''&&$cover!==($old['representative_image']??'')){
            if(!preg_match('/^[a-f0-9]{32}$/D',$cover))throw new DomainException('invalid_representative');
            $photo=$this->mediaOne($cover);
            if(!$photo||$photo['species_id']!==$id||$photo['kind']!=='image'||$photo['state']!=='active')throw new DomainException('invalid_representative');
        }
        $data['representative_image']=$cover;
        if ($old) {
            // Metadata is server-owned. Explicit human edits, including clearing a field, win.
            foreach (['_field_sources','_imported_values','_manual_fields','_block_nc_images','_taxonomy','_merged_into'] as $key) $data[$key]=$old[$key] ?? [];
            foreach ($data as $key=>$value) if ($key[0]!=='_' && $value!==($old[$key] ?? null)) $data['_manual_fields'][$key]=true;
        }
        if ($old && ($old['genus'] !== $data['genus'] || $old['epithet'] !== $data['epithet'])) {
            $synonyms=array_filter(array_map('trim',explode("\n",$data['synonyms'])));
            $synonyms[]=$old['genus'].' '.$old['epithet'];
            $data['synonyms']=implode("\n",array_unique($synonyms));
            // A renamed taxon needs its external mapping reviewed again.
            $data['taxonomy_review']='pending'; $data['taxonomy_checked']='';
            $data['_taxonomy']=['status'=>'unresolved'];
            if ($data['state']==='reviewed') $data['state']='draft';
        }
        return self::unpack($this->store()->writeSpecies($id,$revision,$data,$this->actor()));
    }
    /** Change catalogue membership without resubmitting or overwriting editorial fields. */
    public function setMembership(string $id, array $input): array
    {
        $this->guard();
        $revision=$this->identity($id,$input['revision'] ?? '');
        $operation=grassguideinput::choice($input,'operation',['remove','restore'],false);
        $row=$this->store()->one($id);
        if (!$row) throw new DomainException('missing');
        if ((int)$row['revision']!==$revision) throw new DomainException('conflict');
        $data=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
        if (($operation==='remove')===($data['state']==='archived')) throw new DomainException('conflict');
        if(!empty($data['_merged_into']))throw new DomainException('conflict');
        // Restore as a draft: membership does not grant editorial review.
        $data['state']=$operation==='remove'?'archived':'draft';
        return self::unpack($this->store()->writeSpecies($id,$revision,$data,$this->actor()));
    }
    public function removeMediaBatch(string $species, array $input): array
    {
        $this->guard(); $this->identity($species,0);
        $selected=$input['selected']??null;
        if(!is_array($selected)||!count($selected)||count($selected)>200)throw new DomainException('invalid');
        $revisions=[];
        foreach($selected as $value){
            if(!is_string($value)||!preg_match('/^([a-f0-9]{32}):([1-9][0-9]{0,8})$/D',$value,$match)||isset($revisions[$match[1]]))throw new DomainException('invalid');
            $revisions[$match[1]]=(int)$match[2];
        }
        $this->store()->excludeMediaBatch($species,$revisions,$this->actor());
        return $this->one($species);
    }
    /** Change only the view label; retain files, provenance and valid image permissions. */
    public function saveMediaView(string $species,string $id,array $input): array
    {
        $this->guard();$revision=$this->identity($id,$input['revision']??'');
        $role=grassguideinput::choice($input,'role',grassguideinput::ROLES,false);
        return $this->store()->transactionWithSavepoint(function()use($species,$id,$revision,$role){
            $raw=$this->store()->mediaOne($id);
            if(!$raw||$raw['species_id']!==$species)throw new DomainException('missing');
            if((int)$raw['revision']!==$revision)throw new DomainException('conflict');
            $data=json_decode($raw['payload'],true,32,JSON_THROW_ON_ERROR);
            if($data['kind']!=='image')throw new DomainException('invalid');
            if($data['role']===$role)return self::unpack($raw);
            $rights=$this->getObject('grassguiderights','grassguide');$before=$rights->target('media:'.$id);
            $data['role']=$role;$saved=self::unpack($this->store()->writeMedia($species,$id,$revision,$data,$this->actor()));
            // A view classification does not change the photograph covered by permission.
            if($before['task']['revision']&&!$before['stale']){
                $after=$rights->target('media:'.$id);
                $rights->saveTask('media:'.$id,array_replace($before['task'],['fingerprint'=>$after['fingerprint']]));
            }
            return $saved;
        });
    }
    public function saveMedia(string $species, string $id, array $input): array
    {
        $this->guard(); $revision=$this->identity($id,$input['revision'] ?? '');
        $data=grassguideinput::media($input);$old=$this->mediaOne($id);
        if($old && grassguideproviders::photoId($old)===grassguideproviders::photoId($data) && grassguideproviders::photoId($data)!=='')foreach(['_provider','_external_id','_inat'] as $key)if(isset($old[$key]))$data[$key]=$old[$key];
        if($old&&!empty($old['_file_id'])&&$old['image_url']===$data['image_url'])$data['_file_id']=$old['_file_id'];
        return self::unpack($this->store()->writeMedia($species,$id,$revision,$data,$this->actor()));
    }
    public function seedPreview(): array
    {
        $this->guard(); $path=dirname(__DIR__).'/data/lowveld-kruger-v4.csv';
        $rows=grassguideinput::seed($path); $existing=$this->all(); $present=[]; $sources=[];
        foreach ($existing as $r) { $present[$r['scientific_name']]=true; $sources[$r['source_key'] ?? '']=true; }
        $missing=[]; foreach ($rows as $name=>$data) if (!isset($present[$name]) && !isset($sources['lowveld-v4:'.$name])) $missing[]=$name;
        return ['sha256'=>hash_file('sha256',$path),'total'=>count($rows),'missing'=>$missing,'rows'=>$rows];
    }
    public function import(string $hash): int
    {
        $this->guard(); $preview=$this->seedPreview();
        if (!hash_equals($preview['sha256'],$hash)) throw new DomainException('seed_changed');
        return $this->store()->importSeed($preview['rows'],$this->actor(),$hash);
    }
    public function export(): array
    {
        $this->guard(); $species=$this->all();
        foreach ($species as &$row) $row['media']=$this->mediaFor($row['id']);
        return ['format'=>'grassguide-editorial','version'=>1,'title'=>'Grasses of the Lowveld and Kruger','exported_at'=>gmdate('c'),'species'=>$species];
    }
    public function queueEnrichment(): int { $this->guard(); $this->getObject('grassguideproviders','grassguide'); return $this->store()->queueEnrichment(); }
    public function enrichmentJobs(?string $species=null): array { $this->guard(); return $this->store()->enrichmentJobs($species); }
    public function enrichmentErrors(): array { $this->guard(); return $this->store()->enrichmentErrors(); }
    public function observations(): array
    {
        $this->guard();
        return $this->store()->pendingObservations();
    }
    public function decideObservation(array $input): void
    {
        $this->guard();
        $species=grassguideinput::text($input,'species_id',32,true);
        $revision=$this->identity($species,$input['revision']??'');
        $id=grassguideinput::text($input,'id',64,true);
        $action=grassguideinput::choice($input,'decision',['accept','dismiss'],false);
        $guidance=$action==='accept'?grassguideinput::text($input,'expert_guidance',2000,true):'';
        $this->store()->decideObservation($id,$species,$action,$revision,$guidance,$this->actor());
    }
    public function cluePhotos(): array
    {
        $this->guard();
        $groups=[];
        foreach($this->store()->mediaAll() as $row){
            $pic=self::unpack($row);
            if($pic['state']==='active' && $pic['kind']==='image')$groups[$pic['species_id']][]=$pic;
        }
        return $groups;
    }
    public function clues(): array
    {
        $this->guard();
        return $this->store()->clues(true);
    }
    public function saveClue(string $id,array $input,array $uploads=[]): void
    {
        $this->guard();
        $revision=$this->identity($id,$input['revision']??'');
        $state=grassguideinput::choice($input,'clue_state',['draft','published','withdrawn'],false);
        $data=['clue_state'=>$state,'species_ids'=>[]];
        if(array_key_exists('clue_html',$input)){
            $data+=grassguidearticle::format(grassguideinput::text($input,'clue_html',100000));
            $input['clue_body']=$data['clue_body'];
        }
        foreach(['clue_title'=>180,'byline'=>150,'clue_body'=>20000] as $key=>$limit)
            $data[$key]=grassguideinput::text($input,$key,$limit,$key==='clue_title'||$state==='published');
        $ids=$input['species_ids']??[];
        if(!is_array($ids)||($state==='published'&&!$ids))throw new DomainException('clue_species_required');
        foreach($ids as $species){
            if(!is_string($species)||!preg_match('/^[a-f0-9]{32}$/D',$species)||!($s=$this->one($species))||($state==='published'&&$s['state']==='archived'))throw new DomainException('clue_species_required');
            $data['species_ids'][$species]=$species;
        }
        $data['species_ids']=array_values($data['species_ids']);
        $data['photo_refs']=[];
        $data['attachments']=[];
        $old=array_column($this->clues(),null,'id')[$id]['attachments']??[];
        $data['galleries']=[];
        $data['clue_body']=preg_replace_callback('/^\h*\[Gallery ([1-9][0-9]{0,4}(?:,[1-9][0-9]{0,4})+)\]\h*\r?$/m',function($match)use(&$data){
            $slots=explode(',',$match[1]);
            $data['galleries'][]=$slots;
            return implode("\n",array_map(fn($slot)=>"[Photo $slot]",$slots));
        },$data['clue_body']);
        preg_match_all('/^\h*\[Photo ([1-9][0-9]{0,4})\]\h*\r?$/m',$data['clue_body'],$matches);
        $slots=array_unique($matches[1]);
        $files=$this->getObject('modulefilestore','filemanager');
        $created=[];$bySpecies=[];$total=0;
        if(count($uploads)>10)throw new DomainException('photo_files');
        try {
            foreach($slots as $slot){
                if(isset($uploads[$slot])){
                    $bytes=$uploads[$slot];
                    $total+=strlen($bytes);
                    try{$type=@$files::mediaType($bytes);}catch(InvalidArgumentException $e){throw new DomainException('photo_files');}
                    if($total>41943040||$type['category']!=='images')throw new DomainException('photo_files');
                    $meta=$input['clue_upload'][$slot]??null;
                    if(!is_array($meta))throw new DomainException('invalid');
                    $species=grassguideinput::text($meta,'species',32);
                    if($species!==''&&!in_array($species,$data['species_ids'],true))throw new DomainException('clue_image_invalid');
                    $ref=bin2hex(random_bytes(16));
                    $url=$this->uri(['action'=>'photo','id'=>$ref],'grassguide');
                    $caption=grassguideinput::text($meta,'caption',1000);
                    $media=grassguideinput::media(['kind'=>'image','role'=>'other','state'=>'active','source_url'=>$url,'image_url'=>$url,
                        'creator'=>grassguideinput::text($meta,'creator',300,true),'caption'=>$caption,'alt_text'=>$caption?:$data['clue_title'],
                        'licence'=>grassguideinput::choice($meta,'licence',['CC-BY-4.0','CC-BY-SA-4.0','CC0-1.0'],false),'audience'=>'everyone']);
                    $media['_file_id']=$created[]=$files->storeMedia('grassguide','grassguidephotos',$bytes);
                    if($species==='')$data['attachments'][$ref]=$media;
                    else $bySpecies[$species][$ref]=$media;
                }else{
                    $ref=$input['photo_refs'][$slot]??null;
                    if(!is_string($ref)||!preg_match('/^[a-f0-9]{32}$/D',$ref))throw new DomainException('clue_image_invalid');
                    if(isset($old[$ref]))$data['attachments'][$ref]=$old[$ref];
                    elseif(!($pic=$this->mediaOne($ref))||$pic['kind']!=='image'||$pic['state']!=='active'||!in_array($pic['species_id'],$data['species_ids'],true))
                        throw new DomainException('clue_image_invalid');
                }
                $data['photo_refs'][$slot]=$ref;
            }
            $this->store()->transactionWithSavepoint(function()use($id,$revision,$data,$bySpecies){
                foreach($bySpecies as $species=>$media){
                    $row=$this->one($species);
                    $this->store()->writePhotoBatch($species,(int)$row['revision'],$media,'add',$this->actor());
                }
                $this->store()->writeClue($id,$revision,$data,$this->actor());
            });
        }catch(Throwable $e){
            $this->discardClueFiles($created);
            throw $e;
        }
        $this->discardClueFiles(array_column(array_diff_key($old,$data['attachments']),'_file_id'));
    }
    private function discardClueFiles(array $ids): void
    {
        foreach($ids as $file)try{
            $this->getObject('modulefilestore','filemanager')->discard('grassguide','grassguidephotos',$file);
        }catch(Throwable $e){error_log('Clue image cleanup failed.');}
    }
}
