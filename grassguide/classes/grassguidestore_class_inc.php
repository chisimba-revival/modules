<?php
/** All persistence uses the shared checked dbTable boundary. */
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
class grassguidestore extends dbTable
{
    public function init($tableName = null, $pearDb = null, $errorCallback = 'globalPearErrorHandler') { parent::init('tbl_grassguide_species', $pearDb, $errorCallback); }
    /** Historical IDs remain valid for offline clients and immutable sighting records. */
    public function speciesAliases(): array
    {
        $aliases=[];
        foreach($this->all() as $row){$data=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);if(!empty($data['_merged_into']))$aliases[$row['id']]=$data['_merged_into'];}
        return $aliases;
    }
    public function canonicalIds(array $ids): array
    {
        $aliases=$this->speciesAliases();
        return array_values(array_unique(array_map(fn($id)=>$aliases[$id]??$id,$ids)));
    }
    /** Apply a reviewed, versioned plan atomically; retain source records as redirect archives. */
    public function reconcileTaxonomy(array $plan,string $actor,bool $apply=false): array
    {
        return $this->transactionWithSavepoint(function() use($plan,$actor,$apply){
            $rows=$this->selectExactPrepared('SELECT * FROM tbl_grassguide_species ORDER BY id FOR UPDATE');
            $byName=[];foreach($rows as $row)$byName[$row['scientific_name']]=$row;
            $report=['updated'=>0,'merged'=>0,'unresolved'=>0,'already_applied'=>0,'absent'=>0];$pending=[];
            foreach($plan['entries'] as $entry){
                $row=$byName[$entry['original_name']]??null;
                // Renamed records retain their seed key; manually added records retain the audit marker.
                if(!$row)foreach($rows as $candidate){$d=json_decode($candidate['payload'],true);if(($d['_taxonomy']['original_name']??'')===$entry['original_name']){$row=$candidate;break;}}
                if(!$row){$report['absent']++;continue;}
                $data=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
                if(!empty($data['_taxonomy']['regional_treatment'])||($data['_taxonomy']['version']??'')===$plan['version']){$report['already_applied']++;continue;}
                if($row['scientific_name']!==$entry['original_name']||$data['authority']!==$entry['original_authority'])throw new DomainException('taxonomy_changed: '.$entry['original_name']);
                $target=$byName[$entry['name']]??null;
                $pending[]=[$row,$entry,$target&&$target['id']!==$row['id']?$target['id']:null];
            }
            // Resolve canonical records before folding synonyms into them.
            usort($pending,fn($a,$b)=>(bool)$a[2]<=>(bool)$b[2]);
            foreach($pending as [$row,$entry,$targetId]){
                $data=json_decode(($this->one($row['id']))['payload'],true,32,JSON_THROW_ON_ERROR);
                $data['_taxonomy']=['version'=>$plan['version'],'original_name'=>$entry['original_name'],'status'=>$entry['status'],'accepted_name'=>$entry['name'],'powo_id'=>$entry['powo_id']];
                if($targetId){
                    $report['merged']++;
                    if(!$apply)continue;
                    $target=$this->one($targetId);$td=json_decode($target['payload'],true,32,JSON_THROW_ON_ERROR);
                    $td['synonyms']=implode("\n",array_unique(array_filter(array_merge(explode("\n",$td['synonyms']),explode("\n",$data['synonyms']),[$entry['original_name']]))));
                    $td['_manual_fields']['synonyms']=true;
                    if(!empty($data['_block_nc_images']))$td['_block_nc_images']=true;
                    if(empty($td['representative_image'])&&!empty($data['representative_image']))$td['representative_image']=$data['representative_image'];
                    $this->writeSpecies($targetId,(int)$target['revision'],$td,$actor);
                    // Media IDs and content do not change: rights fingerprints and stored-file links survive.
                    $this->executeExactPrepared('UPDATE tbl_grassguide_media SET species_id=?,revision=revision+1,updated_at=? WHERE species_id=?',[$targetId,gmdate('Y-m-d H:i:s'),$row['id']]);
                    $data['_merged_into']=$targetId;$data['state']='archived';
                    $this->audit($targetId,$actor,'taxonomy_merged',['source_id'=>$row['id'],'source'=>$data]);
                }else{
                    $report['updated']++;if($entry['status']==='unresolved')$report['unresolved']++;
                    if(!$apply)continue;
                    if($entry['name']!==$row['scientific_name'])$data['synonyms']=implode("\n",array_unique(array_filter(array_merge(explode("\n",$data['synonyms']),[$row['scientific_name']]))));
                    [$data['genus'],$data['epithet']]=explode(' ',$entry['name'],2);
                    $data['authority']=$entry['authority'];$data['powo_id']=$entry['powo_id'];
                    if($entry['status']==='accepted')foreach(['authority','powo_id'] as $field)$data['_field_sources'][$field]=['provider'=>'kew','url'=>'https://powo.science.kew.org/taxon/'.$entry['powo_id'],'licence'=>'CC-BY','citation'=>$plan['source'].'. Reviewed name reconciliation.','retrieved_at'=>$plan['version']];
                    elseif($data['state']==='reviewed')$data['state']='draft';
                    $data['taxonomy_checked']=$plan['version'];$data['taxonomy_review']=$entry['status']==='accepted'?'reviewed':'pending';
                    $data['taxonomy_source']=$plan['source'].'. Checked '.$plan['version'].($entry['status']==='unresolved'?'; unresolved name — retained for review.':'; https://powo.science.kew.org/taxon/'.$entry['powo_id']);
                    foreach(['authority','powo_id','synonyms','taxonomy_checked','taxonomy_review','taxonomy_source'] as $key)$data['_manual_fields'][$key]=true;
                }
                $current=$this->one($row['id']);$this->writeSpecies($row['id'],(int)$current['revision'],$data,$actor);
            }
            return $report;
        });
    }
    /** Restore reviewed regional concepts without guessing the identity of later observations. */
    public function applyRegionalTaxonomy(array $plan,string $actor,bool $apply=false): array
    {
        return $this->transactionWithSavepoint(function() use($plan,$actor,$apply){
            $rows=$this->selectExactPrepared('SELECT * FROM tbl_grassguide_species ORDER BY id FOR UPDATE');
            $byName=array_column($rows,null,'scientific_name');$owners=[];
            foreach($this->selectExactPrepared('SELECT species_id,snapshot FROM tbl_grassguide_audit WHERE action=? ORDER BY created_at,id',['media_saved']) as $event){$mid=json_decode($event['snapshot'],true)['id']??'';if($mid&&!isset($owners[$mid]))$owners[$mid]=$event['species_id'];}
            $report=['restored'=>0,'updated'=>0,'media_returned'=>0,'already_applied'=>0,'absent'=>0];
            foreach($plan['entries'] as $entry){
                $row=$byName[$entry['name']]??null;if(!$row){$report['absent']++;continue;}
                $data=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
                if(($data['_taxonomy']['regional_treatment']['version']??'')===$plan['version']){$report['already_applied']++;continue;}
                $target=$data['_merged_into']??null;
                if($target){
                    if(!isset($byName[$plan['powo_name']])||$target!==$byName[$plan['powo_name']]['id'])throw new DomainException('unexpected_merge');
                    $report['restored']++;$data['state']='draft';unset($data['_merged_into']);
                    // Earliest media audit establishes ownership before the merge. Later edits remain intact.
                    foreach($this->mediaFor($target) as $media){
                        if(($owners[$media['id']]??null)!==$row['id'])continue;$report['media_returned']++;
                        if($apply){$this->executeExactPrepared('UPDATE tbl_grassguide_media SET species_id=?,revision=revision+1,updated_at=? WHERE id=? AND species_id=?',[$row['id'],gmdate('Y-m-d H:i:s'),$media['id'],$target]);$this->audit($row['id'],$actor,'taxonomy_media_returned',['id'=>$media['id'],'from'=>$target]);}
                    }
                }else $report['updated']++;
                $related=[];foreach($entry['related_names'] as $name)if(isset($byName[$name]))$related[]=['id'=>$byName[$name]['id'],'name'=>$name];
                $data['_taxonomy']['status']='accepted';$data['_taxonomy']['accepted_name']=$entry['name'];
                $data['powo_id']=$plan['powo_id'];$data['_taxonomy']['powo_id']=$plan['powo_id'];
                $data['_taxonomy']['regional_treatment']=['version'=>$plan['version'],'note'=>$entry['note'],'source'=>$plan['source'],'source_url'=>$plan['url'],'powo_name'=>$plan['powo_name'],'powo_id'=>$plan['powo_id'],'related'=>$related];
                foreach($entry['fields'] as $field=>$value){
                    // Keep genuine human morphology edits, but replace imported broad-concept text.
                    if($field!=='synonyms'&&!empty($data['_manual_fields'][$field]))continue;
                    $data[$field]=$value;$data['_manual_fields'][$field]=true;
                    $data['_field_sources'][$field]=['provider'=>'editorial','url'=>$plan['url'],'licence'=>'CC-BY-4.0','citation'=>'Original concise field summary (not source text). Basis: '.$plan['source'],'retrieved_at'=>gmdate('c')];
                }
                if($entry['name']==='Eragrostis rigidior'&&!str_contains($data['other_names'],'Breëkrulblaar'))$data['other_names'].="\nBreëkrulblaar";
                $data['taxonomy_review']='reviewed';$data['taxonomy_checked']='2026-11-30';$data['taxonomy_source']=$entry['note'].' '.$plan['source'];
                foreach(['taxonomy_source','taxonomy_review','taxonomy_checked','other_names','powo_id','authority'] as $field)$data['_manual_fields'][$field]=true;
                if(!empty($data['representative_image'])){$cover=$this->mediaOne($data['representative_image']);if(!$cover||$cover['species_id']!==$row['id'])$data['representative_image']='';}
                if($apply){$this->writeSpecies($row['id'],(int)$row['revision'],$data,$actor);$this->audit($row['id'],$actor,'regional_taxonomy_applied',['version'=>$plan['version']]);}
            }
            if($apply&&($report['restored']||$report['updated']))foreach($plan['entries'] as $entry){
                if(!isset($byName[$entry['name']]))continue;$row=$this->one($byName[$entry['name']]['id']);$d=json_decode($row['payload'],true);
                if(!empty($d['representative_image'])){$m=$this->mediaOne($d['representative_image']);if(!$m||$m['species_id']!==$row['id']){$d['representative_image']='';$this->writeSpecies($row['id'],(int)$row['revision'],$d,$actor);}}
            }
            return $report;
        });
    }
    /** Read only the latest ticks, without registering a device or replaying operations. */
    public function checkedSpeciesIds(string $owner): array
    {
        $rows=$this->selectExactPrepared('SELECT payload FROM tbl_grassguide_checklists WHERE user_id=? ORDER BY updated_at DESC LIMIT 1',[$owner]);
        if(!$rows)return [];
        return $this->canonicalIds(json_decode($rows[0]['payload'],true,512,JSON_THROW_ON_ERROR)['ids']);
    }
    /** Serialise per account; device sequence numbers make lost-response retries harmless. */
    public function syncChecklist(string $userId,string $device,array $operations): array
    {
        return $this->transactionWithSavepoint(function() use($userId,$device,$operations) {
            $this->executeExactPrepared('INSERT INTO tbl_grassguide_checklists (user_id,payload,updated_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE user_id=user_id',[$userId,'{"ids":[],"devices":{}}',gmdate('Y-m-d H:i:s')]);
            $row=$this->selectExactPrepared('SELECT payload FROM tbl_grassguide_checklists WHERE user_id=? FOR UPDATE',[$userId])[0];
            $data=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
            $data['ids']=$this->canonicalIds($data['ids']);$aliases=$this->speciesAliases();
            $last=$data['devices'][$device]??0;
            if(!isset($data['devices'][$device])&&count($data['devices'])>=128)throw new DomainException('device_limit');
            foreach($operations as $op){
                if($op['seq']<=$last)continue;
                if($op['seq']!==$last+1)throw new DomainException('sequence');
                $op['id']=$aliases[$op['id']]??$op['id'];
                if($op['checked']&&!$this->one($op['id']))throw new DomainException('species');
                $data['ids']=array_values(array_diff($data['ids'],[$op['id']]));
                if($op['checked'])$data['ids'][]=$op['id'];
                $last=$op['seq'];
            }
            $data['devices'][$device]=$last;sort($data['ids']);
            $this->executeExactPrepared('UPDATE tbl_grassguide_checklists SET payload=?,updated_at=? WHERE user_id=?',[json_encode($data,JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s'),$userId]);
            return ['user_id'=>$userId,'ids'=>$data['ids'],'acknowledged'=>$last];
        });
    }
    /** Immutable sighting IDs make offline retries safe; coordinates remain account-private. */
    private static function effectiveVisits(array $data): array
    {
        $visits=$data['sightings']??[];
        foreach($data['sighting_notes']??[] as $id=>$text)if(isset($visits[$id]))$visits[$id]['notes']=$text;
        return array_values($visits);
    }
    public function projectRecords(string $userId): array
    {
        $row=$this->selectExactPrepared('SELECT payload FROM tbl_grassguide_checklists WHERE user_id=?',[$userId])[0]??null;
        return $row?self::effectiveVisits(json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR)):[];
    }
    public function syncSightings(string $userId,array $records,array $changes=[]): array
    {
        return $this->transactionWithSavepoint(function() use($userId,$records,$changes){
            $this->executeExactPrepared('INSERT INTO tbl_grassguide_checklists (user_id,payload,updated_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE user_id=user_id',[$userId,'{"ids":[],"devices":{}}',gmdate('Y-m-d H:i:s')]);
            $row=$this->selectExactPrepared('SELECT payload FROM tbl_grassguide_checklists WHERE user_id=? FOR UPDATE',[$userId])[0];
            $data=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);$data['sightings']=$data['sightings']??[];
            foreach($records as $record){
                $id=$record['id'];
                if(isset($data['sightings'][$id])){if($data['sightings'][$id]!=$record)throw new DomainException('conflict');continue;}
                if(count($data['sightings'])>=10000||!$this->one($record['species_id']))throw new DomainException('invalid');
                $data['sightings'][$id]=$record;$data['ids'][]=$record['species_id'];
            }
            // Preserve immutable originals for clients retrying an upload after a lost response.
            $conflicts=[];
            foreach($changes as $change){
                $id=$change['id'];
                $visit=$data['sightings'][$id]??null;
                if(!$visit || (isset($change['project']) && hash('sha256',$visit['list'])!==$change['project']))throw new DomainException('invalid');
                $old=$data['sighting_notes'][$id]??$visit['notes'];
                if($old===$change['notes'])continue;
                $normal=static fn($s)=>str_replace(["\r\n","\r"],"\n",$s);
                if($normal($old)!==$normal($change['previous'])){$conflicts[]=$id;continue;}
                $data['sighting_notes'][$id]=$change['notes'];
            }
            $data['ids']=$this->canonicalIds($data['ids']);sort($data['ids']);
            $this->executeExactPrepared('UPDATE tbl_grassguide_checklists SET payload=?,updated_at=? WHERE user_id=?',[json_encode($data,JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s'),$userId]);
            return ['user_id'=>$userId,'sightings'=>self::effectiveVisits($data),'note_conflicts'=>$conflicts,'ids'=>$data['ids']];
        });
    }
    public function rightsAll(): array { return $this->selectExactPrepared('SELECT * FROM tbl_grassguide_rights ORDER BY target'); }
    public function rightsOne(string $target): ?array { return $this->selectExactPrepared('SELECT * FROM tbl_grassguide_rights WHERE target=?',[$target])[0] ?? null; }
    public function writeRights(string $target,int $revision,array $data,string $actor,string $species): array
    {
        return $this->transactionWithSavepoint(function() use($target,$revision,$data,$actor,$species) {
            $old=$this->rightsOne($target);
            if (($old && (int)$old['revision']!==$revision) || (!$old && $revision!==0)) throw new DomainException('conflict');
            $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE); $now=gmdate('Y-m-d H:i:s');
            if($old) {
                if($this->executeExactPrepared('UPDATE tbl_grassguide_rights SET payload=?,revision=revision+1,updated_at=?,updated_by=? WHERE target=? AND revision=?',[$json,$now,$actor,$target,$revision])!==1)throw new DomainException('conflict');
            } else $this->executeExactPrepared('INSERT INTO tbl_grassguide_rights (id,target,payload,revision,updated_at,updated_by) VALUES (?,?,?,1,?,?)',[md5($target),$target,$json,$now,$actor]);
            $this->audit($species,$actor,$target==='publication'?'publication_saved':'rights_saved',['target'=>$target,'rights'=>$data]);
            return $this->rightsOne($target);
        });
    }
    public function all(): array { return $this->selectExactPrepared('SELECT * FROM tbl_grassguide_species ORDER BY scientific_name'); }
    public function one(string $id): ?array { return $this->selectExactPrepared('SELECT * FROM tbl_grassguide_species WHERE id=?', [$id])[0] ?? null; }
    public function mediaAll(): array { return $this->selectExactPrepared('SELECT * FROM tbl_grassguide_media ORDER BY species_id,created_at,id'); }
    public function inaturalistMatches(): array
    { return $this->selectExactPrepared('SELECT species_id,result_json FROM tbl_grassguide_jobs WHERE provider=? AND status=?',['inaturalist','done']); }
    public function mediaFor(string $id): array { return $this->selectExactPrepared('SELECT * FROM tbl_grassguide_media WHERE species_id=? ORDER BY created_at,id', [$id]); }
    public function mediaOne(string $id): ?array { return $this->selectExactPrepared('SELECT * FROM tbl_grassguide_media WHERE id=?', [$id])[0] ?? null; }
    public function history(string $id): array { return $this->selectExactPrepared('SELECT actor,action,created_at FROM tbl_grassguide_audit WHERE species_id=? ORDER BY created_at DESC,id DESC LIMIT 20', [$id]); }
    public function audit(string $species, string $actor, string $action, array $snapshot): void
    {
        $this->executeExactPrepared('INSERT INTO tbl_grassguide_audit (id,species_id,actor,action,snapshot,created_at) VALUES (?,?,?,?,?,?)', [bin2hex(random_bytes(16)), $species, $actor, $action, json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), gmdate('Y-m-d H:i:s')]);
    }
    public function writeSpecies(string $id, int $revision, array $data, string $actor, string $sourceKey = ''): array
    {
        return $this->transactionWithSavepoint(function () use ($id, $revision, $data, $actor, $sourceKey) {
            $current = $this->one($id);
            if (($current && (int)$current['revision'] !== $revision) || (!$current && $revision !== 0)) throw new DomainException('conflict');
            $name = $data['genus'].' '.$data['epithet'];
            if ($this->selectExactPrepared('SELECT id FROM tbl_grassguide_species WHERE scientific_name=? AND id<>?', [$name, $id])) throw new DomainException('duplicate');
            $payload = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $now = gmdate('Y-m-d H:i:s');
            if ($current) {
                $affected = $this->executeExactPrepared('UPDATE tbl_grassguide_species SET scientific_name=?,payload=?,revision=revision+1,updated_at=?,updated_by=? WHERE id=? AND revision=?', [$name,$payload,$now,$actor,$id,$revision]);
                if ($affected !== 1) throw new DomainException('conflict');
            } else {
                $this->executeExactPrepared('INSERT INTO tbl_grassguide_species (id,scientific_name,source_key,payload,revision,updated_at,updated_by) VALUES (?,?,?,?,1,?,?)', [$id,$name,$sourceKey ?: null,$payload,$now,$actor]);
            }
            $this->audit($id,$actor,$current ? 'species_saved' : 'species_created', $data);
            return $this->one($id);
        });
    }
    public function importSeed(array $rows, string $actor, string $hash): int
    {
        return $this->transaction(function () use ($rows,$actor,$hash) {
            $count = 0;$imported=[];
            foreach ($rows as $name=>$data) {
                $key = 'lowveld-v4:'.$name;
                if ($this->selectExactPrepared('SELECT id FROM tbl_grassguide_species WHERE source_key=? OR scientific_name=?', [$key,$name])) continue;
                $id = substr(hash('sha256', $key), 0, 32);
                $this->executeExactPrepared('INSERT INTO tbl_grassguide_species (id,scientific_name,source_key,payload,revision,updated_at,updated_by) VALUES (?,?,?,?,1,?,?)', [$id,$name,$key,json_encode($data,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),gmdate('Y-m-d H:i:s'),$actor]);
                $this->audit($id,$actor,'seed_imported',['sha256'=>$hash,'original'=>$data]);
                $imported[]=$name;
                $count++;
            }
            if($imported){
                $plan=json_decode(file_get_contents(dirname(__DIR__).'/data/powo-reconciliation-20261127.json'),true,64,JSON_THROW_ON_ERROR);
                $plan['entries']=array_values(array_filter($plan['entries'],fn($entry)=>in_array($entry['original_name'],$imported,true)));
                $this->reconcileTaxonomy($plan,$actor,true);
                $regional=json_decode(file_get_contents(dirname(__DIR__).'/data/regional-eragrostis-20261130.json'),true,64,JSON_THROW_ON_ERROR);
                $regional['entries']=array_values(array_filter($regional['entries'],fn($entry)=>in_array($entry['name'],$imported,true)));
                $this->applyRegionalTaxonomy($regional,$actor,true);
            }
            return $count;
        });
    }
    /** Retain tombstones so provider imports cannot restore removed photographs. */
    public function excludeMediaBatch(string $species, array $revisions, string $actor): void
    {
        $this->transactionWithSavepoint(function() use($species,$revisions,$actor){
            if(!$this->selectExactPrepared('SELECT id FROM tbl_grassguide_species WHERE id=? FOR UPDATE',[$species]))throw new DomainException('missing');
            foreach($revisions as $id=>$revision){
                $row=$this->mediaOne($id);
                if(!$row||$row['species_id']!==$species||(int)$row['revision']!==$revision)throw new DomainException('conflict');
                $data=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
                if($data['kind']!=='image'||$data['state']==='excluded')throw new DomainException('invalid');
                $data['state']='excluded';
                $data['exclusion_reason']='Removed in a batch by the administrator; do not reload for this species.';
                $this->writeMedia($species,$id,$revision,$data,$actor);
            }
        });
    }
    public function writeMedia(string $species, string $id, int $revision, array $data, string $actor): array
    {
        return $this->transactionWithSavepoint(function () use ($species,$id,$revision,$data,$actor) {
            if (!$this->selectExactPrepared('SELECT id FROM tbl_grassguide_species WHERE id=? FOR UPDATE',[$species])) throw new DomainException('missing');
            $current = $this->mediaOne($id);
            if (($current && ($current['species_id'] !== $species || (int)$current['revision'] !== $revision)) || (!$current && $revision !== 0)) throw new DomainException('conflict');
            $payload = json_encode($data,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $now = gmdate('Y-m-d H:i:s');
            if ($current) {
                if ($this->executeExactPrepared('UPDATE tbl_grassguide_media SET payload=?,revision=revision+1,updated_at=? WHERE id=? AND revision=? AND species_id=?', [$payload,$now,$id,$revision,$species]) !== 1) throw new DomainException('conflict');
            } else {
                $this->executeExactPrepared('INSERT INTO tbl_grassguide_media (id,species_id,payload,revision,created_at,updated_at) VALUES (?,?,?,1,?,?)', [$id,$species,$payload,$now,$now]);
            }
            $this->audit($species,$actor,'media_saved',['id'=>$id,'media'=>$data]);
            return $this->mediaOne($id);
        });
    }
    /** Species row lock serialises replacement with in-flight provider imports. */
    public function writePhotoBatch(string $species,int $revision,array $media,string $mode,string $actor,?array $regions=null): array
    {
        $this->getObject('grassguiderights','grassguide');
        return $this->transactionWithSavepoint(function() use($species,$revision,$media,$mode,$actor,$regions) {
            $row=$this->selectExactPrepared('SELECT * FROM tbl_grassguide_species WHERE id=? FOR UPDATE',[$species])[0]??null;
            if(!$row)throw new DomainException('missing');
            if((int)$row['revision']!==$revision)throw new DomainException('conflict');
            $data=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
            if($data['state']==='archived')throw new DomainException('missing');
            if($regions!==null && $regions!==($data['regions']??['lowveld'])){
                $data['regions']=$regions;
                $data['_manual_fields']['regions']=true;
            }
            foreach($media as $id=>$image)$this->writeMedia($species,$id,0,$image,$actor);
            if($mode==='replace_nc') {
                foreach($this->mediaFor($species) as $old){
                    $m=json_decode($old['payload'],true,32,JSON_THROW_ON_ERROR);
                    if($m['kind']!=='image'||$m['state']!=='active'||grassguiderights::licence($m['licence'])!=='nc')continue;
                    $m['state']='archived';$this->writeMedia($species,$old['id'],(int)$old['revision'],$m,$actor);
                }
                $data['_block_nc_images']=true;
            } elseif($mode==='resume')$data['_block_nc_images']=false;
            return $this->writeSpecies($species,$revision,$data,$actor);
        });
    }
    public function queueEnrichment(): int
    {
        return $this->transaction(function () {
            $count=0;$providerDue=[];$now=gmdate('Y-m-d H:i:s');$stale=gmdate('Y-m-d H:i:s',time()-30*86400);
            foreach($this->all() as $row) {
                $data=json_decode($row['payload'],true);if(($data['state'] ?? '')==='archived')continue;
                foreach(array_keys(grassguideproviders::HOSTS) as $provider) {
                    $providerDue[$provider]??=max($now,(string)($this->selectExactPrepared('SELECT MAX(due_at) AS due_at FROM tbl_grassguide_jobs WHERE provider=? AND due_at>? AND last_error LIKE ?',[$provider,$now,'%provider paused%'])[0]['due_at']??''));
                    $due=$providerDue[$provider];
                    $id=md5($row['id'].':'.$provider);
                    // No reset of active/retry jobs: their provider cooldown must survive clicks.
                    $old=$this->selectExactPrepared('SELECT * FROM tbl_grassguide_jobs WHERE id=?',[$id])[0] ?? null;
                    $cached=$old?json_decode($old['result_json'],true):[];
                    $newMatcher=in_array($provider,['kew','grassbase','wikipedia','inaturalist','commons'],true)&&($cached['matching_version']??0)!==grassguideproviders::MATCHING_VERSION;
                    $newNames=in_array($provider,['grassbase','wikipedia','inaturalist','commons'],true)&&($cached['name_key']??'')!==grassguideproviders::nameKey(grassguideservice::unpack($row));
                    $lostPhoto=$provider==='commons'&&($cached['skipped']??'')==='existing_image'&&!array_filter($this->mediaFor($row['id']),fn($m)=>($p=json_decode($m['payload'],true))&&($p['kind']??'')==='image'&&($p['state']??'')==='active');
                    if(!$old) {
                        $count+=$this->executeExactPrepared('INSERT IGNORE INTO tbl_grassguide_jobs (id,species_id,provider,status,due_at,updated_at,attempts,result_json,last_error) VALUES (?,?,?,\'queued\',?,?,0,\'{}\',\'\')',[$id,$row['id'],$provider,$due,$now]);
                    } elseif(in_array($old['status'],['done','unmatched'],true) && ($lostPhoto || $newMatcher || $newNames || ($cached['name']??'')!==$row['scientific_name'] || $old['updated_at']<$stale || ($provider==='inaturalist' && $old['status']==='done' && !isset(json_decode($old['result_json'],true)['photo_grades'])) || ($provider==='grassbase' && !array_key_exists('key_features',json_decode($old['result_json'],true)['fields']??[]) && $old['status']==='done'))) {
                        $count+=$this->executeExactPrepared('UPDATE tbl_grassguide_jobs SET status=\'queued\',due_at=?,attempts=0,last_error=\'\' WHERE id=? AND status=? AND updated_at=?',[$due,$id,$old['status'],$old['updated_at']]);
                    }
                }
            }
            return $count;
        });
    }
    /** Only the exact current-name GBIF match identifier may enter the public bundle. */
    public function matchedGbifKey(string $species,string $name): string
    {
        $row=$this->selectExactPrepared('SELECT result_json FROM tbl_grassguide_jobs WHERE species_id=? AND provider=? AND status=?',[$species,'gbif','done'])[0]??null;
        $r=$row?json_decode($row['result_json'],true):null;
        $key=(string)($r['identifier']??'');
        return !empty($r['matched'])&&($r['name']??'')===$name&&preg_match('/^[1-9][0-9]{0,12}$/D',$key)?$key:'';
    }
    public function enrichmentJobs(?string $species=null): array
    {
        return $species===null?$this->selectExactPrepared('SELECT provider,status,COUNT(*) AS total FROM tbl_grassguide_jobs GROUP BY provider,status ORDER BY provider,status'):$this->selectExactPrepared('SELECT provider,status,last_error,updated_at,due_at FROM tbl_grassguide_jobs WHERE species_id=? ORDER BY provider',[$species]);
    }
    public function enrichmentErrors(): array
    { return $this->selectExactPrepared('SELECT provider,last_error,COUNT(*) AS total,MIN(due_at) AS next_attempt FROM tbl_grassguide_jobs WHERE last_error<>\'\' GROUP BY provider,last_error ORDER BY provider'); }
    /** Caller owns the per-provider database lock. Every completed result is cached. */
    public function nextEnrichment(string $provider): ?array
    {
        $dependency=$provider==='commons'?" AND EXISTS (SELECT 1 FROM tbl_grassguide_jobs AS source_job WHERE source_job.species_id=tbl_grassguide_jobs.species_id AND source_job.provider='inaturalist' AND source_job.status IN ('done','unmatched'))":'';
        $row=$this->selectExactPrepared('SELECT * FROM tbl_grassguide_jobs WHERE provider=? AND status IN (\'queued\',\'retry\',\'running\') AND due_at<=?'.$dependency.' ORDER BY (status=\'running\') DESC,due_at,id LIMIT 1',[$provider,gmdate('Y-m-d H:i:s')])[0] ?? null;
        if(!$row)return null;
        $this->executeExactPrepared('UPDATE tbl_grassguide_jobs SET status=\'running\',attempts=attempts+1,updated_at=? WHERE id=?',[gmdate('Y-m-d H:i:s'),$row['id']]);
        $row['attempts']=(int)$row['attempts']+1;return $row;
    }
    public function failEnrichment(array $job,int $status,int $retryAfter,string $reason=''): void
    {
        $blocked=in_array($status,[401,403,429],true);
        $delay=max($retryAfter,$status===403 || $status===401?86400:($status===429?60:min(21600,60*(2**min(8,$job['attempts'])))));
        // Never shorten Retry-After. Other jobs for this provider share its cooldown.
        $due=gmdate('Y-m-d H:i:s',time()+$delay);$state=$job['attempts']>=4?'failed':'retry';
        $error=$reason ?: ('HTTP '.$status.($blocked?' — provider paused':' — request failed'));
        $this->transaction(function() use($job,$blocked,$due,$state,$error) {
            $this->executeExactPrepared('UPDATE tbl_grassguide_jobs SET status=?,due_at=?,last_error=?,updated_at=? WHERE id=?',[$state,$due,$error,gmdate('Y-m-d H:i:s'),$job['id']]);
            if($blocked)$this->executeExactPrepared('UPDATE tbl_grassguide_jobs SET due_at=?,last_error=? WHERE provider=? AND status IN (\'queued\',\'retry\') AND due_at<?',[$due,$error,$job['provider'],$due]);
        });
    }
    public function applyEnrichment(array $job,array $result): void
    {
        $this->getObject('grassguiderights','grassguide');
        $this->transaction(function() use($job,$result) {
            // Cross-provider workers serialize content merging, while HTTP runs outside transactions.
            $row=$this->selectExactPrepared('SELECT * FROM tbl_grassguide_species WHERE id=? FOR UPDATE',[$job['species_id']])[0] ?? null;
            if(!$row)throw new DomainException('missing');
            $data=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
            if($row['scientific_name']!==$result['name'])throw new DomainException('renamed_during_fetch');
            if($data['state']!=='archived') {
                $provider=$job['provider'];$before=$data;
                if($provider==='kew'&&isset($result['taxonomy'])){if(!empty($data['_taxonomy']['regional_treatment']))$data['_taxonomy']['latest_powo_check']=$result['taxonomy'];else $data['_taxonomy']=array_replace($data['_taxonomy']??[],$result['taxonomy']);}
                foreach($result['fields'] as $key=>$value) {
                    if(!empty($data['_manual_fields'][$key]))continue;
                    $owner=$data['_field_sources'][$key]['provider'] ?? null;
                    $previous=$data['_imported_values'][$key] ?? null;
                    $empty=($data[$key] ?? '')==='' || ($data[$key] ?? [])===[];
                    $ownedUnchanged=$owner!==null && ($data[$key] ?? null)===$previous;
                    $preferred=$provider==='grassbase' && in_array($owner,['wikipedia','gbif'],true) && in_array($key,['description','diagnostic','key_features','heads','awns','trait_source'],true);
                    if(!$empty && !($ownedUnchanged && ($owner===$provider || $preferred)))continue;
                    $data[$key]=$value;$data['_imported_values'][$key]=$value;$data['_field_sources'][$key]=$result['sources'][$key];
                }
                // Validate provider content through the same input contract as manual edits.
                $validated=grassguideinput::species($data);
                $data=array_merge($data,$validated);
                if($data!==$before)$this->writeSpecies($row['id'],(int)$row['revision'],$data,'grassguide-worker');
                // A manual upload or another provider may have finished during the fetch.
                $fallbackFilled=$provider==='commons'&&count(array_filter($this->mediaFor($row['id']),fn($m)=>($p=json_decode($m['payload'],true))&&($p['kind']??'')==='image'&&($p['state']??'')==='active'))>0;
                foreach($fallbackFilled?[]:$result['media'] as $media) {
                    if(!empty($data['_block_nc_images'])&&grassguiderights::licence($media['licence']??'')==='nc')continue;
                    $id=md5($row['id'].':'.$media['external_id']);
                    // Match moved photos and exclusion tombstones even when provider IDs or URL sizes differ.
                    $blocked=false;foreach($this->mediaFor($row['id']) as $existing){$m=json_decode($existing['payload'],true);if((($m['state']??'')==='excluded'||(!empty($m['_external_id'])&&$existing['id']!==md5($row['id'].':'.$m['_external_id'])))&&grassguideproviders::samePhoto($m,$media)){$blocked=true;break;}}
                    if($blocked||$this->mediaOne($id))continue;
                    $this->writeMedia($row['id'],$id,0,grassguideinput::media($media)+['_provider'=>$provider,'_external_id'=>$media['external_id']],'grassguide-worker');
                }
            }
            if($job['provider']==='inaturalist'&&$data['state']!=='archived')foreach($this->mediaFor($row['id']) as $existing){
                $m=json_decode($existing['payload'],true);$photo=grassguideproviders::photoId($m);
                if(($m['state']??'')!=='active'||!isset($result['photo_grades'][$photo]))continue;
                $metadata=$result['photo_grades'][$photo];
                if(($m['_inat']??null)===$metadata)continue;
                $m['_inat']=$metadata;$this->writeMedia($row['id'],$existing['id'],(int)$existing['revision'],$m,'grassguide-worker');
            }
            $this->executeExactPrepared('UPDATE tbl_grassguide_jobs SET status=?,result_json=?,last_error=\'\',updated_at=? WHERE id=?',[$result['matched']?'done':'unmatched',json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),gmdate('Y-m-d H:i:s'),$job['id']]);
        });
    }
    public function submitObservation(string $sender,string $species,string $text): void
    {
        $this->transactionWithSavepoint(function() use($sender,$species,$text){
            $row=$this->one($species);
            if(!$row||json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR)['state']==='archived')throw new DomainException('invalid');
            $day=gmdate('Y-m-d');
            $author=hash('sha256','grass-tip:'.$day.':'.$sender);
            $id=hash('sha256',$author.$species.$text);
            if($this->selectExactPrepared('SELECT id FROM tbl_grassguide_observations WHERE id=?',[$id]))return;
            $n=$this->selectExactPrepared('SELECT COUNT(*) AS n FROM tbl_grassguide_observations WHERE submitter=?',[$author])[0];
            if((int)$n['n']>=30)throw new DomainException('limit');
            $this->executeExactPrepared('INSERT INTO tbl_grassguide_observations (id,species_id,submitter,observation,status,created_at) VALUES (?,?,?,?,?,?)',
                [$id,$species,$author,$text,'pending',gmdate('Y-m-d H:i:s')]);
        });
    }
    public function pendingObservations(): array
    {
        return $this->selectExactPrepared("SELECT o.id,o.species_id,o.observation,o.created_at,s.scientific_name FROM tbl_grassguide_observations o JOIN tbl_grassguide_species s ON s.id=o.species_id WHERE o.status='pending' ORDER BY o.created_at,o.id LIMIT 100");
    }
    public function decideObservation(string $id,string $species,string $action,int $revision,string $guidance,string $actor): void
    {
        $this->transactionWithSavepoint(function() use($id,$species,$action,$revision,$guidance,$actor){
            $affected=$this->executeExactPrepared("UPDATE tbl_grassguide_observations SET status=?,observation='' WHERE id=? AND species_id=? AND status='pending'",[$action,$id,$species]);
            if($affected!==1)throw new DomainException('conflict');
            if($action==='accept'){
                $row=$this->one($species);
                if(!$row||(int)$row['revision']!==$revision)throw new DomainException('conflict');
                $data=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
                if($data['state']==='archived')throw new DomainException('conflict');
                $data['expert_guidance']=$guidance;
                $data['_manual_fields']['expert_guidance']=true;
                $this->writeSpecies($species,$revision,$data,$actor);
            }
            $this->audit($species,$actor,'observation_'.$action,['observation_id'=>$id]);
        });
    }
    /** The original publication date survives edits and withdrawal. */
    public function clues(bool $includeDrafts=false,bool $premium=false): array
    {
        $rows=$this->selectExactPrepared('SELECT id,revision,first_published,payload FROM tbl_grassguide_clues ORDER BY first_published,id');
        $result=[];$number=0;
        foreach($rows as $row){
            $data=json_decode($row['payload'],true,16,JSON_THROW_ON_ERROR);
            $published=$row['first_published']!=='';
            if($published)$number++;
            if(!$includeDrafts && (!$published || $data['clue_state']!=='published' || (!$premium && $number>2)))continue;
            $item=['id'=>$row['id'],'published'=>substr($row['first_published'],0,10),'number'=>$published?$number:0];
            if($includeDrafts)$item+=['revision'=>$row['revision'],'clue_state'=>$data['clue_state']];
            $result[]=$item+array_intersect_key($data,array_flip(['clue_title','byline','clue_body','clue_html','species_ids','photo_refs','attachments','galleries']));
        }
        return array_reverse($result);
    }
    public function writeClue(string $id,int $revision,array $data,string $actor): void
    {
        $this->transactionWithSavepoint(function()use($id,$revision,$data,$actor){
            $row=$this->selectExactPrepared('SELECT revision,first_published FROM tbl_grassguide_clues WHERE id=? FOR UPDATE',[$id])[0]??null;
            if((int)($row['revision']??0)!==$revision)throw new DomainException('conflict');
            $first=$row['first_published']??'';
            if($first==='' && $data['clue_state']==='published')$first=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
            $args=[json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$first,gmdate('Y-m-d H:i:s'),$actor,$id];
            if($row)$this->executeExactPrepared('UPDATE tbl_grassguide_clues SET payload=?,first_published=?,updated_at=?,updated_by=?,revision=revision+1 WHERE id=?',$args);
            else $this->executeExactPrepared('INSERT INTO tbl_grassguide_clues (payload,first_published,updated_at,updated_by,id,revision) VALUES (?,?,?,?,?,1)',$args);
        });
    }
}
