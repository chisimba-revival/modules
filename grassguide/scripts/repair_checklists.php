<?php
/** Operator-only migration. Back up the table first. Refuse conflicting copies. */
if(PHP_SAPI!=='cli')exit(64);

function repairGrassChecklists(dbTable $store,bool $apply): array
{
    if($store->hasActiveTransaction())throw new LogicException('Run outside a transaction.');
    $table='tbl_grassguide_checklists';
    $schema=new ChisimbaDatabaseSchema($store);
    $hasUniqueOwner=static function() use($schema,$table): bool {
        $keys=[];
        foreach($schema->indexes($table) as $index){
            $index=array_change_key_case($index);
            if((int)$index['non_unique']===0)$keys[$index['key_name']][]=$index['column_name'];
        }
        return in_array(['user_id'],$keys,true);
    };
    // Block checklist and sighting sync only during validation, compaction and DDL.
    if($apply)$store->executeExactPrepared('LOCK TABLES tbl_grassguide_checklists WRITE');
    try {
        $rows=$store->selectExactPrepared('SELECT user_id, MIN(puid) AS keep_id, COUNT(*) AS copies,
            COUNT(DISTINCT BINARY user_id) AS owners, COUNT(DISTINCT SHA2(payload,256)) AS versions,
            COUNT(DISTINCT updated_at) AS timestamps FROM tbl_grassguide_checklists GROUP BY user_id');
        $extra=0;
        foreach($rows as $row){
            if((int)$row['owners']!==1 || (int)$row['versions']!==1 || (int)$row['timestamps']!==1)
                throw new DomainException('conflicting_checklists');
            $extra+=(int)$row['copies']-1;
        }
        if($apply){
            foreach($rows as $row){
                if((int)$row['copies']===1)continue;
                $removed=$store->executeExactPrepared('DELETE FROM tbl_grassguide_checklists WHERE user_id=? AND puid<>?',[$row['user_id'],$row['keep_id']]);
                if($removed!==(int)$row['copies']-1)throw new RuntimeException('Unexpected duplicate count');
            }
            // The normal catalogue index path ignores unique. Request a constraint explicitly.
            if(!$hasUniqueOwner())$schema->createIndex($table,'grassguide_unique_owner',['fields'=>['user_id'=>[]],'unique'=>true],true);
            if(!$hasUniqueOwner())throw new RuntimeException('Owner constraint missing');
        }
        return ['accounts'=>count($rows),'duplicates'=>$extra,'applied'=>$apply,'unique_owner'=>$hasUniqueOwner()];
    } finally {
        if($apply)$store->executeExactPrepared('UNLOCK TABLES');
    }
}

if(defined('GRASSGUIDE_MIGRATION_TEST'))return;
if(!is_file('classes/core/engine_class_inc.php'))chdir(dirname(__DIR__,3));
$GLOBALS['kewl_entry_point_run']=true;
$_SERVER+=['REQUEST_METHOD'=>'CLI','HTTP_HOST'=>'localhost','SCRIPT_NAME'=>'/index.php','QUERY_STRING'=>''];
require_once 'classes/core/engine_class_inc.php';
require_once 'classes/core/chisimbadatabaseschema.php';
$engine=new engine();
echo json_encode(repairGrassChecklists($engine->getObject('grassguidestore','grassguide'),in_array('--apply',$argv,true)),JSON_THROW_ON_ERROR).PHP_EOL;
