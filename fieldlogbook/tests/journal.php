<?php
/** CLI only. Use a disposable, empty wild_test database on a private MariaDB socket. */
if (PHP_SAPI!=='cli' || !getenv('WILD_TEST_SOCKET')) exit(64);
$GLOBALS['kewl_entry_point_run']=true;
$app=dirname(__DIR__,3).'/framework/app';
set_include_path($app.PATH_SEPARATOR.get_include_path());
class ChisimbaObject
{
    public function getObject($name,$module=null) { return $GLOBALS['objects'][$name]; }
}
require 'classes/core/dbtable_class_inc.php';
require 'classes/core/chisimbadatabaseschema.php';
require dirname(__DIR__).'/classes/fieldstore_class_inc.php';
require dirname(__DIR__).'/classes/fielddelivery_class_inc.php';

function check($ok) { if (!$ok) throw new RuntimeException('Check failed at '.debug_backtrace()[0]['line']); }
function rejected(callable $operation) {
    try { $operation(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Unexpected acceptance');
}
$db=ChisimbaDatabaseConnection::fromLegacyDsn(['phptype'=>'mysqli','socket'=>getenv('WILD_TEST_SOCKET'),
    'username'=>'root','password'=>getenv('WILD_TEST_PASSWORD')?:'','database'=>'wild_test']);
$store=new fieldstore();
(new ReflectionProperty(dbTable::class,'_db'))->setValue($store,$db);
$store->dbLayer='PDO';
$store->dbType='mysqli';
$store->_tableName='tbl_fieldlogbook';
$store->_serverName='fixture';
$schema=new ChisimbaDatabaseSchema($store);
require dirname(__DIR__).'/sql/tbl_fieldlogbook.sql';
check(!$schema->tableExists($tablename));
$schema->createTable($tablename,$fields,$options);
try {
    foreach ($tableIndexes as $k=>$v) $schema->createIndex($tablename,$k,$v);
    $private=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
    $key=preg_replace('/-----.*?-----|\s/','',openssl_pkey_get_details($private)['key']);
    $walk=['owner'=>'one','name'=>'Tester','date'=>'2026-12-23','start'=>'05:30','end'=>'09:30',
        'size'=>8,'role'=>'Participant','lead'=>'A','second'=>'B','mentor'=>'C','area'=>'Mopani',
        'id'=>'133be730-11d3-4d09-9534-8598679e4a65','animals'=>[],'report'=>'Wind <north>',
        'signed'=>'2026-12-23T10:00:00.000Z'];
    $data=json_encode($walk);
    openssl_sign($data,$signature,$private,OPENSSL_ALGO_SHA256);
    $entry=['data'=>$data,'key'=>$key,'signature'=>base64_encode($signature)];
    rejected(fn()=>$store->saveEntry('two',$entry,'Tester'));
    rejected(fn()=>$store->saveEntry('one',$entry,'Another'));
    rejected(fn()=>$store->saveEntry('one',['data'=>str_replace('north','south',$data)]+$entry,'Tester'));
    $store->beginTransaction();
    $store->saveEntry('one',$entry,'Tester');
    $store->rollbackTransaction();
    check(!$store->journal('one')['walks']);
    $store->saveEntry('one',$entry,'Tester');
    $store->saveEntry('one',$entry,'Tester');
    check(count($store->journal('one')['walks'])===1 && !$store->journal('two')['walks']);
    $settings=['email'=>'sample@example.test','day'=>3,'revision'=>0];
    rejected(fn()=>$store->settings('one',['email'=>"a@example.test\nb@example.test"]+$settings));
    $store->settings('one',$settings);
    rejected(fn()=>$store->settings('one',$settings));
    $mail=new class {
        public array $messages=[];
        public function send($m){ $this->messages[]=$m;return true; }
        public function getSiteEmail(){ return 'sender@example.test'; }
    };
    $objects=['fieldstore'=>$store,'mimemailservice'=>$mail,'altconfig'=>$mail];
    $delivery=new fielddelivery();
    foreach (['2026-12-22','2026-12-23','2026-12-23'] as $date) check($delivery->run(new DateTimeImmutable($date))===0);
    check(count($mail->messages)===1 && str_contains($mail->messages[0]['htmlbody'],'Wind &lt;north&gt;'));
    $store->settings('one',['revision'=>1,'day'=>0]+$settings);
    check($delivery->run(new DateTimeImmutable('2026-12-30'))===0 && count($mail->messages)===1);
    echo "Passed journal, rollback, isolation, signature, retry, schedule and mail checks.\n";
} finally { $schema->dropTable($tablename); }
