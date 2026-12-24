<?php
/** Isolated test composition; real dbTable, schema, CSRF, icons and Help. Never include in a site. */
if (getenv('GRASSGUIDE_TEST') !== '1' || !getenv('GRASSGUIDE_TEST_PASSWORD')) exit(64);
$GLOBALS['kewl_entry_point_run']=true;
$app='/framework/app'; set_include_path($app.PATH_SEPARATOR.get_include_path());
class ChisimbaObject
{
    public function getObject($class,$module=null) { return $GLOBALS['objects'][$class]; }
    public function getParam($key,$default=null) { return $_POST[$key] ?? $_GET[$key] ?? $default; }
    public function uri($params=[],$module='grassguide') { return (($params['action']??'')==='photo'?'https://example.test':'').'/?'.http_build_query(['module'=>$module]+$params); }
    public function getJavaScriptFile($file,$module) { return '<script src="/assets/'.$module.'/'.$file.'" defer></script>'; }
}
class controller extends ChisimbaObject
{
    public array $vars=[];
    public function setVar($key,$value) { $this->vars[$key]=$value; }
    public function nextAction($action,$params=[]) { header('Location: '.$this->uri(['action'=>$action]+$params)); return null; }
    public function render($template) { extract($this->vars); include dirname(__DIR__).'/templates/content/'.$template; }
}
require_once $app.'/classes/core/dbtable_class_inc.php';
require_once $app.'/classes/core/chisimbadatabaseschema.php';
require_once $app.'/core_modules/security/classes/nativeauth/csrftokenservice.php';
require_once $app.'/core_modules/ui/classes/iconservice_class_inc.php';
require_once $app.'/core_modules/communications/classes/communicationservice_class_inc.php';
require_once $app.'/core_modules/communications/classes/communicationdeliverygate_class_inc.php';
require_once $app.'/core_modules/help/classes/contextualhelp_class_inc.php';
require_once $app.'/core_modules/filemanager/classes/modulefilestore_class_inc.php';
require_once $app.'/core_modules/filemanager/classes/filedelivery_class_inc.php';
foreach (glob(dirname(__DIR__).'/classes/*.php') as $file) require_once $file;
require_once dirname(__DIR__).'/controller.php';
$db=ChisimbaDatabaseConnection::fromLegacyDsn(['phptype'=>'mysqli','hostspec'=>'grassguide-db:3306','username'=>'root','password'=>getenv('GRASSGUIDE_TEST_PASSWORD'),'database'=>'grassguide_test']);
$store=new grassguidestore();
(new ReflectionProperty(dbTable::class,'_db'))->setValue($store,$db);
$store->dbLayer='PDO'; $store->dbType='mysqli'; $store->_tableName='tbl_grassguide_species'; $store->_serverName='fixture';
$store->executeExactPrepared('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
$user=new class {
    public bool $admin=true;
    public bool $logged=true;
    public function isLoggedIn(){return $this->logged;}
    public function isAdmin(){return $this->admin;}
    public function lookupAdmin($id){return $this->admin && $id==="fixture-admin";}
    public function userId(){return 'fixture-admin';}
    public function fullname(){return 'Fixture Administrator';}
};
$language=new class {
    public array $strings=[];
    public function code2Txt($key,$module=null){return $this->strings[$key] ?? $key;}
    public function languageText($key,$module=null){return $this->code2Txt($key,$module);}
};
foreach ([dirname(__DIR__).'/register.conf',$app.'/core_modules/help/register.conf'] as $file) foreach (file($file) as $line) if (str_starts_with($line,'TEXT: ')) {
    $parts=explode('|',trim(substr($line,6)),3); if(count($parts)===3)$language->strings[$parts[0]]=$parts[2];
}
$backend=new class {
    public function getSession($key,$default=null){return $_SESSION[$key] ?? $default;}
    public function setSession($key,$value){$_SESSION[$key]=$value;}
    public function unsetSession($key){unset($_SESSION[$key]);}
};
$csrf=new CsrfTokenService($backend,900,null,fn()=>$user->logged?'fixture-session':null);
$GLOBALS['objects']=['grassguidecontacts'=>new grassguidecontacts(),'dbsysconfig'=>new class { public function getValue($key,$module,$default=''){ return ['SECUREFODLER'=>'/photo-store','COMMUNICATION_FROM_EMAIL'=>'sender@example.test','COMMUNICATION_FROM_NAME'=>'Fixture sender','COMMUNICATION_TRANSPORT'=>'sendgrid','COMMUNICATION_ALLOWED_RECIPIENTS'=>'photographer@example.test'][$key]??$default; } },'altconfig'=>new class { public function getcontentBasePath(){return '/module';} public function getSiteName(){return 'Fixture site';} },'communicationdeliverygate'=>new communicationdeliverygate(),'postloginmenu'=>new class { public function show(){return '<nav>Administration fixture menu</nav>';} },'user'=>$user,'language'=>$language,'grassguiderights'=>new grassguiderights(),'grassguidestore'=>$store,'grassguideproviders'=>new grassguideproviders(),'grassguideinput'=>new grassguideinput(),'grassguideservice'=>new grassguideservice(),'grassguiderenderer'=>new grassguiderenderer(),'iconservice'=>new iconservice(),'helpcontent'=>new helpcontent(),'contextualhelp'=>new contextualhelp(),'nativeauthwebcomposition'=>new class($csrf) {
    public function __construct(private $csrf){}
    public function build(){return ['csrf'=>$this->csrf];}
}];
$communication=new communicationservice();
(new ReflectionProperty(dbTable::class,'_db'))->setValue($communication,$db);
$communication->dbLayer='PDO';$communication->dbType='mysqli';$communication->_tableName='tbl_communications_outbox';$communication->_serverName='fixture';$communication->objConfig=$GLOBALS['objects']['dbsysconfig'];
$GLOBALS['objects']['communicationservice']=$communication;
$GLOBALS['objects']['contextualhelp']->init();
$service=$GLOBALS['objects']['grassguideservice']; $service->init();
function ggCheck($ok,$message){if(!$ok)throw new RuntimeException($message);}
function ggReject($operation,$expected){try{$operation();}catch(DomainException $e){ggCheck($e->getMessage()===$expected,'Unexpected error: '.$e->getMessage());return;}throw new RuntimeException('Accepted invalid operation: '.$expected);}

$photoFiles=new modulefilestore();
(new ReflectionProperty(dbTable::class,'_db'))->setValue($photoFiles,$db);
$photoFiles->dbLayer='PDO';$photoFiles->dbType='mysqli';$photoFiles->_tableName='tbl_files';$photoFiles->_serverName='fixture';
$GLOBALS['objects']['modulefilestore']=$photoFiles;
$GLOBALS['objects']['filedelivery']=new filedelivery();
$GLOBALS['objects']['grassguidephotos']=new grassguidephotos();

require_once '/framework/app/core_modules/security/classes/tokenauthservice_class_inc.php';
require_once '/shared-modules/entitlement-service/classes/entitlementservice_class_inc.php';
require_once '/shared-modules/account-event-service/classes/accounteventservice_class_inc.php';
foreach(['grassguideconnection'=>new grassguideconnection(),'tokenauthservice'=>new TokenAuthService(),'entitlementservice'=>new entitlementservice(),'accounteventservice'=>new accounteventservice()] as $name=>$object){
    (new ReflectionProperty(dbTable::class,'_db'))->setValue($object,$db);
    $object->dbLayer='PDO';$object->dbType='mysqli';$object->_serverName='fixture';
    $object->_tableName=['grassguideconnection'=>'tbl_grassguide_connections','tokenauthservice'=>'tbl_rest_api_keys','entitlementservice'=>'tbl_entitlement_service_grants','accounteventservice'=>'tbl_account_event_service_events'][$name];
    $GLOBALS['objects'][$name]=$object;
}
$GLOBALS['objects']['userservice']=new class {
    public bool $active=true;
    public function findByUserId($id){return in_array($id,['fixture-admin','fixture-other'],true)?['userid'=>$id,'username'=>$id,'isactive'=>$this->active?'1':'0']:null;}
};
$GLOBALS['objects']['entitlementservice']->objUsers=$GLOBALS['objects']['userservice'];
$GLOBALS['objects']['entitlementservice']->objEvents=$GLOBALS['objects']['accounteventservice'];
$GLOBALS['objects']['grassguidepremium']=new grassguidepremium();

require_once '/shared-modules/payment-service/classes/googleplayclient_class_inc.php';
$GLOBALS['objects']['googleplayclient']=new googleplayclient();
$GLOBALS['objects']['grassguidebilling']=new grassguidebilling();
