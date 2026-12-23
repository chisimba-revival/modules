<?php
/** Account grants use Entitlement Service; device credentials use Security's scoped API keys. */
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
class grassguidepremium extends ChisimbaObject
{
    public const SCOPE='grassguide:premium';
    public function init(){ $this->getObject('grassguideinput','grassguide'); }
    public function entitlement(string $userId): array
    {
        $user=$this->getObject('userservice','security')->findByUserId($userId);
        if(!$user||(int)($user['isactive']??0)!==1)throw new DomainException('forbidden');
        $expiry=0;$premium=false;$lifetime=false;
        foreach($this->getObject('entitlementservice','entitlement-service')->activeForUser($userId,null,500) as $grant){
            if($grant['entitlement_type']!=='premium'||$grant['resource_type']!=='app'||$grant['resource_id']!=='lowveld-grasses')continue;
            $premium=true;
            if(empty($grant['expires_at']))$lifetime=true;
            else $expiry=max($expiry,strtotime($grant['expires_at'].' UTC'));
        }
        return ['user_id'=>$userId,'username'=>(string)$user['username'],'premium'=>$premium,'lifetime'=>$premium&&$lifetime,'offline_until'=>$premium?min(time()+30*86400,$lifetime?PHP_INT_MAX:$expiry):0];
    }
    private function owner(): string
    {
        $this->getObject('grassguideservice','grassguide')->guard();
        $id=(string)$this->getObject('user','security')->userId();
        if(!$this->entitlement($id)['premium'])throw new DomainException('premium_required');
        return $id;
    }
    public function myChecklistMarkdown(): string
    {
        $ids=$this->getObject('grassguidestore','grassguide')->checkedSpeciesIds($this->owner());
        if(!$ids)return '';
        $checked=array_fill_keys($ids,true);
        $rows=$this->getObject('grassguideservice','grassguide')->all();
        return self::markdown(array_filter($rows,fn($row)=>isset($checked[$row['id']])));
    }
    /** Catalogue order is alphabetical. Keep each entry on one Markdown line. */
    public static function markdown(array $rows): string
    {
        $escape=static function(string $text): string {
            $text=preg_replace('/\s+/u',' ',trim($text));
            return htmlspecialchars(addcslashes($text,'\\*_[]`'),ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8');
        };
        $out='';
        foreach($rows as $row){
            $name=preg_replace('/ (subsp\.|ssp\.|var\.|f\.) /u','* $1 *',$escape($row['scientific_name']));
            $names=[];
            foreach(preg_split('/[\r\n,;]+/u',($row['common_name']??'')."\n".($row['other_names']??'')) as $raw){
                $common=$escape($raw);
                if($common!=='')$names[mb_strtolower($common)]??=$common;
            }
            $out.='- *'.$name.'*'.($names?' — '.implode(', ',$names):'')."\n";
        }
        return $out;
    }
    public function myProjects(): array
    {
        $store=$this->getObject('grassguidestore','grassguide');
        $records=$store->projectRecords($this->owner());
        if(!$records)return [];
        $species=array_column($this->getObject('grassguideservice','grassguide')->all(),null,'id');
        $aliases=$store->speciesAliases();
        $projects=[];
        foreach($records as $r){
            $key=hash('sha256',$r['list']);
            $id=$aliases[$r['species_id']]??$r['species_id'];
            $projects[$key]['name']=$r['list'];
            $projects[$key]['rows'][$id]['species']=$species[$id]??['scientific_name'=>'Unavailable species'];
            $projects[$key]['rows'][$id]['visits'][]=$r;
        }
        uasort($projects,fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
        foreach($projects as &$p){
            uasort($p['rows'],fn($a,$b)=>strnatcasecmp($a['species']['scientific_name'],$b['species']['scientific_name']));
            foreach($p['rows'] as &$row)usort($row['visits'],fn($a,$b)=>$b['observed_at']<=>$a['observed_at']);
        }
        return $projects;
    }
    public function projectMarkdown(string $key,bool $notes,bool $gps): string
    {
        $project=$this->myProjects()[$key]??null;
        if(!$project)throw new DomainException('invalid');
        $out='';
        foreach($project['rows'] as $row){
            $out.=self::markdown([$row['species']]);
            foreach($row['visits'] as $r){
                $parts=[];
                if($notes && $r['notes']!=='')$parts[]=htmlspecialchars(addcslashes(preg_replace('/\s+/u',' ',$r['notes']),'\\*_[]' . chr(96)),ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8');
                if($gps && ($l=$r['location']))$parts[]=sprintf('%.6F, %.6F (±%d m)',$l['latitude'],$l['longitude'],round($l['accuracy']));
                if($parts)$out.='  - '.gmdate('Y-m-d H:i',$r['observed_at']).' UTC — '.implode(' · ',$parts)."\n";
            }
        }
        return $out;
    }
    private static function noteChange(array $input): array
    {
        if(!is_string($input['id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$input['id'])||!is_string($input['notes']??null)||!is_string($input['previous']??null))throw new DomainException('invalid');
        $note=grassguideinput::text($input,'notes',1000);
        if(strlen(mb_convert_encoding($note,'UTF-16LE','UTF-8'))>2000)throw new DomainException('invalid');
        return ['id'=>$input['id'],'notes'=>str_replace(["\r\n","\r"],"\n",$note),'previous'=>grassguideinput::text($input,'previous',1000)];
    }
    public function saveProjectNote(string $key,array $input): void
    {
        $change=self::noteChange(['id'=>$input['visit']??null,'notes'=>$input['notes']??null,'previous'=>$input['previous']??null]);
        $change['project']=$key;
        $result=$this->getObject('grassguidestore','grassguide')->syncSightings($this->owner(),[],[$change]);
        if($result['note_conflicts'])throw new DomainException('conflict');
    }
    public function keys(): array
    {
        $id=$this->owner();$rows=$this->getObject('tokenauthservice','security')->listApiKeys($id);
        return array_values(array_filter($rows,fn($row)=>json_decode($row['scopes']??'[]',true)===[self::SCOPE]));
    }
    public function create(array $input): array
    {
        $id=$this->owner();$name=grassguideinput::text($input,'device_name',70,true);
        if(count($this->keys())>=20)throw new DomainException('premium_key_limit');
        return $this->getObject('tokenauthservice','security')->createApiKey($id,'Grass app: '.$name,[self::SCOPE]);
    }
    public function revoke(array $input): void
    {
        $id=$this->owner();$key=grassguideinput::text($input,'key_id',20,true);
        foreach($this->keys() as $row)if((string)$row['id']===$key){
            if(!$this->getObject('tokenauthservice','security')->revokeApiKey($id,(int)$key))throw new DomainException('conflict');
            return;
        }
        throw new DomainException('missing');
    }
    public function sightingsResponse(string $method,string $key,string $body): array
    {
        $headers=['Content-Type'=>'application/json; charset=UTF-8','Cache-Control'=>'no-store','Access-Control-Allow-Origin'=>'*','X-Content-Type-Options'=>'nosniff'];
        if($method==='OPTIONS')return ['status'=>204,'headers'=>$headers+['Access-Control-Allow-Methods'=>'POST, OPTIONS','Access-Control-Allow-Headers'=>'X-API-Key, Content-Type'],'body'=>''];
        if($method!=='POST')return ['status'=>405,'headers'=>$headers+['Allow'=>'POST, OPTIONS'],'body'=>'{"error":"method"}'];
        $auth=$this->response('GET',$key);if($auth['status']!==200)return $auth;
        $account=json_decode($auth['body'],true);
        if(!empty($account['purchase_only']))return ['status'=>403,'headers'=>$headers,'body'=>'{"error":"account_required_for_sync"}'];if(!$account['premium'])return ['status'=>403,'headers'=>$headers,'body'=>'{"error":"premium_required"}'];
        try{
            if(strlen($body)>65536)throw new DomainException('invalid');
            $input=json_decode($body,true,32,JSON_THROW_ON_ERROR);$records=$input['sightings']??null;
            if(!is_array($records)||!array_is_list($records)||count($records)>100)throw new DomainException('invalid');
            $clean=[];foreach($records as $record){
                if(!is_array($record))throw new DomainException('invalid');
                foreach(['id','species_id'] as $field)if(!is_string($record[$field]??null)||!preg_match('/^[a-f0-9]{32}$/D',$record[$field]))throw new DomainException('invalid');
                if(!is_int($record['observed_at']??null)||$record['observed_at']<946684800||$record['observed_at']>time()+86400)throw new DomainException('invalid');
                $location=$record['location']??null;
                if($location!==null){
                    if(!is_array($location))throw new DomainException('invalid');
                    foreach(['latitude'=>90,'longitude'=>180,'accuracy'=>100000] as $field=>$limit)if(!is_numeric($location[$field]??null)||!is_finite((float)$location[$field])||abs((float)$location[$field])>$limit||($field==='accuracy'&&$location[$field]<0))throw new DomainException('invalid');
                    $location=array_map(fn($v)=>(float)$v,array_intersect_key($location,array_flip(['latitude','longitude','accuracy'])));
                }
                $clean[]=['id'=>$record['id'],'species_id'=>$record['species_id'],'list'=>grassguideinput::text($record,'list',100,true),'notes'=>grassguideinput::text($record,'notes',1000),'observed_at'=>$record['observed_at'],'location'=>$location];
            }
            $changes=$input['note_changes']??[];
            if(!is_array($changes)||!array_is_list($changes)||count($changes)>5)throw new DomainException('invalid');
            foreach($changes as &$change){
                if(!is_array($change))throw new DomainException('invalid');
                $change=self::noteChange($change);
            }
            unset($change);
            $data=$this->getObject('grassguidestore','grassguide')->syncSightings($account['user_id'],$clean,$changes);
            return ['status'=>200,'headers'=>$headers,'body'=>json_encode($data,JSON_THROW_ON_ERROR)];
        }catch(DomainException|JsonException $e){return ['status'=>422,'headers'=>$headers,'body'=>'{"error":"invalid_sighting"}'];}
    }
    public function checklistResponse(string $method,string $key,string $body): array
    {
        $headers=['Content-Type'=>'application/json; charset=UTF-8','Cache-Control'=>'no-store','Access-Control-Allow-Origin'=>'*','X-Content-Type-Options'=>'nosniff'];
        if($method==='OPTIONS')return ['status'=>204,'headers'=>$headers+['Access-Control-Allow-Methods'=>'POST, OPTIONS','Access-Control-Allow-Headers'=>'X-API-Key, Content-Type'],'body'=>''];
        if($method!=='POST')return ['status'=>405,'headers'=>$headers+['Allow'=>'POST, OPTIONS'],'body'=>'{"error":"method"}'];
        $auth=$this->response('GET',$key);
        if($auth['status']!==200)return $auth;
        $account=json_decode($auth['body'],true);
        if(!empty($account['purchase_only']))return ['status'=>403,'headers'=>$headers,'body'=>'{"error":"account_required_for_sync"}'];
        if(!$account['premium'])return ['status'=>403,'headers'=>$headers,'body'=>'{"error":"premium_required"}'];
        try {
            if(strlen($body)>32768)throw new DomainException('request');
            $input=json_decode($body,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($input)||!is_string($input['device']??null)||!preg_match('/^[a-f0-9]{32}$/D',$input['device'])||!is_array($input['operations']??null)||!array_is_list($input['operations'])||count($input['operations'])>100)throw new DomainException('request');
            foreach($input['operations'] as $op)if(!is_array($op)||!is_int($op['seq']??null)||$op['seq']<1||$op['seq']>2147483647||!is_string($op['id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$op['id'])||!is_bool($op['checked']??null))throw new DomainException('request');
            $data=$this->getObject('grassguidestore','grassguide')->syncChecklist($account['user_id'],$input['device'],$input['operations']);
            return ['status'=>200,'headers'=>$headers,'body'=>json_encode($data,JSON_THROW_ON_ERROR)];
        }catch(DomainException|JsonException $e){return ['status'=>422,'headers'=>$headers,'body'=>'{"error":"invalid_checklist"}'];}
    }
    public function response(string $method,string $key): array
    {
        $headers=['Content-Type'=>'application/json; charset=UTF-8','Cache-Control'=>'no-store','Access-Control-Allow-Origin'=>'*','X-Content-Type-Options'=>'nosniff'];
        if($method==='OPTIONS')return ['status'=>204,'headers'=>$headers+['Access-Control-Allow-Methods'=>'GET, OPTIONS','Access-Control-Allow-Headers'=>'X-API-Key'],'body'=>''];
        if($method!=='GET')return ['status'=>405,'headers'=>$headers+['Allow'=>'GET, OPTIONS'],'body'=>'{"error":"method"}'];
        if(str_starts_with($key,'gpa_')){
            try{
                $config=$this->getObject('grassguidebilling','grassguide')->configuration();
                $data=$this->getObject('googleplayaccess','payment-service')->status($key,grassguidebilling::PACKAGE,$config['product_id'],$config['base_plan']);
                return ['status'=>200,'headers'=>$headers,'body'=>json_encode($data,JSON_THROW_ON_ERROR)];
            }catch(DomainException $e){return ['status'=>401,'headers'=>$headers,'body'=>'{"error":"activation_required"}'];}
        }
        $credential=strlen($key)<=256&&$key!==''?$this->getObject('tokenauthservice','security')->validateApiKeyDetailed($key):null;
        if(!$credential||$credential['scopes']!==[self::SCOPE])return ['status'=>401,'headers'=>$headers,'body'=>'{"error":"activation_required"}'];
        try{$data=$this->entitlement($credential['user_id']);}
        catch(DomainException $e){return ['status'=>403,'headers'=>$headers,'body'=>'{"error":"unavailable"}'];}
        return ['status'=>200,'headers'=>$headers,'body'=>json_encode($data,JSON_THROW_ON_ERROR)];
    }
    public function observationResponse(string $method,string $key,string $body): array
    {
        $headers=['Content-Type'=>'application/json; charset=UTF-8','Cache-Control'=>'no-store','Access-Control-Allow-Origin'=>'*','X-Content-Type-Options'=>'nosniff'];
        $reply=static fn($code,$text)=>['status'=>$code,'headers'=>$headers,'body'=>$text];
        if($method==='OPTIONS')return ['status'=>204,'headers'=>$headers+['Access-Control-Allow-Methods'=>'POST, OPTIONS','Access-Control-Allow-Headers'=>'X-API-Key, Content-Type'],'body'=>''];
        if($method!=='POST')return $reply(405,'{}');
        $auth=$this->response('GET',$key);
        if($auth['status']!==200)return $auth;
        $account=json_decode($auth['body'],true);
        if(empty($account['premium'])||empty($account['user_id']))return $reply(403,'{}');
        try{
            if(strlen($body)>8192)throw new DomainException('invalid');
            $input=json_decode($body,true,8,JSON_THROW_ON_ERROR);
            if(!is_array($input)||array_diff(array_keys($input),['species_id','observation']))throw new DomainException('invalid');
            $species=grassguideinput::text($input,'species_id',32,true);
            if(!preg_match('/^[a-f0-9]{32}$/D',$species))throw new DomainException('invalid');
            $text=grassguideinput::text($input,'observation',1000,true);
            $this->getObject('grassguidestore','grassguide')->submitObservation($account['user_id'],$species,$text);
            return $reply(200,'{"ok":true}');
        }catch(DomainException|JsonException $e){return $reply($e->getMessage()==='limit'?429:422,'{}');}
    }
}
