<?php
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
class helpcontent extends ChisimbaObject
{
    public function init() {}
    public function mayViewTopic($id) { return $id==='journal' && $this->getObject('user','security')->isLoggedIn(); }
    public function getTopic($id)
    {
        if (!$this->mayViewTopic($id)) return null;
        $t=fn($key)=>$this->getObject('language','language')->code2Txt('mod_fieldlogbook_'.$key,'fieldlogbook');
        return ['title'=>$t('title'),'summary'=>$t('intro'),'steps'=>array_map($t,['device','help','sign','export'])];
    }
}
