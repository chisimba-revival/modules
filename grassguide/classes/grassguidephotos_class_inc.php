<?php
/** Species photo uploads use File Manager storage and the catalogue publication boundary. */
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
class grassguidephotos extends ChisimbaObject
{
    public function init() { $this->service(); }
    private ?string $premiumMedia=null;
    private function service() { return $this->getObject('grassguideservice','grassguide'); }
    private function store() { return $this->getObject('grassguidestore','grassguide'); }
    public function mayStoreFiles(): bool { return $this->service()->allowed(); }
    public function mayDownloadFile($file,$resource): bool
    {
        $row=$this->store()->mediaOne((string)$resource);
        if(!$row)return false;
        $m=grassguideservice::unpack($row);
        if(($m['_file_id']??'')!==$file['id'])return false;
        if($this->service()->allowed()||$this->premiumMedia===$row['id'])return true;
        if($m['state']!=='active')return false;
        try { $bundle=$this->getObject('grassguiderights','grassguide')->publicExport(); }
        catch(DomainException $e) { return false; }
        foreach($bundle['species'] as $s)if($s['id']===$m['species_id'])foreach($s['media'] as $image)if($image['image_url']===$m['image_url'])return true;
        return false;
    }
    public function read(string $id): string
    {
        $row=$this->store()->mediaOne($id);$m=$row?grassguideservice::unpack($row):[];
        if(empty($m['_file_id']))throw new DomainException('missing');
        return $this->getObject('modulefilestore','filemanager')->readMedia('grassguide','grassguidephotos',$id,$m['_file_id']);
    }
    public function readPremium(string $id,string $key): string
    {
        $bundle=$this->getObject('grassguiderights','grassguide')->premiumExport($key);
        $allowed=false;foreach($bundle['species'] as $species)foreach($species['media'] as $media)if(($media['premium_media_id']??'')===$id)$allowed=true;
        if(!$allowed)throw new DomainException('missing');
        $this->premiumMedia=$id;try{return $this->read($id);}finally{$this->premiumMedia=null;}
    }
    /** Private replacement-progress report; stored-file bindings identify uploads, not credits or URLs. */
    private function ownFiles(): array
    {
        $files=$this->store()->selectExactPrepared('SELECT id FROM tbl_files WHERE moduleuploaded=? AND creatorid=?',['grassguide',$this->service()->actor()]);
        return array_fill_keys(array_column($files,'id'),true);
    }
    public function uploads(string $species,bool $mine): array
    {
        $this->service()->guard();
        $files=$mine?$this->ownFiles():[];
        return array_values(array_filter($this->service()->mediaFor($species),static fn($m)=>
            $m['kind']==='image' && !empty($m['_file_id']) && (!$mine || isset($files[$m['_file_id']]))));
    }
    public function report(bool $mine=false): array
    {
        $this->service()->guard();
        $this->getObject('grassguiderights','grassguide');
        $files=$mine?$this->ownFiles():[];
        $rows=[];
        foreach($this->service()->all() as $species)$rows[$species['id']]=[
            'id'=>$species['id'],'name'=>$species['scientific_name'],'state'=>$species['state'],
            'blocked'=>!empty($species['_block_nc_images']),'active'=>0,'inactive'=>0,'nc'=>0,'licences'=>[]
        ];
        foreach($this->store()->mediaAll() as $raw){
            $m=grassguideservice::unpack($raw);
            if($m['kind']!=='image'||!isset($rows[$m['species_id']]))continue;
            $row=&$rows[$m['species_id']];
            if($m['state']==='active'&&grassguiderights::licence($m['licence'])==='nc')$row['nc']++;
            if(!empty($m['_file_id']) && (!$mine || isset($files[$m['_file_id']]))){
                $status=$m['state']==='active'?'active':'inactive';$row[$status]++;
                $row['licences'][$m['licence']][$status]=($row['licences'][$m['licence']][$status]??0)+1;
            }
            unset($row);
        }
        foreach($rows as &$row)ksort($row['licences']);unset($row);
        return array_values($rows);
    }
    public static function captions(string $text,int $count): array
    {
        $values=preg_split('/\r\n|\r|\n/',trim($text));
        if(count($values)!==$count || in_array('',array_map('trim',$values),true))throw new DomainException('caption_count');
        return array_map(fn($v)=>grassguideinput::text(['caption'=>$v],'caption',1000,true),$values);
    }
    public function upload(string $species,array $input,array $files): array
    {
        $this->service()->guard();
        if(!isset($files['tmp_name'])||!is_array($files['tmp_name'])||count($files['tmp_name'])<1||count($files['tmp_name'])>10)throw new DomainException('photo_files');
        $photos=[];$total=0;
        foreach($files['tmp_name'] as $i=>$path){
            if(!is_string($path)||($files['error'][$i]??null)!==UPLOAD_ERR_OK||!is_uploaded_file($path))throw new DomainException('photo_files');
            $size=filesize($path);$total+=$size;
            if($size>10485760||$total>41943040)throw new DomainException('photo_files');
            $bytes=file_get_contents($path);if($bytes===false)throw new DomainException('photo_files');
            $photos[]=$bytes;
        }
        return $this->saveBatch($species,$input,$photos);
    }
    /** Also used by isolated integration tests; every caller still requires administrator rights. */
    public function saveBatch(string $species,array $input,array $photos): array
    {
        $this->service()->guard();
        $current=$this->service()->one($species);
        if(!$current||$current['state']==='archived')throw new DomainException('missing');
        if((string)$current['revision']!==($input['revision']??null))throw new DomainException('conflict');
        if(count($photos)<1||count($photos)>10)throw new DomainException('photo_files');
        $captions=self::captions(grassguideinput::text($input,'captions',12000,true),count($photos));
        $creator=grassguideinput::text($input,'creator',300,true);
        $licence=grassguideinput::choice($input,'licence',['CC-BY-4.0','CC0-1.0','CC-BY-SA-4.0','copyright'],false);
        $evidence='';if($licence==='copyright'){if(($input['copyright_confirm']??'')!=='1')throw new DomainException('copyright_required');$evidence=grassguideinput::text($input,'copyright_evidence',4000,true);}
        $mode=grassguideinput::choice($input,'photo_mode',['add','replace_nc'],false);
        $files=$this->getObject('modulefilestore','filemanager');$total=0;
        foreach($photos as $bytes){
            set_error_handler(static function($severity,$message){throw new DomainException('photo_files');});
            try{$type=$files::mediaType($bytes);}catch(InvalidArgumentException $e){throw new DomainException('photo_files');}finally{restore_error_handler();}
            $total+=strlen($bytes);if($type['category']!=='images'||$total>41943040)throw new DomainException('photo_files');
        }
        $created=[];$media=[];
        try {
            foreach($photos as $i=>$bytes){
                $file=$files->storeMedia('grassguide','grassguidephotos',$bytes);$created[]=$file;
                $id=bin2hex(random_bytes(16));
                $url=$this->uri(['action'=>'photo','id'=>$id],'grassguide');
                $url=grassguideinput::url(['url'=>$url],'url',true);
                $media[$id]=grassguideinput::media(['kind'=>'image','role'=>'other','state'=>'active','source_url'=>$url,'image_url'=>$url,'caption'=>$captions[$i],'alt_text'=>$captions[$i],'creator'=>$creator,'licence'=>$licence,'rights_note'=>'','audience'=>$input['audience']??'everyone'])+['_file_id'=>$file];
            }
            return $this->store()->transactionWithSavepoint(function()use($species,$current,$media,$mode,$licence,$evidence,$creator){
                $saved=grassguideservice::unpack($this->store()->writePhotoBatch($species,(int)$current['revision'],$media,$mode,$this->service()->actor()));
                if($licence==='copyright'){
                    $rights=$this->getObject('grassguiderights','grassguide');
                    foreach(array_keys($media) as $id){$target='media:'.$id;$item=$rights->target($target);$rights->saveTask($target,['revision'=>'0','fingerprint'=>$item['fingerprint'],'decision'=>'commercial_permission','task_status'=>'resolved','permission_evidence'=>$evidence,'public_credit'=>'© '.$creator.' — Used with permission. All rights reserved.']);}
                }
                return $saved;
            });
        } catch(Throwable $e) {
            foreach($created as $id)try{$files->discard('grassguide','grassguidephotos',$id);}catch(Throwable $cleanup){error_log('Grass guide unlinked photo cleanup failed.');}
            throw $e;
        }
    }
    /** Save an active copyright image and its explicit app permission atomically. */
    public function saveCopyrightMedia(string $species,string $id,array $input): array
    {
        $this->service()->guard();
        if(($input['copyright_confirm']??'')!=='1')throw new DomainException('copyright_required');
        $evidence=grassguideinput::text($input,'copyright_evidence',4000,true);
        return $this->store()->transactionWithSavepoint(function()use($species,$id,$input,$evidence){
            $saved=$this->service()->saveMedia($species,$id,$input);
            $rights=$this->getObject('grassguiderights','grassguide');$target='media:'.$saved['id'];$item=$rights->target($target);
            $rights->saveTask($target,array_replace($item['task'],['revision'=>(string)$item['task']['revision'],'fingerprint'=>$item['fingerprint'],'decision'=>'commercial_permission','task_status'=>'resolved','permission_evidence'=>$evidence,'public_credit'=>'© '.$saved['creator'].' — Used with permission. All rights reserved.']));
            return $saved;
        });
    }
    public function resume(string $species,array $input): array
    {
        $this->service()->guard();$current=$this->service()->one($species);
        if(!$current)throw new DomainException('missing');
        if((string)$current['revision']!==($input['revision']??null))throw new DomainException('conflict');
        return grassguideservice::unpack($this->store()->writePhotoBatch($species,(int)$current['revision'],[],'resume',$this->service()->actor()));
    }
}
