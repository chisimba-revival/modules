<?php
$tablename='tbl_grassguide_connections';$options=['type'=>'InnoDB','charset'=>'utf8mb4','collate'=>'utf8mb4_unicode_ci'];
$fields=['id'=>['type'=>'text','length'=>32,'notnull'=>true],'secret_hash'=>['type'=>'text','length'=>64,'notnull'=>true],'display_code'=>['type'=>'text','length'=>6,'notnull'=>true],'request_hash'=>['type'=>'text','length'=>64,'notnull'=>true],'user_id'=>['type'=>'text','length'=>25],'consumed'=>['type'=>'integer','notnull'=>true,'default'=>0],'expires_at'=>['type'=>'timestamp','notnull'=>true]];
$tableIndexes=['grassguide_connection_id'=>['fields'=>['id'=>[]],'unique'=>true],'grassguide_connection_expiry'=>['fields'=>['expires_at'=>[]]],'grassguide_connection_request'=>['fields'=>['request_hash'=>[]]]];
