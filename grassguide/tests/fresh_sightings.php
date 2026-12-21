<?php
$GLOBALS['kewl_entry_point_run']=true;
class ChisimbaObject {
    public function init(){}
    public function getObject($class,$module=null){
        require_once dirname(__DIR__).'/classes/'.$class.'_class_inc.php';
        $object=new $class();$object->init();return $object;
    }
}
require_once dirname(__DIR__).'/classes/grassguidepremium_class_inc.php';
class TestSightings extends grassguidepremium {
    public function response(string $method,string $key): array {
        return ['status'=>200,'body'=>'{"user_id":"test","premium":true}'];
    }
}
$api=new TestSightings();
$api->init();
$record=['id'=>md5('test'),'species_id'=>md5('example'),'observed_at'=>time(),'list'=>''];
$result=$api->sightingsResponse('POST','test',json_encode(['sightings'=>[$record]]));
if($result['status']!==422)throw new RuntimeException('Sighting validation failed');
echo "PASS fresh sighting sync validates input without loading editor.\n";
