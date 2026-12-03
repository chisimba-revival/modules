<?php
/**
 * Controller for the Active Knowledge Map module.
 *
 * @author Derek Keats
 * @package knowledgemap
 */
if (empty($GLOBALS['kewl_entry_point_run'])) die('You cannot view this page directly');

/** Coordinates scoped map discovery, creation, migration, sharing and viewing. */
class knowledgemap extends controller
{
    const CSRF='knowledgemap_mutation';
    const CSRF_PUBLIC_LINK='knowledgemap_public_link';
    const CSRF_COURSE='knowledgemap_course';
    private $user;
    private $maps;
    private $nodes;
    private $relationships;
    private $access;
    private $scope;
    private $authorization;
    private $service;
    private $importer;
    private $csrf;

    /** Initialise application services. */
    public function init(){$this->user=$this->getObject('user','security');$this->maps=$this->getObject('dbknowledgemaps');$this->nodes=$this->getObject('dbknowledgemapnodes');$this->relationships=$this->getObject('dbknowledgemaprelationships');$this->access=$this->getObject('dbknowledgemapaccess');$this->scope=$this->getObject('knowledgemapscopeservice');$this->authorization=$this->getObject('knowledgemapauthorizationservice');$this->service=$this->getObject('knowledgemapservice');$this->importer=$this->getObject('knowledgemapimportservice');$this->csrf=$this->getObject('nativeauthwebcomposition','security')->build()['csrf'];$this->appendArrayVar('headerParams','<link rel="stylesheet" type="text/css" href="'.$this->getResourceUri('knowledgemap.css').'?v=35" />');$this->appendArrayVar('headerParams','<script defer type="text/javascript" src="'.$this->getResourceUri('knowledgemap.js').'?v=36"></script>');}

    /** Course actions have their own token so autosave cannot invalidate a preview. */
    private function courseAction($action)
    {
        $data=[]; $status=200; $ok=false; $key='failed';
        try {
            if (strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST' || !$this->csrf->consume(self::CSRF_COURSE,$this->param('csrf_token'))) throw new DomainException('session');
            $service=$this->getObject('knowledgemapcourseservice');
            $revision=(int)$this->param('revision'); $id=$this->id('mapid');
            if ($action==='coursepreview') {
                $data['preview']=$service->preview($id,$revision);
                $data['linkedCode']=$service->linkedCode($id);
                $data['revision']=$revision;
                $key=$data['preview']['valid']?'ready':'invalid'; $ok=true;
            } else {
                $data=$service->generate($id,$revision,$this->param('contextcode'));
                $data['url']=html_entity_decode($this->uri(['action'=>'edit','contextcode'=>$data['contextCode']],'contextadmin'),ENT_QUOTES,'UTF-8');
                $data['quizJobsUrl']=html_entity_decode($this->uri(['action'=>'quizinputjobs','contextcode'=>$data['contextCode']],'mcqtests'),ENT_QUOTES,'UTF-8');
                $key='created'; $ok=true;
            }
        } catch (DomainException $error) {
            $allowed=['forbidden','stale','invalid','code','linked','locked','exists','session'];
            $key=in_array($error->getMessage(),$allowed,true)?$error->getMessage():'failed'; $status=409;
        } catch (Throwable $error) { $status=500; error_log('Knowledge map course generation failed: '.get_class($error)); }
        header('Content-Type: application/json; charset=UTF-8'); header('Cache-Control: private, no-store'); http_response_code($status);
        echo json_encode(array_merge($data,['ok'=>$ok,'message'=>$this->getObject('language','language')->code2Txt('mod_knowledgemap_course_'.$key,'knowledgemap'),
            'courseCsrf'=>$this->csrf->issue(self::CSRF_COURSE)]),JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /** Public links are the sole anonymous map entry point. */
    public function requiresLogin($action){return (string)$action!=='publicview';}

    /** Dispatch the requested module action. */
    public function dispatch($action){$action=(string)$action;if($action==='publicview')return $this->publicview();if(in_array($action,['coursepreview','coursecreate'],true))return $this->courseAction($action);if(in_array($action,array('create','import','share','save'),true))return $this->{$action}();if($action==='exportmarkdown')return $this->exportmarkdown();if($action==='view')return $this->view();return $this->index();}

    /** Download the authorised saved map; exports never publish or mutate it. */
    private function exportmarkdown()
    {
        $document = $this->maps->transactionWithSavepoint(fn() => $this->service->document($this->id('mapid'), 'view'));
        if (!$document) return $this->forbidden();
        $language = $this->getObject('language','language');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        if ((int)$this->param('revision') !== (int)$document['map']['revision']) {
            http_response_code(409); header('Content-Type: text/plain; charset=UTF-8');
            echo $language->languageText('mod_knowledgemap_export_stale','knowledgemap'); exit;
        }
        $exporter = $this->getObject('knowledgemapmarkdown');
        $body = $exporter->render($document, $language->languageText('mod_knowledgemap_export_detached','knowledgemap'));
        $root = array_column($document['nodes'], null, 'id')[$document['rootId']];
        header('Content-Type: text/markdown; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"knowledge-map.md\"; filename*=UTF-8''".rawurlencode($exporter->filename($root['title'])));
        echo $body; exit;
    }

    /** Render maps visible in the requested scope and maps shared directly with the user. */
    private function index($message='',$error=''){$scope=$this->scope->resolve($this->param('scope'));$rows=$scope['type']==='personal'?array_merge($this->maps->ownedBy($this->user->userId()),$this->maps->sharedWith($this->user->userId())):$this->maps->inScope($scope['type'],$scope['id']);$rows=array_values(array_reduce(array_filter($rows,fn($map)=>$this->authorization->allows($map,'view')),function($carry,$map){$map['permission']=$this->authorization->allows($map,'manage')?'manage':($this->authorization->allows($map,'edit')?'edit':'view');$carry[$map['id']]=$map;return $carry;},array()));$this->setVar('knowledgeMaps',$rows);$this->setVar('knowledgeMapScope',$scope);$this->setVar('knowledgeMapCanCreate',$this->authorization->canCreate($scope['type'],$scope['id']));$this->setVar('knowledgeMapCsrf',$this->csrf->issue(self::CSRF));$this->setVar('knowledgeMapMessage',$message);$this->setVar('knowledgeMapError',$error);return 'index_tpl.php';}

    /** Create a rooted starter graph in one transaction. */
    private function create(){if(!$this->validPost())return $this->index('','Your session expired. Please try again.');$scope=$this->scope->resolve($this->param('scope'));if(!$this->authorization->canCreate($scope['type'],$scope['id']))return $this->forbidden();$title=mb_substr($this->param('title'),0,255);if($title==='')return $this->index('','A map title is required.');try{$mapId=$this->maps->transaction(function () use ($scope,$title) {$root='node-'.bin2hex(random_bytes(16));$mapId=$this->maps->createMap(array('scopetype'=>$scope['type'],'scopeid'=>$scope['id'],'ownerid'=>$this->user->userId(),'rootnodeid'=>$root,'title'=>$title,'description'=>mb_substr($this->param('description'),0,10000)));$this->nodes->addNode($mapId,array('id'=>$root,'type'=>'standard','title'=>$title,'description'=>'','presentation'=>array('side'=>'root','color'=>'var(--chisimba-surface)'),'order'=>0));return $mapId;});return $this->redirectToView($mapId);}catch(Throwable $error){return $this->index('','The map could not be created.');}}

    /** Preview or transactionally import a Kenga Knowledge Map v3 JSON file. */
    private function import(){if(!$this->validPost())return $this->index('','Your session expired. Please try again.');$scope=$this->scope->resolve($this->param('scope'));if(!$this->authorization->canCreate($scope['type'],$scope['id']))return $this->forbidden();$confirm=$this->param('confirm_import')==='1';if($confirm){$json=base64_decode($this->param('import_payload'),true);if($json===false||strlen($json)>10485760)return $this->index('','The import preview expired. Please choose the file again.');}else{$upload=$_FILES['mapfile']??null;if(!$upload||($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||($upload['size']??0)>10485760)return $this->index('','Choose a Kenga JSON export smaller than 10 MB.');$json=file_get_contents($upload['tmp_name']);}try{$preview=$this->importer->preview($json);if(!$preview['valid'])return $this->index('',implode(' ',$preview['errors']));if(!$confirm){$this->setVar('knowledgeMapImportPreview',$preview);$this->setVar('knowledgeMapImportPayload',base64_encode($json));return $this->index('Import validated. Review the preview before creating the map.');}$mapId=$this->importer->import($json,$scope,$this->user->userId());return $this->redirectToView($mapId);}catch(Throwable $error){return $this->index('',$error->getMessage());}}

    /** Replace invited-user permissions for a map managed by the current user. */
    private function share(){if(!$this->validPost())return $this->index('','Your session expired.');$map=$this->service->map($this->id('mapid'),'manage');if(!$map)return $this->forbidden();$grants=array();foreach(preg_split('/\r?\n/',$this->param('grants')) as $line){$parts=array_map('trim',explode(':',$line,2));if(count($parts)!==2||!preg_match('/^[A-Za-z0-9._@-]{1,191}$/',$parts[0])||!in_array($parts[1],array('view','edit','manage'),true))continue;$userId=$this->authorization->invitedUserId($parts[0]);if($userId&&$userId!==(string)$map['ownerid'])$grants[$userId]=$parts[1];}$this->access->replaceUserGrants($map['id'],$grants,$this->user->userId());return $this->view('Sharing updated.');}

    /** Create, replace or revoke the anonymous read-only map URL. */
    private function savepubliclink()
    {
        if (!$this->validPublicLinkPost()) return $this->publicLinkResponse(false, 'This request expired. Please try again.', 403);
        $map = $this->service->map($this->id('mapid'), 'manage');
        if (!$map) return $this->publicLinkResponse(false, 'You do not have permission to manage this map.', 403);
        $token = $this->param('publiclink') === '1' ? bin2hex(random_bytes(32)) : null;
        $saved = $this->access->replacePublicLink($map['id'], $token, $this->user->userId());
        $url = $saved && $token ? html_entity_decode($this->uri(array('action'=>'publicview','token'=>$token), 'knowledgemap'), ENT_QUOTES, 'UTF-8') : null;
        $message = $saved ? ($token ? 'Public view link created. Anyone with this link can view this map but cannot edit it.' : 'Public view link disabled.') : 'The public view link could not be updated.';
        return $this->publicLinkResponse($saved, $message, $saved ? 200 : 400, $url);
    }

    /** AJAX rotates only its own token; ordinary form submissions still render a page. */
    private function publicLinkResponse($ok, $message, $status, $url = null)
    {
        if (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest') {
            return $this->view($ok ? $message : '', $ok ? '' : $message, $url);
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store');
        http_response_code($status);
        echo json_encode(array('ok'=>$ok, 'message'=>$message, 'publicUrl'=>$url,
            'publicLinkCsrf'=>$this->csrf->issue(self::CSRF_PUBLIC_LINK)), JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Persist an editor graph with optimistic revision protection. */
    private function save(){if($this->param('operation')==='publiclink')return $this->savepubliclink();if(!$this->validPost())return $this->json(false,'Your session expired.',403);$mapId=$this->id('mapid');$raw=$this->param('document');try{$document=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$result=$this->service->saveDocument($mapId,(int)$this->param('revision'),$document);return $this->json(true,'Map saved.',200,$result);}catch(DomainException $error){return $this->json(false,$error->getMessage(),409);}catch(Throwable $error){return $this->json(false,$error->getMessage(),400);}}

    /** Render the common read-only projection and management surfaces. */
    private function view($message='',$error='',$publicUrl=null){$mapId=$this->id('mapid');$document=$this->service->document($mapId,'view');if(!$document)return $this->forbidden();$map=$this->service->map($mapId,'view');$canManage=$this->authorization->allows($map,'manage');$publicToken=$canManage?$this->access->publicLinkToken($mapId):false;if($publicToken)$publicUrl=html_entity_decode($this->uri(array('action'=>'publicview','token'=>$publicToken),'knowledgemap'),ENT_QUOTES,'UTF-8');if(!$canManage)$publicUrl=null;$this->setVar('knowledgeMapCourseCsrf',$canManage?$this->csrf->issue(self::CSRF_COURSE):'');$this->setVar('knowledgeMapDocument',$document);$this->setVar('knowledgeMapRecord',$map);$this->setVar('knowledgeMapCanExport',true);$this->setVar('knowledgeMapCanEdit',$this->authorization->allows($map,'edit'));$this->setVar('knowledgeMapCanManage',$canManage);$this->setVar('knowledgeMapGrants',$this->access->grants($mapId));$this->setVar('knowledgeMapPublicLinkActive',(bool)$publicToken);$this->setVar('knowledgeMapPublicUrl',$publicUrl);$this->setVar('knowledgeMapCsrf',$this->csrf->issue(self::CSRF));$this->setVar('knowledgeMapPublicLinkCsrf',$canManage?$this->csrf->issue(self::CSRF_PUBLIC_LINK):'');$this->setVar('knowledgeMapMessage',$message);$this->setVar('knowledgeMapError',$error);return 'view_tpl.php';}

    /** Render a public map without loading any authenticated edit or sharing capability. */
    private function publicview(){$token=$this->param('token');$mapId=preg_match('/^[a-f0-9]{64}$/',$token)?$this->access->publicLinkMapId($token):false;$map=$mapId?$this->maps->one($mapId):false;$document=$map?$this->service->publicDocument($map):false;if(!$document){http_response_code(404);return 'noaccess_tpl.php';}if(!headers_sent()){header('Cache-Control: private, no-store');header('X-Robots-Tag: noindex, nofollow');}$this->setVar('knowledgeMapDocument',$document);$this->setVar('knowledgeMapRecord',$map);$this->setVar('knowledgeMapCanExport',false);$this->setVar('knowledgeMapCanEdit',false);$this->setVar('knowledgeMapCanManage',false);$this->setVar('knowledgeMapGrants',array());$this->setVar('knowledgeMapPublicLinkActive',false);$this->setVar('knowledgeMapPublicUrl',null);$this->setVar('knowledgeMapCsrf','');$this->setVar('knowledgeMapPublicLinkCsrf','');$this->setVar('knowledgeMapMessage','Public read-only view');$this->setVar('knowledgeMapError','');return 'view_tpl.php';}

    /** Redirect to a newly created or imported map. */
    private function redirectToView($mapId){header('Location: '.html_entity_decode($this->uri(array('action'=>'view','mapid'=>$mapId),'knowledgemap'),ENT_QUOTES,'UTF-8'));exit;}

    /** Validate the native CSRF token on a POST request. */
    private function validPost(){return strtoupper((string)($_SERVER['REQUEST_METHOD']??''))==='POST'&&$this->csrf->consume(self::CSRF,$this->param('csrf_token'));}
    private function validPublicLinkPost(){if(strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST')return false;$token=$this->param('csrf_token');return $this->csrf->consume(self::CSRF_PUBLIC_LINK,$token)||$this->csrf->consume(self::CSRF,$token);}

    /** Return a permission-denied page without leaking map existence. */
    private function forbidden(){http_response_code(403);return 'noaccess_tpl.php';}

    /** Emit a private JSON response and rotate the mutation token. */
    private function json($ok,$message,$status=200,array $data=array()){if(!headers_sent()){header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: private, no-store');http_response_code($status);}echo json_encode(array_merge(array('ok'=>$ok,'message'=>$message,'csrfToken'=>$this->csrf->issue(self::CSRF)),$data),JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;}

    /** Return one trimmed scalar request parameter. */
    private function param($name){$value=$this->getParam($name,'');return is_scalar($value)?trim((string)$value):'';}

    /** Return one valid generated map identifier. */
    private function id($name){$value=$this->param($name);return preg_match('/^[a-f0-9]{32}$/',$value)?$value:'';}
}
?>
