<?php
/** A public billing request must not depend on an earlier editor request. */
$GLOBALS['kewl_entry_point_run']=true;
class ChisimbaObject {
    public function getObject($class,$module=null){
        if($class==='grassguideconnection')return new class {
            public function begin($secret,$address,$appReturn){return ['started'=>strlen($secret)===64,'app_return'=>$appReturn];}
        };
        if($module!=='grassguide')throw new RuntimeException('Unexpected dependency');
        require_once dirname(__DIR__).'/classes/'.$class.'_class_inc.php';
        $object=new $class();$object->init();return $object;
    }
}
if(class_exists('grassguideinput',false))throw new RuntimeException('Input helper preloaded');
$api=(new ChisimbaObject())->getObject('grassguidebilling','grassguide');
$r=$api->response('connectbegin','POST','',json_encode(['secret'=>str_repeat('a',64),'app_return'=>true]),'192.0.2.1');
if($r['status']!==200||json_decode($r['body'],true)!==['started'=>true,'app_return'=>true])throw new RuntimeException('Fresh public connection failed');
$r=$api->response('connectbegin','POST','','{"secret":[]}','192.0.2.1');
if($r['status']!==422)throw new RuntimeException('Invalid input not rejected');
echo "PASS fresh billing request: input helper loaded and validation retained.\n";
