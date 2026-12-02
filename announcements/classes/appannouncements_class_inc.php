<?php
/** Public app notices, isolated from private site/course announcements. Plain text only. */
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');
class appannouncements extends dbTable
{
    public function init($tableName=null,$pearDb=null,$errorCallback='globalPearErrorHandler'){parent::init('tbl_app_announcements',$pearDb,$errorCallback);}
    private function app(string $app): void {if(!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$app))throw new DomainException('invalid');}
    private function guard(): void {if(!$this->getObject('user','security')->isLoggedIn()||!$this->getObject('user','security')->isAdmin())throw new DomainException('forbidden');}
    public function all(string $app): array
    {
        $this->guard();$this->app($app);
        return $this->selectExactPrepared('SELECT * FROM tbl_app_announcements WHERE app_id=? ORDER BY updated_at DESC,id DESC',[$app]);
    }
    public function save(string $app,string $id,array $input): void
    {
        $this->guard();$this->app($app);
        $title=$input['notice_title']??null;$message=$input['notice_message']??null;$state=$input['notice_state']??null;$revision=$input['revision']??null;
        if(!preg_match('/^[a-f0-9]{32}$/D',$id)||!is_string($title)||!is_string($message)||!in_array($state,['draft','published','withdrawn'],true)||!is_scalar($revision)||!preg_match('/^\d{1,9}$/D',(string)$revision))throw new DomainException('notice_invalid');
        $title=trim($title);$message=trim(str_replace("\r\n","\n",$message));
        if($title===''||$message===''||mb_strlen($title)>120||mb_strlen($message)>1500)throw new DomainException('notice_invalid');
        $this->transactionWithSavepoint(function()use($app,$id,$revision,$title,$message,$state){
            $old=$this->selectExactPrepared('SELECT * FROM tbl_app_announcements WHERE id=? FOR UPDATE',[$id])[0]??null;
            if(($old&&($old['app_id']!==$app||(int)$old['revision']!==(int)$revision))||(!$old&&(int)$revision!==0))throw new DomainException('conflict');
            // Once public, a notice stays in the feed as published or withdrawn; never silently disappears into drafts.
            if($old&&$old['published_at']&&$state==='draft')throw new DomainException('notice_withdraw');
            $now=gmdate('Y-m-d H:i:s');$published=$old['published_at']??($state==='published'?$now:null);
            $actor=(string)$this->getObject('user','security')->userId();
            if($old){
                if($this->executeExactPrepared('UPDATE tbl_app_announcements SET title=?,message=?,state=?,revision=revision+1,published_at=?,updated_at=?,updated_by=? WHERE id=? AND app_id=? AND revision=?',[$title,$message,$state,$published,$now,$actor,$id,$app,(int)$revision])!==1)throw new DomainException('conflict');
            }else{$this->executeExactPrepared('INSERT INTO tbl_app_announcements (id,app_id,revision,title,message,state,published_at,updated_at,updated_by) VALUES (?,?,1,?,?,?,?,?,?)',[$id,$app,$title,$message,$state,$published,$now,$actor]);}
        });
    }
    /** Keyset pages retain all published notices; an old unread notice is never dropped by a feed limit. */
    public function feed(string $app,string $after=''): array
    {
        $this->app($app);
        if($after!==''&&!preg_match('/^[a-f0-9]{32}$/D',$after))throw new DomainException('invalid');
        $rows=$this->selectExactPrepared('SELECT id,revision,state,title,message,published_at FROM tbl_app_announcements WHERE app_id=? AND published_at IS NOT NULL AND id>? ORDER BY id ASC LIMIT 101',[$app,$after]);
        $more=count($rows)>100;$rows=array_slice($rows,0,100);
        foreach($rows as &$row){$row['revision']=(int)$row['revision'];$row['published_at']=str_replace(' ','T',$row['published_at']).'Z';if($row['state']==='withdrawn'){$row['title']='';$row['message']='';}}unset($row);
        return ['format'=>'app-announcements','version'=>1,'app_id'=>$app,'messages'=>$rows,'next'=>$more?end($rows)['id']:null];
    }
}
