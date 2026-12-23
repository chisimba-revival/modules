<?php
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
class fieldlogbook extends controller
{
    public function init() {}
    public function requiresLogin($action=null) { return true; }

    public function dispatch($action=null)
    {
        $user=$this->getObject('user','security');
        if (!$user->isLoggedIn() || !$user->userId()) { http_response_code(403); exit; }
        $action=$this->getParam('action','index');
        if ($action==='index' || !$action) return 'launch_tpl.php';
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        try {
            $owner=(string)$user->userId();
            $store=$this->getObject('fieldstore','fieldlogbook');
            $csrf=$this->getObject('nativeauthwebcomposition','security')->build()['csrf'];
            $scope='fieldlogbook-'.$owner;
            if ($action!=='journal') {
                if ($_SERVER['REQUEST_METHOD']!=='POST' || !$csrf->consume($scope,$_SERVER['HTTP_X_CSRF_TOKEN']??'')) {
                    http_response_code(403); exit;
                }
                $data=json_decode(file_get_contents('php://input',false,null,0,65537),true,10,JSON_THROW_ON_ERROR);
                if (($data['account']??null)!==$owner) { http_response_code(403); exit; }
                match($action) {
                    'entry'=>$store->saveEntry($owner,$data,(string)$user->fullname()),
                    'settings'=>$store->settings($owner,$data),
                    default=>throw new DomainException('invalid')
                };
            }
            echo json_encode($store->journal($owner)+['owner'=>$owner,'name'=>$user->fullname(),'token'=>$csrf->issueForSession($scope)],JSON_THROW_ON_ERROR);
        } catch (DomainException|JsonException|TypeError $e) {
            http_response_code($e->getMessage()==='stale'?409:422);
            echo '{"error":true}';
        }
        exit;
    }
}
