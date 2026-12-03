<?php
/** Verified Play subscription receipts; entitlements remain owned by Entitlement Service. */
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
class googleplayservice extends dbTable
{
    public function init($tableName=null,$pearDb=null,$errorCallback='globalPearErrorHandler'){parent::init('tbl_payment_google_play',$pearDb,$errorCallback);}
    protected function storageKey(): string
    {$key=base64_decode(getenv('GOOGLE_PLAY_STORAGE_KEY')?:'',true);if($key===false||strlen($key)!==32)throw new DomainException('play_not_configured');return $key;}
    public function accountId(string $package,string $user): string{return hash_hmac('sha256',$package.':'.$user,$this->storageKey());}
    private function encrypt(string $token,string $id): string
    {$iv=random_bytes(12);$cipher=openssl_encrypt($token,'aes-256-gcm',$this->storageKey(),OPENSSL_RAW_DATA,$iv,$tag,$id);if($cipher===false)throw new RuntimeException('encryption_failed');return base64_encode($iv.$tag.$cipher);}
    private function decrypt(array $row): string
    {$bytes=base64_decode($row['ciphertext'],true);$token=$bytes===false?false:openssl_decrypt(substr($bytes,28),'aes-256-gcm',$this->storageKey(),OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16),$row['id']);if($token===false)throw new DomainException('play_storage_unavailable');return $token;}
    /** Trusted caller supplies the application/product mapping, never the HTTP purchase payload. */
    public function verify(string $user,string $package,string $product,string $plan,string $token,array $grant): array
    {
        if(strlen($token)<10||strlen($token)>4096||preg_match('/[\x00-\x20]/',$token))throw new DomainException('invalid_purchase');
        $id=hash('sha256',$package.':'.$token);$now=gmdate('Y-m-d H:i:s');
        return $this->transactionWithSavepoint(function()use($user,$package,$product,$plan,$token,$grant,$id,$now){
            $this->executeExactPrepared('INSERT INTO tbl_payment_google_play (id,user_id,package_name,product_id,base_plan,ciphertext,grant_spec,state,checked_at,due_at) VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$id,$user,$package,$product,$plan,$this->encrypt($token,$id),json_encode($grant,JSON_THROW_ON_ERROR),'unverified',$now,$now]);
            $row=$this->selectExactPrepared('SELECT * FROM tbl_payment_google_play WHERE id=? FOR UPDATE',[$id])[0];
            if($row['user_id']!==$user||$row['product_id']!==$product||$row['base_plan']!==$plan)throw new DomainException('purchase_account_mismatch');
            if($row['state']==='replaced')throw new DomainException('purchase_replaced');
            $client=$this->getObject('googleplayclient','payment-service');$purchase=$client->subscription($package,$token);
            $purchaseOnly=($grant['purchase_only']??false)===true;
            $state=self::interpret($purchase,$product,$plan,$purchaseOnly?$grant['account_id']:$this->accountId($package,$user));
            $entitlements=$this->getObject('entitlementservice','entitlement-service');$grantId=$row['grant_id'];$generation=(int)$row['generation'];
            if($grantId&&(!$state['active']||$row['expires_at']!==$state['expires_at'])){
                $r=$entitlements->revoke($grantId,'google_play_status',['type'=>'service','id'=>'google-play'],$id,false);if(!$r['ok'])throw new RuntimeException('play_revoke_failed');$grantId=null;
            }
            if($state['active']&&!$grantId&&!$purchaseOnly){
                $generation++;$spec=json_decode($row['grant_spec'],true,16,JSON_THROW_ON_ERROR);
                $r=$entitlements->grant(['userId'=>$user,'entitlementType'=>$spec['entitlement_type'],'resourceType'=>$spec['resource_type'],'resourceId'=>$spec['resource_id'],'sourceType'=>'google_play','sourceReference'=>$id,'idempotencyKey'=>'play:'.$id.':'.$generation,'correlationId'=>$id,'effectiveAt'=>$now,'expiresAt'=>$state['expires_at'],'grantedByType'=>'service','grantedById'=>'google-play'],false);
                if(!$r['ok'])throw new RuntimeException('play_grant_failed');$grantId=$r['grantId'];
            }
            // A replacement token must not leave a second grant active for the same subscription.
            if(!empty($purchase['linkedPurchaseToken'])&&$state['active']){
                $oldId=hash('sha256',$package.':'.$purchase['linkedPurchaseToken']);
                if($oldId!==$id){$old=$this->selectExactPrepared('SELECT * FROM tbl_payment_google_play WHERE id=? FOR UPDATE',[$oldId])[0]??null;
                    if($old&&$old['user_id']!==$user&&!$purchaseOnly)throw new DomainException('purchase_account_mismatch');
                    if($old&&!empty($old['grant_id'])){$r=$entitlements->revoke($old['grant_id'],'google_play_replaced',['type'=>'service','id'=>'google-play'],$id,false);if(!$r['ok'])throw new RuntimeException('play_revoke_failed');}if($old)$this->executeExactPrepared('UPDATE tbl_payment_google_play SET grant_id=NULL,state=?,due_at=? WHERE id=?',['replaced','2099-01-01 00:00:00',$oldId]);
                }
            }
            $ack=$state['acknowledged'];
            // Commit the durable grant first; a separate retryable acknowledgement follows.
            $this->executeExactPrepared('UPDATE tbl_payment_google_play SET grant_id=?,generation=?,state=?,expires_at=?,acknowledged=?,checked_at=?,due_at=? WHERE id=?',[$grantId,$generation,$state['state'],$state['expires_at'],$ack?1:0,$now,in_array($state['state'],['SUBSCRIPTION_STATE_EXPIRED','SUBSCRIPTION_STATE_PENDING_PURCHASE_CANCELED'],true)?'2099-01-01 00:00:00':gmdate('Y-m-d H:i:s',$ack?max(time()+60,min(time()+21600,strtotime(($state['expires_at']??$now).' UTC')-120)):time()+60),$id]);
            return ['id'=>$id,'active'=>$state['active'],'acknowledged'=>$ack,'state'=>$state['state'],'expires_at'=>$state['expires_at']];
        });
    }
    /** Must be called only after verify() has committed. Google acknowledgement is idempotent. */
    public function acknowledge(string $id): void
    {
        $row=$this->selectExactPrepared('SELECT * FROM tbl_payment_google_play WHERE id=?',[$id])[0]??null;
        if(!$row||$row['acknowledged']||strtotime(($row['expires_at']??'').' UTC')<=time())return;
        $purchaseOnly=(json_decode($row['grant_spec'],true)['purchase_only']??false)===true;
        if(!$row['grant_id']&&!($purchaseOnly&&in_array($row['state'],['SUBSCRIPTION_STATE_ACTIVE','SUBSCRIPTION_STATE_IN_GRACE_PERIOD','SUBSCRIPTION_STATE_CANCELED'],true)))return;
        $this->getObject('googleplayclient','payment-service')->acknowledge($row['package_name'],$row['product_id'],$this->decrypt($row));
        $this->executeExactPrepared('UPDATE tbl_payment_google_play SET acknowledged=1,due_at=? WHERE id=?',[gmdate('Y-m-d H:i:s',time()+21600),$id]);
    }
    public static function interpret(array $p,string $product,string $plan,string $account): array
    {
        if(!hash_equals($account,(string)($p['externalAccountIdentifiers']['obfuscatedExternalAccountId']??'')))throw new DomainException('purchase_account_mismatch');
        $lines=array_values(array_filter($p['lineItems']??[],fn($l)=>($l['productId']??'')===$product&&($l['offerDetails']['basePlanId']??'')===$plan));
        if(count($lines)!==1||count($p['lineItems'])!==1)throw new DomainException('purchase_product_mismatch');
        $state=$p['subscriptionState']??'';$allowed=['SUBSCRIPTION_STATE_PENDING','SUBSCRIPTION_STATE_ACTIVE','SUBSCRIPTION_STATE_PAUSED','SUBSCRIPTION_STATE_IN_GRACE_PERIOD','SUBSCRIPTION_STATE_ON_HOLD','SUBSCRIPTION_STATE_CANCELED','SUBSCRIPTION_STATE_EXPIRED','SUBSCRIPTION_STATE_PENDING_PURCHASE_CANCELED'];
        if(!in_array($state,$allowed,true))throw new DomainException('purchase_state_unknown');
        $expiry=$lines[0]['expiryTime']??null;$time=$expiry?strtotime($expiry):false;
        if(($expiry!==null&&$time===false)||(in_array($state,['SUBSCRIPTION_STATE_ACTIVE','SUBSCRIPTION_STATE_IN_GRACE_PERIOD','SUBSCRIPTION_STATE_CANCELED'],true)&&$time===false))throw new DomainException('purchase_expiry_invalid');
        $active=in_array($state,['SUBSCRIPTION_STATE_ACTIVE','SUBSCRIPTION_STATE_IN_GRACE_PERIOD','SUBSCRIPTION_STATE_CANCELED'],true)&&$time!==false&&$time>time();
        return ['active'=>$active,'state'=>$state,'expires_at'=>$time===false?null:gmdate('Y-m-d H:i:s',$time),'acknowledged'=>($p['acknowledgementState']??'')==='ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED'];
    }
    public function reconcile(int $limit=50): array
    {
        $limit=max(1,min(100,$limit));$rows=$this->selectExactPrepared('SELECT * FROM tbl_payment_google_play WHERE due_at<=? ORDER BY due_at LIMIT '.$limit,[gmdate('Y-m-d H:i:s')]);$report=['checked'=>0,'retry'=>0];
        foreach($rows as $row){try{$r=$this->verify($row['user_id'],$row['package_name'],$row['product_id'],$row['base_plan'],$this->decrypt($row),json_decode($row['grant_spec'],true));$this->acknowledge($r['id']);$report['checked']++;}catch(Throwable $e){$this->executeExactPrepared('UPDATE tbl_payment_google_play SET due_at=? WHERE id=?',[gmdate('Y-m-d H:i:s',time()+300),$row['id']]);$report['retry']++;}}
        return $report;
    }
}
