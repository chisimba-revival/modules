<?php
/** Provider-specific matching and mapping; never guesses a taxon or a missing trait. */
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
class grassguideproviders extends ChisimbaObject
{
    public const HOSTS=['grassbase'=>'zenodo.org','kew'=>'species-ws.data.kew.org','gbif'=>'api.gbif.org','wikipedia'=>'en.wikipedia.org','inaturalist'=>'api.inaturalist.org','commons'=>'commons.wikimedia.org'];
    public const MATCHING_VERSION=2;
    public function init() {}
    /** Curated previous name and taxonomy provider names, never free-text editorial synonyms. */
    public static function names(array $s): array
    {
        $names=[$s['scientific_name']];
        if(!empty($s['_taxonomy']['regional_treatment']))return $names;
        $previous=$s['previous_accepted_name']??'';
        if($previous!==$names[0] && preg_match('/^[A-Z][a-z]+ [a-z][a-z-]+$/D',$previous))$names[]=$previous;
        if(($s['_taxonomy']['status']??'')!=='accepted'||($s['_taxonomy']['accepted_name']??$s['scientific_name'])!==$s['scientific_name'])return $names;
        if(!empty($s['_taxonomy']['original_name']))$names[]=$s['_taxonomy']['original_name'];
        $names=array_merge($names,$s['_taxonomy']['verified_synonyms']??[]);
        $source=$s['_field_sources']['synonyms']??[];
        if(($source['provider']??'')==='kew'&&!empty($s['powo_id'])&&str_contains(urldecode($source['url']??''),$s['powo_id']))$names=array_merge($names,explode("\n",$s['_imported_values']['synonyms']??''));
        return array_values(array_unique(array_merge([$s['scientific_name']],array_filter($names,fn($n)=>is_string($n)&&preg_match('/^[A-Z][a-z-]+ [a-z-]+$/D',$n)))));
    }
    public static function nameKey(array $s): string { return hash('sha256',implode("\n",self::names($s))); }

    protected function request(string $provider,string $path,array $query=[]): array
    {
        // A database provider lock spans each job, including this pacing interval.
        usleep(1100000);
        $url='https://'.self::HOSTS[$provider].$path.($query?'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986):'');
        $r=$this->getObject('publicjsontransport','utilities')->get($url,array_values(self::HOSTS),'Chisimba-GrassGuide/0.047 (+https://kengalearn.com; support@kengasolutions.com)');
        if (!$r['ok']) throw new GrassguideProviderException((int)$r['status'],(int)$r['retry_after']);
        if(isset($r['data']['error']))throw new GrassguideProviderException(in_array($r['data']['error']['code']??'',['maxlag','ratelimited'],true)?429:503,60);
        return $r['data'];
    }
    public static function plain($value,int $limit=12000): string
    {
        if (!is_string($value)) return '';
        return mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',html_entity_decode(strip_tags($value),ENT_QUOTES|ENT_HTML5,'UTF-8'))),0,$limit);
    }
    private function source(string $provider,string $url,string $licence,string $citation): array
    { return ['provider'=>$provider,'url'=>$url,'licence'=>$licence,'citation'=>self::plain($citation,1500),'retrieved_at'=>gmdate('c')]; }
    private function field(array &$result,string $key,$value,array $source): void
    { if ($value!=='' && $value!==[]) { $result['fields'][$key]=$value; $result['sources'][$key]=$source; } }
    public function fetch(string $provider,array $species): array
    {
        if (!isset(self::HOSTS[$provider])) throw new InvalidArgumentException('Unknown provider');
        $result=['name'=>$species['scientific_name'],'fields'=>[],'sources'=>[],'media'=>[],'matched'=>false,'matching_version'=>self::MATCHING_VERSION,'name_key'=>self::nameKey($species)];
        if($provider==='grassbase'&&!empty($species['_taxonomy']['regional_treatment']))return $result;
        return $this->$provider($species,$result);
    }
    /** Commons is a missing-photo fallback, not a general image search. */
    private function commons(array $s,array $r): array
    {
        foreach($s['_existing_media']??[] as $m)if(($m['kind']??'')==='image'&&($m['state']??'')==='active')return $r+['skipped'=>'existing_image'];
        $names=self::names($s);$files=[];
        foreach(array_slice($names,0,12) as $name){
            $x=$this->request('wikipedia','/w/api.php',['action'=>'query','format'=>'json','prop'=>'pageimages|pageprops','piprop'=>'name','pilicense'=>'free','titles'=>$name,'redirects'=>1]);
            foreach($x['query']['pages']??[] as $page)if(!isset($page['missing'])&&!isset($page['pageprops']['disambiguation'])&&in_array($page['title']??'',$names,true)&&!empty($page['pageimage']))$files[]='File:'.$page['pageimage'];
            // Exact species categories only; no recursive categories or fuzzy filenames.
            $x=$this->request('commons','/w/api.php',['action'=>'query','format'=>'json','list'=>'categorymembers','cmtitle'=>'Category:'.$name,'cmtype'=>'file','cmlimit'=>8]);
            foreach($x['query']['categorymembers']??[] as $page)if(($page['ns']??0)===6)$files[]=$page['title'];
            if($files)break;
        }
        foreach(array_slice(array_unique($files),0,9) as $file){
            $x=$this->request('commons','/w/api.php',['action'=>'query','format'=>'json','prop'=>'imageinfo','titles'=>$file,'iiprop'=>'url|mime|extmetadata','iiurlwidth'=>1000,'iiextmetadatalanguage'=>'en']);
            foreach($x['query']['pages']??[] as $page){
                $i=$page['imageinfo'][0]??[];$meta=$i['extmetadata']??[];
                if(isset($page['missing'])||isset($i['filehidden'])||!in_array($i['mime']??'',['image/jpeg','image/png','image/webp'],true))continue;
                $licence=strtoupper(str_replace(' ','-',self::plain($meta['LicenseShortName']['value']??'',80)));
                if($licence==='CC0')$licence='CC0-1.0';
                if(!in_array($licence,['CC0-1.0','CC-BY-3.0','CC-BY-SA-3.0','CC-BY-4.0','CC-BY-SA-4.0'],true))continue;
                $licenseUrl=$meta['LicenseUrl']['value']??'';
                $expected=$licence==='CC0-1.0'?'publicdomain/zero/1.0':('licenses/'.strtolower(str_replace(['CC-','-3.0','-4.0'],['','',''],$licence)).'/'.substr($licence,-3));
                if(!preg_match('~^https?://creativecommons\.org/'.preg_quote($expected,'~').'/?$~D',$licenseUrl))continue;
                $creator=self::plain($meta['Artist']['value']??'',300);$url=$i['thumburl']??$i['url']??'';
                $id=(string)($page['pageid']??'');
                if($creator===''||!preg_match('/^[1-9][0-9]*$/D',$id)||!str_starts_with($url,'https://upload.wikimedia.org/'))continue;
                $source='https://commons.wikimedia.org/wiki/'.rawurlencode(str_replace(' ','_',$page['title']));
                $media=['external_id'=>'commons:'.$id,'kind'=>'image','role'=>'other','state'=>'active','source_url'=>$source,'image_url'=>$url,'youtube_id'=>'','caption'=>self::plain($meta['ImageDescription']['value']??'',1000)?:$s['scientific_name'],'alt_text'=>$s['scientific_name'].' (Wikimedia Commons photograph)','creator'=>$creator,'licence'=>$licence,'rights_note'=>'Wikimedia Commons; '.self::plain($meta['Credit']['value']??'',1000).' Licence: '.self::plain($meta['LicenseUrl']['value']??'',500).'; retrieved '.gmdate('c').'. Source identification requires editorial review.'];
                $blocked=false;foreach($s['_existing_media']??[] as $m)if(($m['_external_id']??'')===$media['external_id']||($m['source_url']??'')===$source||self::samePhoto($m,$media)){$blocked=true;break;}
                if($blocked)continue;
                $r['media'][]=$media;$r['matched']=true;
                if(count($r['media'])>=3)return $r;
            }
        }
        return $r;
    }

    private function grassbase(array $s,array $r): array
    {
        // Versioned, checksum-verified subset fetched through the Zenodo records API.
        // Bulk data is cached with the module rather than downloaded per species.
        static $cache=null;
        $cache ??= json_decode(file_get_contents(dirname(__DIR__).'/data/grassbase-lowveld.json'),true,64,JSON_THROW_ON_ERROR);
        $record=$cache['species'][$s['scientific_name']] ?? null;
        if(!$record&&in_array($s['_taxonomy']['original_name']??'',self::names($s),true))$record=$cache['species'][$s['_taxonomy']['original_name']]??null;
        if(!$record){
            $names=self::names($s);$matches=[];
            foreach($cache['species'] as $key=>$candidate)if(in_array($key,$names,true)||in_array($candidate['original_name'],$names,true)||($candidate['accepted_name']??'')===$s['scientific_name'])$matches[$candidate['original_name']]=$candidate;
            if(count($matches)===1)$record=reset($matches);
        }
        if(!$record)return $r;
        $r['matched']=true;$r['identifier']=$record['original_name'];$r['match']=$record['match'];$r['characters']=$record['characters'];
        $src=$this->source('grassbase','https://doi.org/'.$cache['doi'],$cache['licence'],$record['citation'].' Imported from the versioned local dataset cache.');
        foreach($record['fields'] as $key=>$value){$fieldSource=$src;if($key==='key_features')$fieldSource['citation'].=' Field highlights translated and selected from explicit structured characters against regional peers; not a definitive identification key.';$this->field($r,$key,$value,$fieldSource);}
        return $r;
    }
    private function kew(array $s,array $r): array
    {
        $r['taxonomy']=['status'=>'unresolved','checked_at'=>gmdate('Y-m-d')];
        $x=$this->request('kew','/search',['q'=>$s['scientific_name'],'pageSize'=>100]);
        $hits=array_values(array_filter($x['searchResults']['results'] ?? [],fn($v)=>($v['scientificName'] ?? '')===$s['scientific_name'] && ($v['rank'] ?? '')==='species'));
        if(count($hits)>1)$hits=array_values(array_filter($hits,fn($v)=>($v['author']??'')===($s['authority']??'')));
        if(count($hits)!==1)return $r;
        $hit=$hits[0];$accepted=($hit['taxonomicStatus']??'')==='Accepted';
        // A synonym is a real match needing reconciliation, not a failed lookup. Never guess a homonym.
        if(!$accepted&&($hit['author']??'')!==($s['authority']??''))return $r;
        $id=($accepted?$hit['guid']:($hit['acceptedConceptID']??''))??'';
        if(!preg_match('/^urn:lsid:ipni\.org:names:[0-9]+-[0-9]+$/D',$id))return $r;
        if(!$accepted){
            $detail=$this->request('kew','/species/'.rawurlencode($id));$concept=$detail['taxonConcept']??[];
            if(($concept['taxonomicStatus']??'')==='Accepted')$r['taxonomy']+=['accepted_name'=>$concept['nameString'],'powo_id'=>$id];
            return $r;
        }
        $r['taxonomy']+=['accepted_name'=>$s['scientific_name'],'powo_id'=>$id];$r['taxonomy']['status']='accepted';
        $r['matched']=true; $r['identifier']=$id;
        $src=$this->source('kew','https://species-ws.data.kew.org/species/'.rawurlencode($id),'CC-BY','Royal Botanic Gardens, Kew: species data portal (IPNI/WCVP taxonomy).');
        $this->field($r,'powo_id',$id,$src); $this->field($r,'authority',self::plain($hits[0]['author'] ?? '',250),$src);
        $this->field($r,'taxonomy_source',$src['citation'].' '.$src['url'].'; automatically matched '.$src['retrieved_at'],$src);
        $this->field($r,'taxonomy_checked',gmdate('Y-m-d'),$src);
        $detail=$this->request('kew','/species/'.rawurlencode($id));
        if(($detail['taxonConcept']['nameString'] ?? '')!==$s['scientific_name'])return $r;
        $names=[];foreach($detail['synonyms'] ?? [] as $v)if(!empty($v['nameString']))$names[]=self::plain($v['nameString'],250);
        $r['taxonomy']['verified_synonyms']=array_values(array_unique($names));
        $this->field($r,'synonyms',mb_substr(implode("\n",array_unique($names)),0,3000),$src);
        return $r;
    }
    private function gbif(array $s,array $r): array
    {
        $m=$this->request('gbif','/v1/species/match',['name'=>$s['scientific_name'],'strict'=>'true','kingdom'=>'Plantae']);
        if(($m['matchType'] ?? '')!=='EXACT' || ($m['canonicalName'] ?? '')!==$s['scientific_name'] || ($m['family'] ?? '')!=='Poaceae' || ($m['rank'] ?? '')!=='SPECIES')return $r;
        if(!empty($s['_taxonomy']['regional_treatment'])&&isset($m['acceptedUsageKey'])&&$m['acceptedUsageKey']!==$m['usageKey'])return $r;
        $id=(int)($m['acceptedUsageKey'] ?? $m['usageKey']);$r['matched']=true;$r['identifier']=$id;
        $x=$this->request('gbif','/v1/species/'.$id.'/descriptions',['limit'=>100]);
        foreach($x['results'] ?? [] as $v) {
            $licence=$v['license'] ?? ''; $language=strtolower($v['language'] ?? '');
            if(!in_array($language,['en','eng'],true) || !preg_match('~^https?://creativecommons.org/(licenses/(by|by-sa|by-nc|by-nc-sa)/(3\.0|4\.0)|publicdomain/zero/1\.0)/?$~D',$licence))continue;
            $type=strtolower($v['type'] ?? '');$key=match($type){'description','morphology','general','general description'=>'description','habitat','ecology'=>'habitat','diagnostic','diagnosis'=>'diagnostic',default=>null};
            if(!$key)continue;
            $src=$this->source('gbif','https://www.gbif.org/species/'.(int)($v['sourceTaxonKey'] ?? $id),$licence,($v['creator'] ?? '').' — '.($v['source'] ?? 'GBIF species descriptions'));
            if(empty($r['fields'][$key]))$this->field($r,$key,self::plain($v['description'] ?? '',$key==='habitat'?6000:12000),$src);
        }
        return $r;
    }
    private function wikipedia(array $s,array $r): array
    {
        $names=self::names($s);$p=null;
        foreach(array_slice($names,0,12) as $name){
            $x=$this->request('wikipedia','/w/api.php',['action'=>'query','format'=>'json','prop'=>'extracts|info|revisions|pageprops','explaintext'=>1,'inprop'=>'url','rvprop'=>'ids','titles'=>$name,'redirects'=>1]);
            $pages=array_values($x['query']['pages']??[]);
            if(count($pages)!==1)continue;$candidate=$pages[0];
            if(isset($candidate['missing'])||isset($candidate['pageprops']['disambiguation'])||!in_array($candidate['title']??'',$names,true))continue;
            if(trim($candidate['extract']??'')==='')continue;$p=$candidate;break;
        }
        if(!$p)return $r;
        $text=self::plain($p['extract'] ?? '',60000);if($text==='')return $r;
        $r['matched']=true;$r['identifier']=(int)$p['pageid'];
        $rev=(int)($p['revisions'][0]['revid'] ?? 0);
        $src=$this->source('wikipedia','https://en.wikipedia.org/'.($rev?'w/index.php?oldid='.$rev:'wiki/'.rawurlencode($p['title'])),'CC-BY-SA-4.0','Wikipedia contributors, '.$p['title'].'. Text excerpt; see source history for authors.');
        // Some upstream extracts contain escaped newlines; normalise only those separators.
        $text=str_replace('\\n',"\n",$text);
        $parts=preg_split('/\n\s*==+\s*([^=\n]+?)\s*==+\s*\n/u',$text,-1,PREG_SPLIT_DELIM_CAPTURE);
        $description=trim($parts[0] ?? '');$diagnostic='';$habitat='';
        for($i=1;$i<count($parts)-1;$i+=2) {
            $title=strtolower(trim($parts[$i]));$body=trim($parts[$i+1]);
            if(in_array($title,['description','botanical description','morphology'],true))$diagnostic.=$body."\n\n";
            if(in_array($title,['habitat','distribution and habitat','habitat and distribution','ecology'],true))$habitat.=$body."\n\n";
        }
        // A short lead often contains morphology without a separate Description heading.
        // Retain whole source sentences (including qualifications), never invent diagnostic claims.
        $highlights=[];
        foreach(preg_split('/(?<=[.!?])\s+(?=[A-Z])/u',trim($diagnostic?:$description)) as $sentence){
            if(mb_strlen($sentence)>350||!preg_match('/\b(leaf|leaves|ligule|culms?|spikelets?|inflorescence|panicles?|racemes?|awns?|leaf sheaths?)\b/iu',$sentence))continue;
            if(preg_match('/\b(used|edible|medicine|fodder|feed|eaten|similar|resembles|unlike)\b/iu',$sentence))continue;
            $highlights[]=$sentence;if(count($highlights)===4)break;
        }
        if(!$diagnostic&&$highlights)$diagnostic=implode("\n\n",$highlights);
        $this->field($r,'key_features',implode("\n",$highlights),$src);
        $this->field($r,'description',mb_substr(trim($description."\n\n".$diagnostic),0,12000),$src);
        $this->field($r,'diagnostic',mb_substr(trim($diagnostic),0,12000),$src);
        $this->field($r,'habitat',mb_substr(trim($habitat),0,6000),$src);
        // Explicit wording only. Ambiguous/negated statements remain unknown.
        $traitText=strtolower($diagnostic);$heads=[];
        foreach(['open_panicle'=>'open panicle','contracted_panicle'=>'contracted panicle','digitate'=>'digitate','single_raceme'=>'single raceme'] as $key=>$phrase)if(str_contains($traitText,$phrase) && !preg_match('/\b(not|never|without)\b/',$traitText))$heads[]=$key;
        $this->field($r,'heads',$heads,$src);
        if($heads)$this->field($r,'trait_source','Automatically extracted explicit inflorescence wording. '.$src['citation'].' '.$src['url'],$src);
        return $r;
    }
    /** Canonical iNaturalist photo identity; never infer it from an arbitrary numeric URL. */
    public static function photoId(array $media): string
    {
        if(preg_match('~^https://(?:www\.)?inaturalist\.org/photos/([1-9][0-9]{0,12})(?:[/?#].*)?$~D',$media['source_url']??'',$m))return $m[1];
        return '';
    }
    public static function samePhoto(array $a,array $b): bool
    {
        $id=self::photoId($a);return $id!==''?$id===self::photoId($b):(($a['image_url']??'')!==''&&$a['image_url']===($b['image_url']??''));
    }
    /** Exact photo membership only: an observation grade is not a taxon-wide confidence score. */
    private function photoGrades(array $media,int $taxon): array
    {
        $grades=[];$checked=gmdate('c');
        foreach($media as $m){$id=self::photoId($m);if($id!==''&&($m['state']??'')==='active')$grades[$id]=['photo_id'=>$id,'quality_grade'=>'unavailable','observations'=>[],'checked_at'=>$checked];}
        if(!$grades)return [];
        // Bounded lookup of the most-favourited observations; unmatched gallery photos stay unknown.
        $observations=[];
        for($page=1;$page<=4;$page++){
            $x=$this->request('inaturalist','/v1/observations',['taxon_id'=>$taxon,'photos'=>'true','per_page'=>25,'page'=>$page,'order_by'=>'votes','order'=>'desc','verifiable'=>'any']);
            $batch=$x['results']??[];$observations=array_merge($observations,$batch);if(count($batch)<25)break;
        }
        foreach($observations as $observation){
            $oid=(string)($observation['id']??'');$grade=$observation['quality_grade']??'';
            if(!preg_match('/^[1-9][0-9]{0,12}$/D',$oid)||!in_array($grade,['casual','needs_id','research'],true))continue;
            foreach($observation['photos']??[] as $photo){$id=(string)($photo['id']??'');if(!isset($grades[$id]))continue;
                $grades[$id]['observations'][$oid]=['id'=>$oid,'quality_grade'=>$grade];
            }
        }
        foreach($grades as &$value){$value['observations']=array_values($value['observations']);if(count($value['observations'])===1)$value['quality_grade']=$value['observations'][0]['quality_grade'];}
        return $grades;
    }
    private static function taxonMatches(array $taxon,array $names,bool $regional=false): bool
    {
        if(empty($taxon['is_active'])||($taxon['rank']??'species')!=='species')return false;
        if(in_array($taxon['name']??'',$names,true))return true;
        if($regional)return false;
        foreach($taxon['names']??[] as $name)if(($name['lexicon']??'')==='scientific-names'&&in_array($name['name']??'',$names,true))return true;
        return false;
    }
    private function inaturalist(array $s,array $r): array
    {
        $names=self::names($s);$regional=!empty($s['_taxonomy']['regional_treatment']);$hit=null;
        foreach(array_slice($names,0,12) as $name){
            $x=$this->request('inaturalist','/v1/taxa',['q'=>$name,'rank'=>'species','is_active'=>'true','all_names'=>'true','per_page'=>30]);
            $hits=array_values(array_filter($x['results']??[],fn($v)=>self::taxonMatches($v,$names,$regional)&&in_array(47434,$v['ancestor_ids']??[],true)));
            if(count($hits)>1)return $r;
            if(count($hits)===1){$hit=$hits[0];break;}
        }
        if(!$hit)return $r;$id=(int)$hit['id'];
        $x=$this->request('inaturalist','/v1/taxa/'.$id,['all_names'=>'true']);$t=$x['results'][0]??[];
        if((int)($t['id']??0)!==$id||!self::taxonMatches($t,$names,$regional))return $r;
        $r['matched']=true;$r['identifier']=$id;$r['source_name']=$t['name'];
        $existing=$s['_existing_media']??[];$seen=[];$commercial=false;
        foreach($existing as $m)if(($m['state']??'')==='active'&&in_array($m['licence']??'',['CC0-1.0','CC-BY-4.0','CC-BY-SA-4.0'],true))$commercial=true;
        $add=function(array $p,?array $observation=null)use(&$r,&$seen,$existing,$s,$id,&$commercial){
            $licence=strtolower($p['license_code']??'');$photo=(string)($p['id']??'');
            if(!preg_match('/^[1-9][0-9]{0,12}$/D',$photo)||isset($seen[$photo])||!in_array($licence,['cc0','cc-by','cc-by-sa','cc-by-nc','cc-by-nc-sa'],true)||!empty($p['flags'])||!empty($p['hidden'])||!empty($p['moderator_actions']))return;
            if(!empty($s['_block_nc_images'])&&str_contains($licence,'nc'))return;
            foreach($existing as $m)if(self::photoId($m)===$photo&&($m['state']??'')!=='active')return;
            $url=$p['large_url']??$p['medium_url']??'';
            if(!$url&&preg_match('~^https://(?:static\.inaturalist\.org|inaturalist-open-data\.s3\.amazonaws\.com)/photos/[0-9]+/square\.(?:jpe?g|png)$~D',$p['url']??''))$url=str_replace('/square.','/large.',$p['url']);
            $creator=$p['attribution_name']??'';
            if(!$creator&&preg_match('/^(?:\(c\)|©)\s*(.+?), (?:some|all) rights reserved/u',$p['attribution']??'',$m))$creator=$m[1];
            if(!$creator&&$licence==='cc0')$creator=self::plain($p['attribution']??'',300);
            if(!$creator||!str_starts_with($url,'https://'))return;
            if(count($r['media'])>=6){if(str_contains($licence,'nc')||$commercial)return;array_pop($r['media']);}
            $seen[$photo]=true;if(!str_contains($licence,'nc'))$commercial=true;
            $r['media'][]=['external_id'=>'inaturalist:'.$photo,'kind'=>'image','role'=>'other','state'=>'active','source_url'=>'https://www.inaturalist.org/photos/'.$photo,'image_url'=>$url,'youtube_id'=>'','caption'=>$s['scientific_name'].' — iNaturalist '.($observation?'observation':'taxon').' photograph','alt_text'=>$s['scientific_name'].' (iNaturalist photograph)','creator'=>self::plain($creator,300),'licence'=>$licence==='cc0'?'CC0-1.0':strtoupper($licence).'-4.0','rights_note'=>self::plain($p['attribution']??'',1000).'\nRetrieved '.gmdate('c').'; taxon https://www.inaturalist.org/taxa/'.$id.($observation?'; observation https://www.inaturalist.org/observations/'.$observation['id']:'').'. Diagnostic view has not been classified.'];
            if($observation)$r['photo_grades'][$photo]=['photo_id'=>$photo,'quality_grade'=>'research','observations'=>[['id'=>(string)$observation['id'],'quality_grade'=>'research']],'checked_at'=>gmdate('c')];
        };
        foreach($t['taxon_photos']??[] as $v)$add($v['photo']??[]);
        // Keep the established grade lookup order. Exact observation metadata below takes priority.
        $grades=$this->photoGrades(array_merge($existing,$r['media']),$id);
        if(!$r['media']||!$commercial){
            foreach(['cc0,cc-by,cc-by-sa','cc-by-nc,cc-by-nc-sa'] as $licences){
                if(str_contains($licences,'nc')&&(!empty($s['_block_nc_images'])||$r['media']))break;
                $x=$this->request('inaturalist','/v1/observations',['taxon_id'=>$id,'quality_grade'=>'research','photos'=>'true','photo_license'=>$licences,'per_page'=>30,'order_by'=>'votes','order'=>'desc']);
                foreach($x['results']??[] as $o){
                    if(($o['quality_grade']??'')!=='research'||!empty($o['captive'])||!empty($o['flags'])||!preg_match('/^[1-9][0-9]{0,12}$/D',(string)($o['id']??'')))continue;
                    $taxon=$o['taxon']??[];
                    if((int)($taxon['id']??0)!==$id&&!in_array($id,$taxon['ancestor_ids']??[],true))continue;
                    foreach($o['photos']??[] as $p)$add($p,$o);
                    if(count($r['media'])>=6&&$commercial)break;
                }
                if($r['media'])break;
            }
        }
        $r['photo_grades']=array_replace($grades,$r['photo_grades']??[]);
        return $r;
    }

}
class GrassguideProviderException extends RuntimeException
{
    public function __construct(public int $status,public int $retryAfter) { parent::__construct('Provider HTTP '.$status); }
}
