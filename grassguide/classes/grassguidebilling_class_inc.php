<?php
/** App-specific product mapping over shared, verified Play receipts. */
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
class grassguidebilling extends ChisimbaObject
{
    public function init(){ $this->getObject('grassguideinput','grassguide'); }
    public const PACKAGE='org.chisimba.lowveldgrasses';
    private function setting(string $key,string $default=''): string{return (string)$this->getObject('dbsysconfig','sysconfig')->getValue($key,'grassguide',$default);}
    public function configuration(?string $user=null): array
    {
        $product=$this->setting('GRASS_PLAY_PRODUCT','grass_premium');$plan=$this->setting('GRASS_PLAY_BASE_PLAN','annual');
        $enabled=$this->setting('GRASS_PLAY_ENABLED','FALSE')==='TRUE'&&preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/D',$product)&&preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/D',$plan)&&$this->getObject('googleplayclient','payment-service')->configured();
        $result=['enabled'=>(bool)$enabled,'package'=>self::PACKAGE,'product_id'=>$product,'base_plan'=>$plan];
        if($enabled&&$user!==null)$result['account_id']=$this->getObject('googleplayservice','payment-service')->accountId(self::PACKAGE,$user);
        return $result;
    }
    public function response(string $action,string $method,string $key,string $body,string $address): array
    {
        $headers=['Content-Type'=>'application/json; charset=UTF-8','Cache-Control'=>'no-store','Access-Control-Allow-Origin'=>'*','Access-Control-Allow-Headers'=>'X-API-Key, Content-Type','Access-Control-Allow-Methods'=>'POST, OPTIONS','X-Content-Type-Options'=>'nosniff'];
        if($method==='OPTIONS')return ['status'=>204,'headers'=>$headers,'body'=>''];
        if($method!=='POST')return ['status'=>405,'headers'=>$headers,'body'=>'{"error":"method"}'];
        try{
            if(strlen($body)>8192)throw new DomainException('invalid');$in=json_decode($body,true,16,JSON_THROW_ON_ERROR);if(!is_array($in))throw new DomainException('invalid');
            if($action==='connectbegin')$result=$this->getObject('grassguideconnection','grassguide')->begin(grassguideinput::text($in,'secret',64,true),$address,($in['app_return']??false)===true);
            elseif($action==='connectpoll')$result=$this->getObject('grassguideconnection','grassguide')->poll(grassguideinput::text($in,'id',32,true),grassguideinput::text($in,'secret',64,true));
            elseif(str_starts_with($key,'gpa_')){
                $config=$this->configuration();
                $access=$this->getObject('googleplayaccess','payment-service');
                if($action==='billingconfig')$result=$config+['account_id'=>$access->accountId($key,self::PACKAGE)];
                else{
                    if(!$config['enabled'])throw new DomainException('play_not_configured');
                    $result=$access->verify($key,self::PACKAGE,$config['product_id'],$config['base_plan'],grassguideinput::text($in,'purchase_token',4096,true));
                }
            }
            else{
                $auth=$this->getObject('grassguidepremium','grassguide')->response('GET',$key);if($auth['status']!==200)return $auth;$user=json_decode($auth['body'],true)['user_id'];$config=$this->configuration($user);
                if($action==='billingconfig')$result=$config;
                else{
                    if(!$config['enabled'])throw new DomainException('play_not_configured');
                    $billing=$this->getObject('googleplayservice','payment-service');$token=grassguideinput::text($in,'purchase_token',4096,true);
                    $r=$billing->verify($user,self::PACKAGE,$config['product_id'],$config['base_plan'],$token,['entitlement_type'=>'premium','resource_type'=>'app','resource_id'=>'lowveld-grasses']);
                    try{$billing->acknowledge($r['id']);}catch(Throwable $e){/* Durable grant is retained; reconciliation retries acknowledgement. */}
                    $result=['state'=>$r['state'],'active'=>$r['active'],'status'=>$this->getObject('grassguidepremium','grassguide')->entitlement($user)];
                }
            }
            return ['status'=>200,'headers'=>$headers,'body'=>json_encode($result,JSON_THROW_ON_ERROR)];
        }catch(DomainException $e){return ['status'=>422,'headers'=>$headers,'body'=>json_encode(['error'=>$e->getMessage()])];}
        catch(Throwable $e){return ['status'=>503,'headers'=>$headers,'body'=>'{"error":"unavailable"}'];}
    }
}
