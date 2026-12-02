<?php
/** Purchase-only access. A Play receipt never authenticates a person's private account. */
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
class googleplayaccess extends dbTable
{
    public function init($tableName=null,$pearDb=null,$errorCallback='globalPearErrorHandler'){parent::init('tbl_payment_play_devices',$pearDb,$errorCallback);}
    private function device(string $key,string $package): string
    {
        if(!preg_match('/^gpa_[a-f0-9]{64}$/D',$key))throw new DomainException('invalid_device');
        return hash('sha256',$package.':'.$key);
    }
    public function accountId(string $key,string $package): string
    {return 'g'.substr($this->getObject('googleplayservice','payment-service')->accountId($package,$this->device($key,$package)),0,63);}
    public function status(string $key,string $package,string $product,string $plan): array
    {
        $device=$this->device($key,$package);
        $r=$this->selectExactPrepared('SELECT p.state,p.expires_at FROM tbl_payment_play_devices d JOIN tbl_payment_google_play p ON p.id=d.purchase_id WHERE d.id=? AND d.package_name=? AND p.package_name=? AND p.product_id=? AND p.base_plan=?',[$device,$package,$package,$product,$plan])[0]??null;
        $expiry=$r?strtotime(($r['expires_at']??'').' UTC'):0;
        $active=$r&&in_array($r['state'],['SUBSCRIPTION_STATE_ACTIVE','SUBSCRIPTION_STATE_IN_GRACE_PERIOD','SUBSCRIPTION_STATE_CANCELED'],true)&&$expiry>time();
        return ['user_id'=>'p'.substr($device,0,24),'username'=>'Google Play','premium'=>(bool)$active,'lifetime'=>false,'offline_until'=>$active?min(time()+30*86400,$expiry):0,'purchase_only'=>true];
    }
    /** All product parameters come from a trusted application adapter. */
    public function verify(string $key,string $package,string $product,string $plan,string $token): array
    {
        $device=$this->device($key,$package);
        if(strlen($token)<10||strlen($token)>4096||preg_match('/[\x00-\x20]/',$token))throw new DomainException('invalid_purchase');
        $billing=$this->getObject('googleplayservice','payment-service');
        $id=hash('sha256',$package.':'.$token);
        $known=$this->selectExactPrepared('SELECT user_id,grant_spec FROM tbl_payment_google_play WHERE id=?',[$id])[0]??null;
        if($known){$owner=$known['user_id'];$grant=json_decode($known['grant_spec'],true,16,JSON_THROW_ON_ERROR);}
        else{
            $purchase=$this->getObject('googleplayclient','payment-service')->subscription($package,$token);
            $account=(string)($purchase['externalAccountIdentifiers']['obfuscatedExternalAccountId']??'');
            // The g prefix separates new purchase-only identities from existing account-bound purchases.
            if(!preg_match('/^g[a-f0-9]{63}$/D',$account))throw new DomainException('purchase_account_mismatch');
            googleplayservice::interpret($purchase,$product,$plan,$account);
            $owner='g'.substr(hash('sha256',$package.':'.$account),0,24);
            $grant=['purchase_only'=>true,'account_id'=>$account];
        }
        $result=$billing->verify($owner,$package,$product,$plan,$token,$grant);
        // Binding grants purchase access only, even when restoring a legacy account-bound receipt.
        // Preserve another active subscription on this device if an expired receipt is returned too.
        if($result['active']||!$this->status($key,$package,$product,$plan)['premium']){
            $this->executeExactPrepared('INSERT INTO tbl_payment_play_devices (id,package_name,purchase_id,updated_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE purchase_id=VALUES(purchase_id),updated_at=VALUES(updated_at)',[$device,$package,$result['id'],gmdate('Y-m-d H:i:s')]);
        }
        try{$billing->acknowledge($result['id']);}catch(Throwable $e){/* Durable worker retries acknowledgement. */}
        return $result+['status'=>$this->status($key,$package,$product,$plan)];
    }
}
