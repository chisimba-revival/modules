<?php
/** Short-lived browser approval; authentication and scoped credentials belong to Security. */
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
class grassguideconnection extends dbTable
{
    public function init($tableName=null,$pearDb=null,$errorCallback='globalPearErrorHandler'){parent::init('tbl_grassguide_connections',$pearDb,$errorCallback);}
    public function begin(string $secret,string $address,bool $appReturn=false): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$secret))throw new DomainException('invalid');
        $now=gmdate('Y-m-d H:i:s');$request=hash('sha256',gmdate('Y-m-d').':'.$address);
        $this->executeExactPrepared('DELETE FROM tbl_grassguide_connections WHERE expires_at<?',[$now]);
        if(count($this->selectExactPrepared('SELECT id FROM tbl_grassguide_connections WHERE request_hash=? LIMIT 10',[$request]))>=10)throw new DomainException('connection_limit');
        if((int)$this->selectExactPrepared('SELECT COUNT(*) AS n FROM tbl_grassguide_connections')[0]['n']>=5000)throw new DomainException('connection_limit');
        $id=bin2hex(random_bytes(16));$code=(string)random_int(100000,999999);
        $this->executeExactPrepared('INSERT INTO tbl_grassguide_connections (id,secret_hash,display_code,request_hash,expires_at) VALUES (?,?,?,?,?)',[$id,hash('sha256',$secret),$code,$request,gmdate('Y-m-d H:i:s',time()+600)]);
        $params=['action'=>'connect','id'=>$id];if($appReturn)$params['app_return']='1';
        $url=$this->uri($params,'grassguide');
        // Security's normal login/MFA flow accepts only a local return path.
        $return=(parse_url($url,PHP_URL_PATH)?:'/index.php').'?'.parse_url($url,PHP_URL_QUERY);
        return ['id'=>$id,'code'=>$code,'expires_in'=>600,'interval'=>5,'url'=>$this->uri($params+['return_to'=>$return],'grassguide')];
    }
    public function pending(string $id): array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new DomainException('connection_expired');
        $r=$this->selectExactPrepared('SELECT * FROM tbl_grassguide_connections WHERE id=? AND expires_at>? AND consumed=0',[$id,gmdate('Y-m-d H:i:s')])[0]??null;
        if(!$r)throw new DomainException('connection_expired');return $r;
    }
    public function approve(string $id): void
    {
        $user=$this->getObject('user','security');if(!$user->isLoggedIn())throw new DomainException('forbidden');
        $owner=(string)$user->userId();$this->getObject('grassguidepremium','grassguide')->entitlement($owner);
        $this->transactionWithSavepoint(function()use($id,$owner){$this->selectExactPrepared('SELECT id FROM tbl_grassguide_connections WHERE id=? FOR UPDATE',[$id]);$r=$this->pending($id);if($r['user_id']!==null&&$r['user_id']!==$owner)throw new DomainException('forbidden');$this->executeExactPrepared('UPDATE tbl_grassguide_connections SET user_id=? WHERE id=? AND user_id IS NULL AND consumed=0',[$owner,$id]);});
    }
    public function poll(string $id,string $secret): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$secret))throw new DomainException('connection_expired');
        return $this->transactionWithSavepoint(function()use($id,$secret){
            $this->selectExactPrepared('SELECT id FROM tbl_grassguide_connections WHERE id=? FOR UPDATE',[$id]);$r=$this->pending($id);
            if(!hash_equals($r['secret_hash'],hash('sha256',$secret)))throw new DomainException('connection_expired');
            if(!$r['user_id'])return ['pending'=>true];
            $this->getObject('grassguidepremium','grassguide')->entitlement($r['user_id']);
            $tokens=$this->getObject('tokenauthservice','security');$keys=array_filter($tokens->listApiKeys($r['user_id']),fn($k)=>json_decode($k['scopes'],true)===[grassguidepremium::SCOPE]);if(count($keys)>=20)throw new DomainException('premium_key_limit');
            $key=$tokens->createApiKey($r['user_id'],'Grass app: connected device',[grassguidepremium::SCOPE]);
            $this->executeExactPrepared('UPDATE tbl_grassguide_connections SET consumed=1 WHERE id=?',[$id]);return ['key'=>$key['key']];
        });
    }
}
