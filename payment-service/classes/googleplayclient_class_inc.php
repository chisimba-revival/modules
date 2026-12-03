<?php
/** Google Play server transport. Credentials and purchase tokens never reach logs or clients. */
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
class googleplayclient extends ChisimbaObject
{
    private ?string $access=null;
    protected function credentials(): array
    {
        $path=getenv('GOOGLE_PLAY_SERVICE_ACCOUNT_FILE')?:'';
        if(!$path||!is_readable($path))throw new DomainException('play_not_configured');
        $key=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
        if(($key['type']??'')!=='service_account'||empty($key['client_email'])||empty($key['private_key']))throw new DomainException('play_not_configured');
        return $key;
    }
    public function configured(): bool
    {try{$this->credentials();return strlen(base64_decode(getenv('GOOGLE_PLAY_STORAGE_KEY')?:'',true)?:'')===32;}catch(Throwable $e){return false;}}
    protected function http(string $url,string $method,array $headers,?string $body=null): array
    {
        $bytes='';$ch=curl_init($url);
        curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_PROTOCOLS_STR=>'https',CURLOPT_WRITEFUNCTION=>static function($c,$chunk)use(&$bytes){if(strlen($bytes)+strlen($chunk)>1048576)return 0;$bytes.=$chunk;return strlen($chunk);}]);
        if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,$body);
        $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);unset($ch);
        if($ok===false||$status<200||$status>=300)throw new DomainException('play_verification_unavailable');
        return $bytes===''?[]:json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
    }
    protected function accessToken(): string
    {
        if($this->access!==null)return $this->access;
        $key=$this->credentials();$b64=static fn($s)=>rtrim(strtr(base64_encode($s),'+/','-_'),'=');$now=time();
        $jwt=$b64(json_encode(['alg'=>'RS256','typ'=>'JWT'])).'.'.$b64(json_encode(['iss'=>$key['client_email'],'scope'=>'https://www.googleapis.com/auth/androidpublisher','aud'=>'https://oauth2.googleapis.com/token','iat'=>$now,'exp'=>$now+300]));
        if(!openssl_sign($jwt,$signature,$key['private_key'],OPENSSL_ALGO_SHA256))throw new DomainException('play_not_configured');
        $r=$this->http('https://oauth2.googleapis.com/token','POST',['Content-Type: application/x-www-form-urlencoded'],http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt.'.'.$b64($signature)]));
        if(!is_string($r['access_token']??null))throw new DomainException('play_verification_unavailable');return $this->access=$r['access_token'];
    }
    public function subscription(string $package,string $token): array
    {return $this->http('https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'.rawurlencode($package).'/purchases/subscriptionsv2/tokens/'.rawurlencode($token),'GET',['Authorization: Bearer '.$this->accessToken()]);}
    public function acknowledge(string $package,string $product,string $token): void
    {$this->http('https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'.rawurlencode($package).'/purchases/subscriptions/'.rawurlencode($product).'/tokens/'.rawurlencode($token).':acknowledge','POST',['Authorization: Bearer '.$this->accessToken(),'Content-Type: application/json'],'{}');}
}
