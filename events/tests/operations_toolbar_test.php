<?php
/** Standalone operations toolbar test with synthetic booking contacts. */
$GLOBALS['kewl_entry_point_run']=true;
class ChisimbaObject {}
require dirname(__DIR__).'/classes/eventservice_class_inc.php';
class EventsToolbarFixture extends eventservice
{
    public $bookings=[], $queued=[], $manager=true;
    public function one($table,$id,$lock=false) { return ['event_id'=>'event']; }
    public function rows($table,$where,$lock=false) { return $this->bookings; }
    public function canManage($event) { return $this->manager; }
    public function transaction($operation) { return $operation(); }
    public $signedIn=true, $profileEmail=' me@example.org ';
    public function isLoggedIn() { return $this->signedIn; }
    public function userId() { return 'organiser'; }
    public function email() { return ''; }
    public function getUserDetails($id) {
        return $id==='organiser'?['emailaddress'=>$this->profileEmail,'firstname'=>'Derek']:false;
    }
    public function emailSender() { return 'sender@example.org'; }
    public function queueEmail($message) {
        $key=$message['idempotencyKey'];
        $existing=isset($this->queued[$key]);
        $this->queued[$key]=$message;
        return ['ok'=>true,'code'=>$existing?'already_queued':'queued'];
    }
    public function getObject($name,$module=null) { return $this; }
    public function text($key) { return $key==='greeting_fallback'?'there':$key; }
    public function url($action,array $params=[]) { return $action; }
    public function render($icon,$options) { return "<span>$icon</span>"; }
    public function show(...$args) { return '<button>Help</button>'; }
    public function page($eventBookings)
    {
        $eventService=$this;
        $eventCsrf='test';
        $eventOccurrence=['id'=>'123','capacity'=>20];
        $eventRecord=['title'=>"Grass & walk\r\nBcc: test"];
        $eventTickets=$eventReviews=[];
        ob_start();
        require dirname(__DIR__).'/templates/content/operations_tpl.php';
        return ob_get_clean();
    }
}
$view=new EventsToolbarFixture();
$row=['id'=>'1','name'=>'Test','quantity'=>1,'currency'=>'ZAR','amount_minor'=>0];
$rows=[];
foreach(['one+walk@example.org','ONE+walk@example.org','two@example.org','bad@example.org,third@example.org'] as $email) {
    $rows[]=$row+['state'=>'confirmed','email'=>$email];
}
$rows[]=$row+['state'=>'cancelled','email'=>'cancelled@example.org'];
$html=$view->page($rows);
if(!str_contains($html,'href="emailall"')||str_contains($html,'mailto:')
    ||!str_contains($html,'email_all (2)')||!str_contains($html,'name="csrf_token"')
    ||str_contains($view->page([]),'href="emailall"')) throw new RuntimeException('Unexpected toolbar');
$view->init();
$view->bookings=$rows;
$hash=hash('sha256',serialize(['123',$view->emailSender(),$view->bookingContacts($rows)]));
$draft=['subject'=>'Walk','message'=>'See you Sunday','confirm'=>'yes'];
foreach([['confirm'=>''],['subject'=>"Walk\r\nBcc: test"],['message'=>' '],['stale'=>true],['denied'=>true]] as $bad) {
    $view->manager=empty($bad['denied']);
    try {
        $view->queueBookingMessage('123',$bad+$draft,isset($bad['stale'])?'old':$hash);
        throw new RuntimeException('Accepted unsafe request');
    } catch(DomainException $expected) {}
}
$view->manager=true;
if($view->queued||$view->queueBookingMessage('123',$draft,$hash)!==2
    ||$view->queueBookingMessage('123',$draft,$hash)!==0
    ||array_column($view->queued,'to')!==['ONE+walk@example.org','two@example.org']) throw new RuntimeException('Queue mismatch');
$test=['subject'=>'Walk','message'=>'See you Sunday','csrf_token'=>'synthetic','to'=>'other@example.org','confirm'=>'yes'];
$view->queueTestMessage('123',$test);
$view->queueTestMessage('123',$test);
$copy=end($view->queued);
if(count($view->queued)!==3||$copy['to']!=='me@example.org'||$copy['subject']!=='Walk'||$copy['text']!==$test['message']) throw new RuntimeException('Test delivery mismatch');
$personal=['subject'=>'Thank you, {FIRSTNAME}','message'=>'Hello {FIRSTNAME}, thank you {FIRSTNAME}!'];
$view->queueTestMessage('123',$personal+['csrf_token'=>'preview']);
$copy=end($view->queued);
if($copy['subject']!=='Thank you, Derek'||$copy['text']!=='Hello Derek, thank you Derek!') throw new RuntimeException('Profile greeting failed');
$rows[0]['name']='Sam Jones';
$rows[1]['name']='Lou Miller';
$rows[2]['name']=" Élodie-Marie\u{00a0}Smith";
$view->bookings=$rows;
$contacts=$view->bookingContacts($rows);
$hash=hash('sha256',serialize(['123',$view->emailSender(),$contacts]));
if($view->queueBookingMessage('123',$personal+$draft,$hash)!==2
    ||$view->queueBookingMessage('123',$personal+$draft,$hash)!==0
    ||array_column(array_slice($view->queued,-2),'text')!==['Hello there, thank you there!','Hello Élodie-Marie, thank you Élodie-Marie!']
    ||end($view->queued)['subject']!=='Thank you, Élodie-Marie') throw new RuntimeException('Personalisation failed');
foreach(['','person@example.org','123'] as $badName) {
    $rows[2]['name']=$badName;
    if($view->bookingContacts([$rows[2]])[0]['first']!=='') throw new RuntimeException('Unsafe greeting');
}
$view->signedIn=false;
if($view->testRecipient()!=='') throw new RuntimeException('Anonymous test recipient');
$view->signedIn=true;
$view->profileEmail='invalid';
try {
    $view->queueTestMessage('123',$test);
    throw new RuntimeException('Invalid profile address accepted');
} catch(DomainException $expected) {
    if($expected->getMessage()!=='test_no_address') throw $expected;
}
$view->profileEmail='me@example.org';
$view->manager=false;
try {
    $view->queueTestMessage('123',$test);
    throw new RuntimeException('Unauthorised test');
} catch(DomainException $expected) {}
echo "Operations toolbar and private queue passed\n";
