<?php
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');

class fieldstore extends dbTable
{
    public const GROUPS=['Elephant bull','Elephant breeding herd','Buffalo bull','Buffalo breeding herd','White rhinoceros','Black rhinoceros','Hippopotamus','Lion','Leopard'];
    public const ROLES=['Participant','Lead rifle','Second rifle'];

    public function init($tableName=null,$pearDb=null,$errorCallback='globalPearErrorHandler')
    {
        parent::init('tbl_fieldlogbook',$pearDb,$errorCallback);
    }

    private static function check($valid): void
    {
        if (!$valid) throw new DomainException('invalid');
    }

    public static function verifyWalk(string $owner,array $envelope): array
    {
        $raw=$envelope['data']??null;
        self::check(is_string($raw) && strlen($raw)<48000);
        $w=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        self::check(is_array($w) && ($w['owner']??null)===$owner && preg_match('/^[a-f0-9-]{36}$/D',$w['id']??''));
        foreach (['date','start','end','area','lead','second','mentor','report','signed','name','role'] as $field) {
            $v=$w[$field]??null;
            self::check(is_string($v) && trim($v)!=='' && mb_strlen($v)<=($field==='report'?8000:120));
        }
        self::check(preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/D',$w['signed']));
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$w['date']);
        self::check($date && $date->format('Y-m-d')===$w['date']);
        foreach (['start','end'] as $field) self::check(preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$w[$field]));
        self::check($w['end']>$w['start'] && in_array($w['role'],self::ROLES,true));
        self::check(is_int($w['size']??null) && $w['size']>=1 && $w['size']<=999);
        self::check(is_array($w['animals']??null) && array_is_list($w['animals']) && count($w['animals'])<=100);
        foreach ($w['animals'] as $a) {
            self::check(in_array($a['species']??null,self::GROUPS,true) && in_array($a['structure']??null,['Male','Female','Breeding herd','Mixed','Unknown'],true));
            foreach (['number','distance'] as $k) self::check(is_int($a[$k]??null) && $a[$k]>=($k==='number'?1:0) && $a[$k]<=99999);
        }
        $key=$envelope['key']??'';
        $sig=base64_decode($envelope['signature']??'',true);
        self::check(strlen($key)<600 && base64_decode($key,true)!==false && $sig!==false);
        $pub=openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split($key,64,"\n")."-----END PUBLIC KEY-----");
        self::check($pub && openssl_pkey_get_details($pub)['type']===OPENSSL_KEYTYPE_RSA
            && openssl_pkey_get_details($pub)['bits']===2048 && openssl_verify($raw,$sig,$pub,OPENSSL_ALGO_SHA256)===1);
        return $w;
    }

    public function saveEntry(string $owner,array $input,string $name): void
    {
        $w=self::verifyWalk($owner,$input);
        self::check($w['name']===$name);
        $id=substr(hash('sha256',$owner.':'.$w['id']),0,32);
        $payload=json_encode(array_intersect_key($input,array_flip(['data','key','signature'])),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        self::check(strlen($payload)<64000);
        // Exact retries after a connection loss are safe. Never replace a signed entry.
        $this->withDatabaseLock('wild:'.substr($id,0,19),function() use($id,$owner,$payload) {
            $saved=$this->selectExactPrepared('SELECT payload FROM tbl_fieldlogbook WHERE id=? AND ownerid=?',[$id,$owner]);
            if ($saved) self::check($saved[0]['payload']===$payload);
            else self::check($this->executeExactPrepared("INSERT INTO tbl_fieldlogbook (id,ownerid,kind,payload,revision,lastday) VALUES (?,?,'walk',?,1,'')",[$id,$owner,$payload])===1);
        });
    }

    public function settings(string $owner,array $input): void
    {
        $email=trim($input['email']??'');
        $day=$input['day']??null;
        $rev=$input['revision']??null;
        self::check(is_int($rev) && $rev>=0 && is_int($day) && $day>=0 && $day<=7);
        self::check((!$day && $email==='') || (strlen($email)<=254 && !str_contains($email,',') && filter_var($email,FILTER_VALIDATE_EMAIL)));
        $payload=json_encode(compact('email','day'),JSON_THROW_ON_ERROR);
        $id=substr(hash('sha256','settings:'.$owner),0,32);
        if (!$rev) {
            $n=$this->withDatabaseLock('wild:'.substr($id,0,19),function() use($id,$owner,$payload) {
                if ($this->selectExactPrepared('SELECT id FROM tbl_fieldlogbook WHERE id=?',[$id])) return 0;
                return $this->executeExactPrepared("INSERT INTO tbl_fieldlogbook (id,ownerid,kind,payload,revision,lastday) VALUES (?,?,'settings',?,1,'')",[$id,$owner,$payload]);
            });
        } else {
            $n=$this->executeExactPrepared('UPDATE tbl_fieldlogbook SET payload=?,revision=revision+1 WHERE id=? AND ownerid=? AND revision=?',[$payload,$id,$owner,$rev]);
        }
        if ($n!==1) throw new DomainException('stale');
    }

    public function journal(string $owner): array
    {
        $walks=[];
        $settings=['email'=>'','day'=>0,'revision'=>0];
        foreach ($this->selectExactPrepared('SELECT kind,payload,revision FROM tbl_fieldlogbook WHERE ownerid=?',[$owner]) as $row) {
            $item=json_decode($row['payload'],true,10,JSON_THROW_ON_ERROR);
            if ($row['kind']==='settings') $settings=$item+['revision'=>(int)$row['revision']];
            else $walks[]=['reference'=>substr(hash('sha256',$item['data']),0,16)]+json_decode($item['data'],true,8,JSON_THROW_ON_ERROR);
        }
        usort($walks,fn($a,$b)=>[$b['date'],$b['start']]<=>[$a['date'],$a['start']]);
        return compact('walks','settings');
    }

    public function schedules(): array
    {
        return $this->selectExactPrepared("SELECT * FROM tbl_fieldlogbook WHERE kind='settings'");
    }

    public function claim(array $row,string $day): bool
    {
        return $this->executeExactPrepared('UPDATE tbl_fieldlogbook SET lastday=? WHERE id=? AND revision=? AND lastday<>?',[$day,$row['id'],$row['revision'],$day])===1;
    }
}
