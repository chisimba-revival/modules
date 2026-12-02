<?php
/** Shared payment storage and entitlement transactions, exercised with real PDO and synthetic Google replies. */
require_once '/shared-modules/payment-service/classes/googleplayservice_class_inc.php';
$tableIndexes=[];include '/shared-modules/payment-service/sql/tbl_payment_google_play.sql';$schema->createTable($tablename,$fields,$options);foreach($tableIndexes as $name=>$index)$schema->createIndex($tablename,$name,$index);
putenv('GOOGLE_PLAY_STORAGE_KEY='.base64_encode(random_bytes(32)));
$play=new googleplayservice();$connections=new grassguideconnection();
foreach([$play,$connections] as $object){(new ReflectionProperty(dbTable::class,'_db'))->setValue($object,$db);$object->dbLayer='PDO';$object->dbType='mysqli';$object->_serverName='fixture';}
$play->_tableName='tbl_payment_google_play';$connections->_tableName='tbl_grassguide_connections';
$GLOBALS['objects']['googleplayservice']=$play;$GLOBALS['objects']['grassguideconnection']=$connections;
$client=new class extends googleplayclient {
 public array $replies=[];public int $acks=0;public bool $fail=false;
 public function configured(): bool{return true;}
 public function subscription(string $package,string $token): array{if($this->fail)throw new DomainException('play_verification_unavailable');return $this->replies[$token];}
 public function acknowledge(string $package,string $product,string $token): void{if($this->fail)throw new DomainException('play_verification_unavailable');$this->acks++;}
};$GLOBALS['objects']['googleplayclient']=$client;
$package='org.chisimba.lowveldgrasses';$product='grass_premium';$plan='annual';$token='synthetic-purchase-token';$owner='fixture-other';$spec=['entitlement_type'=>'premium','resource_type'=>'app','resource_id'=>'lowveld-grasses'];
$reply=['subscriptionState'=>'SUBSCRIPTION_STATE_ACTIVE','acknowledgementState'=>'ACKNOWLEDGEMENT_STATE_PENDING','externalAccountIdentifiers'=>['obfuscatedExternalAccountId'=>$play->accountId($package,$owner)],'lineItems'=>[['productId'=>$product,'expiryTime'=>gmdate('c',time()+365*86400),'offerDetails'=>['basePlanId'=>$plan]]]];
$client->replies[$token]=$reply;
$verify=fn($t=null,$u=null)=>$play->verify($u??$owner,$package,$product,$plan,$t??$token,$spec);
$before=$grants->activeForUser('fixture-admin');$r=$verify();ggCheck($premium->entitlement($owner)['premium']&&$r['active']&&$client->acks===0,'Server verification grants before acknowledgement');
$stored=$play->selectExactPrepared('SELECT * FROM tbl_payment_google_play WHERE id=?',[$r['id']])[0];ggCheck(!str_contains($stored['ciphertext'],$token),'Token encrypted at rest');
$play->acknowledge($r['id']);$play->acknowledge($r['id']);ggCheck($client->acks===1,'Acknowledgement idempotent');
$count=count($grants->activeForUser($owner));$verify();ggCheck(count($grants->activeForUser($owner))===$count,'Receipt replay cannot double grant');
ggReject(fn()=>$verify($token,'fixture-admin'),'purchase_account_mismatch');
foreach(['SUBSCRIPTION_STATE_CANCELED','SUBSCRIPTION_STATE_IN_GRACE_PERIOD'] as $state){$client->replies[$token]['subscriptionState']=$state;ggCheck($verify()['active'],'Paid cancellation/grace keeps access');}
$client->replies[$token]['subscriptionState']='SUBSCRIPTION_STATE_ON_HOLD';ggCheck(!$verify()['active']&&!$premium->entitlement($owner)['premium'],'Payment hold revokes only Play access');
ggCheck($grants->activeForUser('fixture-admin')===$before,'Independent lifetime grant unchanged');
$client->replies[$token]=$reply;ggCheck($verify()['active'],'Payment recovery grants again at same expiry');
$client->replies[$token]['lineItems'][0]['expiryTime']=gmdate('c',time()+366*86400);ggCheck($verify()['active']&&count($grants->activeForUser($owner))===1,'Renewal replaces coverage without duplicate active grants');
$second='synthetic-replacement-token';$client->replies[$second]=$reply+['linkedPurchaseToken'=>$token];$verify($second);ggReject(fn()=>$verify(),'purchase_replaced');ggCheck(count($grants->activeForUser($owner))===1,'Linked replacement invalidates old token grant');
$client->replies[$second]['subscriptionState']='SUBSCRIPTION_STATE_EXPIRED';$client->replies[$second]['lineItems'][0]['expiryTime']=gmdate('c',time()-1);ggCheck(!$verify($second)['active']&&!$premium->entitlement($owner)['premium'],'Expiry removes Play access');
$bad='synthetic-invalid-token';$client->replies[$bad]=$reply;$client->replies[$bad]['externalAccountIdentifiers']=[];
$n=count($play->selectExactPrepared('SELECT id FROM tbl_payment_google_play'));ggReject(fn()=>$verify($bad),'purchase_account_mismatch');ggCheck(count($play->selectExactPrepared('SELECT id FROM tbl_payment_google_play'))===$n,'Invalid receipt rolls back claim');
$client->replies[$bad]=$reply;$client->replies[$bad]['lineItems'][0]['productId']='another_product';ggReject(fn()=>$verify($bad),'purchase_product_mismatch');
$client->replies[$bad]=$reply;$client->replies[$bad]['lineItems'][0]['expiryTime']='not-a-date';ggReject(fn()=>$verify($bad),'purchase_expiry_invalid');
$client->replies[$bad]=$reply;$client->replies[$bad]['subscriptionState']='SUBSCRIPTION_STATE_PENDING';unset($client->replies[$bad]['lineItems'][0]['expiryTime']);ggCheck(!$verify($bad)['active'],'Pending payment never grants');
$rollback='synthetic-rollback-token';$client->replies[$rollback]=$reply;$play->executeExactPrepared("CREATE TRIGGER play_fail_grant BEFORE UPDATE ON tbl_payment_google_play FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture'");
$failed=false;try{$verify($rollback);}catch(Throwable $e){$failed=true;}$play->executeExactPrepared('DROP TRIGGER play_fail_grant');ggCheck($failed&&!$premium->entitlement($owner)['premium'],'Receipt failure rolls entitlement back');
$client->replies[$rollback]=$reply;$r=$verify($rollback);$client->fail=true;try{$play->acknowledge($r['id']);}catch(DomainException $e){}ggCheck($premium->entitlement($owner)['premium'],'Acknowledgement outage retains durable grant for retry');$client->fail=false;$play->acknowledge($r['id']);
// Non-admin account connection uses normal authenticated website approval and a separate polling secret.
$secret=str_repeat('d',64);$start=$connections->begin($secret,'192.0.2.1');ggCheck(!str_contains($start['url'],$secret)&&$connections->poll($start['id'],$secret)['pending'],'Public approval URL contains no polling credential');
parse_str(parse_url($start['url'],PHP_URL_QUERY),$approvalQuery);ggCheck(str_starts_with($approvalQuery['return_to']??'','/')&&str_contains($approvalQuery['return_to'],$start['id']),'Login returns to the exact local approval request');
ggReject(fn()=>$connections->poll($start['id'],str_repeat('e',64)),'connection_expired');
$user->admin=false;$connections->approve($start['id']);$connected=$connections->poll($start['id'],$secret);ggCheck($premium->response('GET',$connected['key'])['status']===200,'Ordinary signed-in user can approve app connection');ggReject(fn()=>$connections->poll($start['id'],$secret),'connection_expired');$user->admin=true;
$user->logged=false;$start=$connections->begin(str_repeat('f',64),'192.0.2.2');ggReject(fn()=>$connections->approve($start['id']),'forbidden');$user->logged=true;
$api=$GLOBALS['objects']['grassguidebilling'];ggCheck($api->response('verifypurchase','POST','bad','{}','192.0.2.1')['status']===401,'Purchase verification authenticates caller');ggCheck($api->response('verifypurchase','GET','','{}','192.0.2.1')['status']===405,'Receipt verification is POST only');
$disabled=$api->response('billingconfig','POST',$connected['key'],'{}','192.0.2.1');ggCheck(!json_decode($disabled['body'],true)['enabled'],'Checkout disabled by default');
$_GET=['action'=>'connect','id'=>$start['id']];$_POST=['csrf_token'=>'bad'];$_SERVER['REQUEST_METHOD']='POST';$controller=new grassguide();$template=$controller->dispatch();ggCheck($template==='connect_tpl.php'&&$controller->vars['connectionError']==='expired','Browser connection requires CSRF');
$native=$connections->begin(str_repeat('a',64),'192.0.2.3',true);parse_str(parse_url($native['url'],PHP_URL_QUERY),$nativeQuery);
ggCheck(($nativeQuery['app_return']??'')==='1'&&str_contains($nativeQuery['return_to'],'app_return=1'),'Native return hint survives normal login without credentials');
$_GET=['action'=>'connect','id'=>$native['id'],'app_return'=>'1'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';$controller=new grassguide();$controller->dispatch();ob_start();$controller->render('connect_tpl.php');$pendingHtml=ob_get_clean();
ggCheck(str_contains($pendingHtml,'Fixture Administrator')&&!str_contains($pendingHtml,'intent://'),'Approval shows account and does not return before consent');
$_POST=['csrf_token'=>$controller->vars['connectionCsrf']];$_SERVER['REQUEST_METHOD']='POST';$controller=new grassguide();$controller->dispatch();ob_start();$controller->render('connect_tpl.php');$approvedHtml=ob_get_clean();
ggCheck(str_contains($approvedHtml,'intent://account-connected')&&str_contains($approvedHtml,'connection-return.js')&&!str_contains($approvedHtml,str_repeat('a',64)),'Approved connection offers fixed native return without secret');
$_GET=[];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
echo "PASS Play billing: verified states, ownership, product, encrypted receipts, renewal/replay/replacement, rollback, acknowledgement recovery, lifetime preservation and scoped browser connection.\n";
// No account registration: a Play receipt grants purchase-only access to each device.
require_once '/shared-modules/payment-service/classes/googleplayaccess_class_inc.php';
$tableIndexes=[];include '/shared-modules/payment-service/sql/tbl_payment_play_devices.sql';$schema->createTable($tablename,$fields,$options);foreach($tableIndexes as $name=>$index)$schema->createIndex($tablename,$name,$index);
$guest=new googleplayaccess();(new ReflectionProperty(dbTable::class,'_db'))->setValue($guest,$db);$guest->dbLayer='PDO';$guest->dbType='mysqli';$guest->_serverName='fixture';$guest->_tableName='tbl_payment_play_devices';$GLOBALS['objects']['googleplayaccess']=$guest;
$key1='gpa_'.str_repeat('1',64);$key2='gpa_'.str_repeat('2',64);$guestToken='synthetic-guest-purchase';$client->replies[$guestToken]=$reply;$client->replies[$guestToken]['externalAccountIdentifiers']=['obfuscatedExternalAccountId'=>$guest->accountId($key1,$package)];
ggCheck(!$guest->status($key1,$package,$product,$plan)['premium'],'New device has no access');
$r=$guest->verify($key1,$package,$product,$plan,$guestToken);ggCheck($r['active']&&$r['status']['purchase_only'],'Verified purchase activates without account');
$row=$play->selectExactPrepared('SELECT * FROM tbl_payment_google_play WHERE id=?',[$r['id']])[0];ggCheck(!$row['grant_id']&&$row['acknowledged'],'Guest purchase acknowledged without an account grant');
ggCheck(!str_contains($row['ciphertext'],$guestToken),'Guest receipt encrypted');
$restored=$guest->verify($key2,$package,$product,$plan,$guestToken);ggCheck($restored['active']&&$restored['status']['user_id']!==$r['status']['user_id'],'Restore grants access with separate private-data identity');
$guestAuth=$premium->response('GET',$key2);ggCheck($guestAuth['status']===200&&json_decode($guestAuth['body'],true)['premium'],'Guest premium endpoint');
ggCheck($premium->checklistResponse('POST',$key2,'{}')['status']===403&&$premium->sightingsResponse('POST',$key2,'{}')['status']===403,'Purchase does not authenticate private data');
ggCheck(!$guest->status($key2,'another.package',$product,$plan)['premium'],'Package isolation');
$client->fail=true;ggReject(fn()=>$guest->verify($key2,$package,$product,$plan,$guestToken),'play_verification_unavailable');$client->fail=false;ggCheck($guest->status($key2,$package,$product,$plan)['premium'],'Network failure preserves verified access');
$client->replies[$guestToken]['subscriptionState']='SUBSCRIPTION_STATE_ON_HOLD';$guest->verify($key2,$package,$product,$plan,$guestToken);ggCheck(!$guest->status($key1,$package,$product,$plan)['premium'],'Verified hold revokes all restored device access');
$client->replies[$guestToken]['subscriptionState']='SUBSCRIPTION_STATE_ACTIVE';$guest->verify($key1,$package,$product,$plan,$guestToken);
$replacement='synthetic-guest-replacement';$client->replies[$replacement]=$client->replies[$guestToken]+['linkedPurchaseToken'=>$guestToken];$guest->verify($key1,$package,$product,$plan,$replacement);ggReject(fn()=>$guest->verify($key2,$package,$product,$plan,$guestToken),'purchase_replaced');
// Legacy account purchases may restore paid content, but never the account's private data.
$legacy=$guest->verify($key2,$package,$product,$plan,$rollback);ggCheck($legacy['active']&&$legacy['status']['purchase_only'],'Legacy purchase restores purchase-only access');
ggCheck($premium->checklistResponse('POST',$key2,'{}')['status']===403,'Legacy restore cannot read account checklist');
echo "PASS account-free Play access: purchase, acknowledgement, restore, isolation, legacy access, outage, hold and replacement.\n";
$oldConfig=$GLOBALS['objects']['dbsysconfig'];$GLOBALS['objects']['dbsysconfig']=new class($oldConfig){public function __construct(private $old){} public function getValue($key,$module,$default=''){return $key==='GRASS_PLAY_ENABLED'?'TRUE':$this->old->getValue($key,$module,$default);}};
$configResponse=$api->response('billingconfig','POST',$key2,'{}','192.0.2.9');$configData=json_decode($configResponse['body'],true);ggCheck($configResponse['status']===200&&$configData['enabled']&&str_starts_with($configData['account_id'],'g'),'Anonymous device can prepare checkout without account authentication');
$verifiedResponse=$api->response('verifypurchase','POST',$key2,json_encode(['purchase_token'=>$replacement]),'192.0.2.9');ggCheck($verifiedResponse['status']===200&&json_decode($verifiedResponse['body'],true)['status']['purchase_only'],'Public adapter verifies purchase-only access');
$GLOBALS['objects']['dbsysconfig']=$oldConfig;
