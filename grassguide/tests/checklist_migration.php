<?php
define('GRASSGUIDE_MIGRATION_TEST',true);
require dirname(__DIR__).'/scripts/repair_checklists.php';
$stored=fn()=>$store->selectExactPrepared('SELECT user_id,payload,updated_at FROM tbl_grassguide_checklists ORDER BY user_id,puid');
// Reproduce a pre-fix installation in the disposable fixture, even on a fixed framework.
if(repairGrassChecklists($store,false)['unique_owner']){
    ggCheck(count($stored())===count(array_unique(array_column($stored(),'user_id'))),'Fresh installs enforce one checklist per account');
    (new ChisimbaDatabaseSchema($store))->dropIndex('tbl_grassguide_checklists','grassguide_checklist_owner');
    $copy=$stored()[0];
    $store->executeExactPrepared('INSERT INTO tbl_grassguide_checklists (user_id,payload,updated_at) VALUES (?,?,?)',array_values($copy));
}
$original=$stored();
$insert='INSERT INTO tbl_grassguide_checklists (user_id,payload,updated_at) VALUES (?,?,?)';
$store->executeExactPrepared($insert,['conflict','{"ids":[]}',gmdate('Y-m-d H:i:s')]);
$store->executeExactPrepared($insert,['conflict','{"ids":["x"]}',gmdate('Y-m-d H:i:s')]);
$conflict=$stored();
ggReject(fn()=>repairGrassChecklists($store,true),'conflicting_checklists');
ggCheck($stored()===$conflict,'Do not modify any account if versions disagree');
$store->executeExactPrepared('DELETE FROM tbl_grassguide_checklists WHERE user_id=?',['conflict']);
$preview=repairGrassChecklists($store,false);
ggCheck($preview['duplicates']>0 && $original===$stored(),'Preview leaves sync duplicates alone');
$fixed=repairGrassChecklists($store,true);
ggCheck($fixed['unique_owner'] && $stored()===array_values(array_unique($original,SORT_REGULAR)),'Keep exact account records including sightings and sequence numbers');
ggCheck(repairGrassChecklists($store,true)['duplicates']===0,'Migration is repeatable');
$store->syncChecklist('fixture-admin',md5('red-device'),[]);
$store->syncChecklist('fixture-admin',md5('green-device'),[]);
$store->syncSightings('fixture-admin',[]);
ggCheck(count($stored())===$fixed['accounts'],'Two installations and sightings still share one account row');
echo "PASS checklist migration: conflicting copies refused, exact data retained, unique owner across multiple devices.\n";
